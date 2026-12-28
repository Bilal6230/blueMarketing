<?php
namespace App\Services\Finance;

use App\Models\DailyVoucherApproval;
use App\Models\User;
use App\Services\Attendance\PayrollSheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Salary accrual is a single aggregate JV, never a payment. All three roles
 * must be explicitly mapped. Salary sheet approval and posting share a transaction. */
final class PayrollSalaryJournal
{
    public const ROLES=['payroll.salary_expense','payroll.salary_payable','payroll.deduction_credit'];
    private const CLASSES=[
        'payroll.salary_expense'=>['OPERATING & ADMINISTRATIVE EXPENSES','PURCHASES & DIRECT PROJECT COSTS'],
        'payroll.salary_payable'=>['LIABILITIES & PAYABLES'],
        'payroll.deduction_credit'=>['SALES & OTHER INCOME','LIABILITIES & PAYABLES','OPERATING & ADMINISTRATIVE EXPENSES','PURCHASES & DIRECT PROJECT COSTS'],
    ];
    public static function validAccount(int $project,string $role,int $id):bool
    {
        if(!isset(self::CLASSES[$role])||!Schema::hasTable('project_head_account_types')||!Schema::hasTable('account_types'))return false;
        $account=app(FinancialAccountMapping::class)->options($project)->whereKey($id)->first();
        if(!$account)return false;
        $categories=DB::table('project_head_account_types as t')->join('account_types as c','c.id','=','t.account_type_id')
            ->where('t.project_id',$project)->where('t.head_accounting_id',$account->head_accounting_id)->where('c.status',1)
            ->when(Schema::hasColumn('project_head_account_types','deleted_at'),fn($q)=>$q->whereNull('t.deleted_at'))
            ->when(Schema::hasColumn('account_types','deleted_at'),fn($q)=>$q->whereNull('c.deleted_at'))->get(['c.name']);
        if($categories->count()!==1||!in_array(mb_strtoupper(trim($categories->first()->name)),self::CLASSES[$role],true))return false;
        foreach(['project_cash_accounts','project_bank_accounts']as $table){
            if(Schema::hasTable($table)&&DB::table($table)->where('project_id',$project)->where('account_mapping_id',$id)->exists())return false;
        }
        return true;
    }

    public static function reference(int $run):string {return 'PAYROLL-SHEET-'.$run;}
    public static function linkedId(int $project,int $run):?int
    {
        if(!Schema::hasTable('employee_payroll_run_audits'))return null;
        $records=DB::table('employee_payroll_run_audits')->where('project_id',$project)->where('payroll_run_id',$run)
            ->where('action','approved')->get(['details']);
        $ids=$records->map(fn($r)=>(int)(json_decode($r->details??'{}',true)['journal_voucher_id']??0))->filter()->unique();
        if($ids->count()>1)throw new \DomainException('Salary journal evidence is ambiguous.');
        return $ids->isEmpty()?null:(int)$ids->first();
    }

    public static function linkedJournalIds(int $project,array $ids):array
    {
        if(!$ids || !Schema::hasTable('employee_payroll_run_audits')||!Schema::hasColumn('employee_payroll_run_audits','details'))return [];
        return DB::table('employee_payroll_run_audits')->where('project_id',$project)->where('action','approved')
            ->whereIn('details->journal_voucher_id',array_map('intval',$ids))->pluck('details')
            ->map(fn($json)=>(int)(json_decode($json,true)['journal_voucher_id']??0))->filter()->unique()->values()->all();
    }
    public static function assertMutable(int $project,int $voucher):void
    {
        if(self::linkedJournalIds($project,[$voucher]))
            throw new \DomainException('This salary journal belongs to an approved salary sheet and cannot be edited, deleted or reversed independently.');
    }

    public static function post(int $project,object $run,User $actor):int
    {
        VoucherAvailability::enforce($project,'JV');
        $gross=PayrollSheet::cents($run->gross_total);$net=PayrollSheet::cents($run->net_total);
        abort_unless($gross>0&&$net<=$gross,422,'Salary totals must be positive and reconciled.');
        $deduction=$gross-$net;$mapping=app(FinancialAccountMapping::class);$ids=[];
        foreach(self::ROLES as $role){
            $id=$mapping->resolve($project,$role);
            abort_unless(self::validAccount($project,$role,$id),409,FinancialAccountMapping::LABELS[$role].' has an invalid account classification. Review Financial Account Mapping.');
            $ids[$role]=$id;
        }
        abort_unless(count(array_unique($ids))===3,409,'Salary expense, payable and deduction accounts must be distinct.');
        $amounts=[[$ids['payroll.salary_expense'],$gross,0,'Gross salary expense'],
            [$ids['payroll.salary_payable'],0,$net,'Net salary payable'],
            [$ids['payroll.deduction_credit'],0,$deduction,'Reviewed salary deductions']];
        $input=['date'=>CarbonImmutable::createFromFormat('!Y-m-d',$run->payroll_month.'-01')->endOfMonth()->toDateString(),
            'reference'=>self::reference((int)$run->id),'description'=>'Approved salary sheet for '.$run->payroll_month.' (run #'.$run->run_number.')',
            'accounts'=>[],'sub_accounts'=>[],'debit'=>[],'credit'=>[],'line_description'=>[]];
        foreach($amounts as [$id,$d,$c,$desc]){
            if($d===0&&$c===0)continue;
            $input['accounts'][]=(int)$mapping->options($project)->whereKey($id)->value('head_accounting_id');
            $input['sub_accounts'][]=$id;$input['debit'][]=PayrollSheet::money($d);
            $input['credit'][]=PayrollSheet::money($c);$input['line_description'][]=$desc;
        }
        $policy=app(DailyVoucherApprovalWorkflow::class)->policy($project,'JV');
        if($policy)abort_unless(VoucherApproverAccess::mayDecide($actor,$project,(int)$policy->approver_user_id,(int)$run->created_by,'JV'),403,
            'The assigned Journal Voucher approver must approve the salary sheet.');
        abort_if(DB::table('journal_vouchers')->where('project_id',$project)->where('reference',self::reference((int)$run->id))->exists(),409,'A journal already uses this salary-sheet reference. Reconcile it before approving.');
        $key='salary-sheet-'.hash('sha256',$project.':'.$run->id.':'.$run->snapshot_hash);
        $journal=app(OriginalJournalWorkflow::class)->createAndPost($project,$key,$input,(int)$actor->id);
        // Native JV approval trail when an independent JV policy is configured.
        // Salary approval supplies the decision; no additional payment or second posting.
        DB::table('journal_vouchers')->where('project_id',$project)->where('id',$journal)
            ->update(['status'=>'approved','updated_at'=>now(),'updated_by'=>$actor->id]);
        if($policy){
            $approval=DailyVoucherApproval::create(['project_id'=>$project,'voucher_type'=>'JV','source_table'=>'journal_vouchers','source_id'=>$journal,
                'status'=>'approved','assigned_approver_id'=>$policy->approver_user_id,'submitted_by'=>$run->created_by,'decided_by'=>$actor->id,'decided_at'=>now()]);
            foreach(['submitted','approved']as $event)DB::table('daily_voucher_approval_events')->insert([
                'approval_id'=>$approval->id,'event'=>$event,'actor_id'=>$event==='submitted'?$run->created_by:$actor->id,
                'remarks'=>'Approved salary sheet #'.$run->id,'created_at'=>now()]);
        }
        self::verify($project,$run,$journal);
        return $journal;
    }

    public static function linesHash(int $journal):string
    {
        $rows=DB::table('journal_voucher_details')->where('journal_voucher_id',$journal)->whereNull('deleted_at')->orderBy('id')
            ->get(['id','account_id','debit','credit','description'])->map(fn($row)=>[
                'id'=>(int)$row->id,'account_id'=>(int)$row->account_id,'debit'=>PayrollSheet::cents($row->debit),
                'credit'=>PayrollSheet::cents($row->credit),'description'=>$row->description,
            ])->all();
        return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
    }

    public static function verify(int $project,object $run,int $journal):void
    {
        $header=DB::table('journal_vouchers')->where('project_id',$project)->where('id',$journal)->whereNull('deleted_at')->first();
        $gross=PayrollSheet::cents($run->gross_total);
        abort_unless($header&&$header->type==='JV'&&$header->status==='approved'&&$header->reference===self::reference((int)$run->id)
            &&PayrollSheet::cents($header->total_debit)===$gross&&PayrollSheet::cents($header->total_credit)===$gross,409,'Approved salary journal evidence is inconsistent.');
        $audit=DB::table('employee_payroll_run_audits')->where('project_id',$project)->where('payroll_run_id',$run->id)
            ->where('action','approved')->where('details->journal_voucher_id',$journal)->first();
        if($audit){
            $saved=json_decode($audit->details,true);
            abort_unless(is_string($saved['journal_lines_hash']??null)&&hash_equals($saved['journal_lines_hash'],self::linesHash($journal)),
                409,'Approved salary journal line evidence changed.');
        }
        if(Schema::hasTable('daily_voucher_approvals')){
            abort_if(DB::table('daily_voucher_approvals')->where('project_id',$project)->where('source_table','journal_vouchers')
                ->where('source_id',$journal)->where('status','<>','approved')->exists(),409,'Salary Journal approval evidence is inconsistent.');
        }
        $batch=DB::table('finance_posting_journal_sources as s')->join('finance_posting_batches as b','b.id','=','s.posting_batch_id')
            ->where('s.journal_voucher_id',$journal)->where('b.project_id',$project)->whereNotNull('b.posted_at')
            ->whereNull('b.reversal_of_batch_id')->pluck('b.id');
        abort_unless($batch->count()===1&&!DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batch->first())->exists(),409,'Salary journal posting evidence is missing or reversed.');
        try {
            (new JournalVoucherReplayIntegrity())->assertIntact($project,$journal);
            PostedVoucherLedgerGate::assertLinked($project,(int)$batch->first());
        } catch(\RuntimeException $e) {
            throw new \DomainException('Salary journal failed its native ledger integrity check.',0,$e);
        }
        $inactive=DB::table('finance_posting_lines as line')->join('ledgers as ledger','ledger.id','=','line.legacy_ledger_id')
            ->where('line.posting_batch_id',$batch->first())->where(fn($q)=>$q->where('ledger.is_active','!=',1)
                ->when(Schema::hasColumn('finance_posting_lines','is_active'),fn($q)=>$q->orWhere('line.is_active','!=',1)))->exists();
        abort_if($inactive,409,'Salary journal contains inactive posting legs.');
    }
}
