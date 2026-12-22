<?php
namespace App\Support\Crm;

use App\Services\Finance\FinancialAmountColumns;

use App\Models\{Lead,User,PendingUpdate,ProjectHeadSubhead};
use App\Services\Finance\{FinanceWorkflowAccess,FinancialAccountMapping,OriginalJournalWorkflow,DailyVoucherApprovalWorkflow,PostedVoucherLedgerGate};
use App\Services\Communication\{LeadApprovalNotifications,NotificationRealtime};
use Illuminate\Support\Facades\{DB,Log};
use Illuminate\Validation\Rule;
use Carbon\CarbonImmutable;

final class RecurringBilling
{
    public const SCHEDULE='crm_recurring_billing_schedule';
    public const PERIOD='crm_recurring_billing_period';
    public const FREQUENCIES=['monthly'=>1,'quarterly'=>3,'yearly'=>12];

    public static function due(string $start,string $frequency,int $period): string
    {
        if(!isset(self::FREQUENCIES[$frequency])||$period<0||$period>1200)throw new \InvalidArgumentException('Invalid billing period');
        return CarbonImmutable::createFromFormat('!Y-m-d',$start,'Asia/Karachi')->addMonthsNoOverflow(self::FREQUENCIES[$frequency]*$period)->toDateString();
    }

    public static function allowed(User $actor,int $project,bool $write=false): bool
    {
        return LeadApprovalNotifications::projectAccess($actor,$project)&&$actor->can('read lead')&&$actor->can('read accounting')
            &&(!$write||($actor->can('update setting')&&$actor->can('update lead')));
    }

    private function schedules(int $project)
    {
        return PendingUpdate::where('table_name',self::SCHEDULE)->where('status','approved')->where('new_values->project_id',$project);
    }

    private function lead(User $actor,int $project,int $id,bool $write=false): Lead
    {
        $lead=app(CustomerProfile::class)->scope($actor,$project)->findOrFail($id);
        LeadRecordAccess::require($actor,$lead,$write?'update':'view');
        return $lead;
    }

    public function save(User $actor,int $project,array $input): void
    {
        abort_unless(self::allowed($actor,$project,true),403);
        $d=validator($input,[
            'reference'=>'required|ulid','version'=>'required|integer|min:0','lead_id'=>'required|integer|min:1',
            'service'=>'required|string|max:40','frequency'=>['required',Rule::in(array_keys(self::FREQUENCIES))],
            'fee'=>['required','regex:/^\\d{1,9}(?:\\.\\d{1,2})?$/D'],'start_date'=>'required|date_format:Y-m-d',
            'status'=>'required|in:active,paused,ended',
        ])->validate();
        abort_unless(bccomp($d['fee'],'0',2)>0,422,'Fee must be positive.');
        $d['fee']=bcadd($d['fee'],'0',2);
        $catalog=app(LeadCatalog::class)->all()['product'];
        abort_unless(!empty($catalog[$d['service']]['active']),422,'Select an active service.');
        DB::transaction(function()use($actor,$project,$d){
            abort_unless(DB::table('projects')->where('id',$project)->lockForUpdate()->first(),404);
            abort_unless(self::allowed($actor,$project,true),403);
            $lead=$this->lead($actor,$project,(int)$d['lead_id'],true);
            $lead=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($lead->id);
            LeadRecordAccess::require($actor,$lead,'update');
            abort_unless($lead->crm_business_type==='digital_agency',422,'Recurring service billing requires an agency customer.');
            $row=$this->schedules($project)->where('new_values->reference',$d['reference'])->lockForUpdate()->first();
            $old=$row?->new_values??[];
            if($row&&(int)$d['version']===0){
                foreach(['lead_id','service','frequency','fee','start_date','status'] as $key)abort_unless((string)($old[$key]??'')===(string)$d[$key],409);
                abort_unless((int)$row->submitted_by===(int)$actor->id,403);
                return;
            }
            abort_unless((int)($old['version']??0)===(int)$d['version'],409,'Schedule changed.');
            if($row){
                abort_unless((int)$row->record_id===(int)$lead->id,409);
                foreach(['lead_id','service','frequency','start_date'] as $field)abort_unless((string)$old[$field]===(string)$d[$field],422,'Schedule identity and billing anchor are immutable.');
                abort_if($old['status']==='ended'&&$d['status']!=='ended',422,'Ended schedule cannot resume.');
            }
            else {
                abort_if($this->schedules($project)->where('record_id',$lead->id)->where('new_values->service',$d['service'])->where('new_values->status','<>','ended')->exists(),409,'An active or paused schedule already exists for this customer and service.');
            }
            $v=$d+['project_id'=>$project,'next_period'=>0];
            $v['version']=(int)$d['version']+1;$v['next_period']=(int)($old['next_period']??0);$v['actor_id']=(int)$actor->id;
            if($row)$row->update(['new_values'=>$v]);
            else PendingUpdate::create(['table_name'=>self::SCHEDULE,'record_id'=>$lead->id,'status'=>'approved','submitted_by'=>$actor->id,'old_values'=>[],'new_values'=>$v]);
            app(NotificationRealtime::class)->campaignChanged($project);
        },3);
    }

    public function listing(User $actor,int $project): array
    {
        abort_unless(self::allowed($actor,$project),403);
        $rows=[];$history=[];$authorized=[];
        foreach($this->schedules($project)->orderByDesc('id')->cursor() as $row){
            $lead=Lead::where('project_id',$project)->where('is_active',1)->find($row->record_id);
            if(!$lead||!LeadRecordAccess::allows($actor,$lead,'view'))continue;
            $v=$row->new_values;unset($v['actor_id'],$v['project_id']);
            $authorized[$v['reference']]=['lead_id'=>(int)$lead->id,'customer'=>trim($lead->first_name.' '.$lead->last_name)];
            $v['customer']=trim($lead->first_name.' '.$lead->last_name);
            $v['next_due']=self::due($v['start_date'],$v['frequency'],(int)$v['next_period']);
            $v['can_edit']=self::allowed($actor,$project,true)&&LeadRecordAccess::allows($actor,$lead,'update');
            $v['can_generate']=$v['can_edit']&&$actor->can('finance sv create');
            $rows[]=$v;
        }
        foreach(PendingUpdate::where('table_name',self::PERIOD)->where('new_values->project_id',$project)->latest('id')->cursor() as $row){
            $v=$row->new_values;if(!isset($authorized[$v['schedule_ref']??'']))continue;
            if((int)$row->record_id!==$authorized[$v['schedule_ref']]['lead_id'])continue;
            $history[]=array_intersect_key($v,array_flip(['schedule_ref','service','period','due_date','fee','state','invoice_reference']))
                +['customer'=>$authorized[$v['schedule_ref']]['customer']]+$this->paymentSummary($project,(int)$row->record_id,$v);
        }
        return ['schedules'=>$rows,'history'=>$history];
    }

    // Create a service sales voucher through the existing finance workflow, never stock billing.
    public function prepare(User $actor,int $project,string $reference,int $expectedPeriod): bool
    {
        abort_unless(self::allowed($actor,$project,true),403);
        abort_unless($actor->can('finance sv create'),403);
        FinanceWorkflowAccess::authorize($project);
        return $this->generate($actor,$project,$reference,$expectedPeriod);
    }

    private function generate(User $actor,int $project,string $reference,int $expectedPeriod): bool
    {
        abort_unless(self::allowed($actor,$project,true)&&$actor->can('finance sv create'),403);
        \App\Services\Finance\FinanceConnectionGuard::assertAllowed();
        return DB::transaction(function()use($actor,$project,$reference,$expectedPeriod){
            DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $row=$this->schedules($project)->where('new_values->reference',$reference)->lockForUpdate()->firstOrFail();
            $v=$row->new_values;
            $lead=$this->lead($actor,$project,(int)$row->record_id,true);
            $lead=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($lead->id);
            LeadRecordAccess::require($actor,$lead,'update');
            abort_unless(self::allowed($actor,$project,true)&&$actor->can('finance sv create'),403);
            $existing=PendingUpdate::where('table_name',self::PERIOD)->where('record_id',$lead->id)->where('new_values->project_id',$project)->where('new_values->schedule_ref',$reference)->where('new_values->period',$expectedPeriod)->first();
            if($existing && isset($existing->new_values['voucher_id']))return $this->advancePosted($row,$existing,$project);
            if($existing)abort_unless(($existing->new_values['state']??null)==='awaiting_invoice_workflow',409);
            abort_unless($v['status']==='active'&&(int)$v['next_period']===$expectedPeriod,409,'Schedule is inactive or changed.');
            $due=self::due($v['start_date'],$v['frequency'],$expectedPeriod);
            abort_unless($due<=now('Asia/Karachi')->toDateString(),422,'Billing period is not due.');
            $fee=$existing?->new_values['fee']??$v['fee'];
            abort_unless(preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D',$fee)&&bccomp($fee,'0',2)>0,422,'Fee exceeds supported sales voucher precision.');
            $mapping=app(FinancialAccountMapping::class);
            $head=$mapping->head($project,'service.receivable');
            $income=$mapping->resolve($project,'service.income');
            $receivables=ProjectHeadSubhead::availableForPosting()->where('project_id',$project)->where('head_accounting_id',$head)
                ->where('customer_id',$lead->id)->whereNull('plot_id')->lockForUpdate()->get();
            abort_unless($receivables->count()===1,409,'Exactly one active customer service receivable account is required.');
            $debit=$receivables->first();
            $credit=ProjectHeadSubhead::availableForPosting()->where('project_id',$project)->findOrFail($income);
            abort_unless((int)$debit->id!==(int)$credit->id,409);
            $key='crm_service_'.hash('sha256',$project.':'.$reference.':'.$expectedPeriod);
            $invoiceRef='RB-'.$reference.'-'.($expectedPeriod+1);
            $description='Recurring service: '.$v['service'];
            $input=['date'=>$due,'reference'=>$invoiceRef,'description'=>$description,'accounts'=>[$debit->head_accounting_id,$credit->head_accounting_id],
                'sub_accounts'=>[$debit->id,$credit->id],'debit'=>[$fee,'0.00'],'credit'=>['0.00',$fee],'line_description'=>[$description,$description]];
            $workflow=app(OriginalJournalWorkflow::class);
            $approval=(bool)app(DailyVoucherApprovalWorkflow::class)->policy($project,'SV');
            $id=$approval?$workflow->createPendingSales($project,$key,$input,(int)$actor->id):$workflow->createAndPost($project,$key,$input,(int)$actor->id,'SV');
            $payload=['project_id'=>$project,'schedule_ref'=>$reference,'service'=>$v['service'],'period'=>$expectedPeriod,'due_date'=>$due,'fee'=>$fee,'state'=>'awaiting_approval','voucher_id'=>$id,'invoice_reference'=>$invoiceRef,'receivable_account_id'=>(int)$debit->id,'income_account_id'=>(int)$credit->id];
            if($existing){$existing->update(['new_values'=>$payload]);$period=$existing;}
            else $period=PendingUpdate::create(['table_name'=>self::PERIOD,'record_id'=>$lead->id,'status'=>'pending','submitted_by'=>$actor->id,'old_values'=>[],'new_values'=>$payload]);
            $v['version']++;$row->update(['new_values'=>$v]);
            $this->advancePosted($row,$period,$project);
            app(NotificationRealtime::class)->campaignChanged($project);
            return true;
        },3);
    }
    private function advancePosted(PendingUpdate $schedule,PendingUpdate $period,int $project): bool
    {
        $v=$schedule->new_values;$p=$period->new_values;
        if((int)$v['next_period']>(int)$p['period'])return false;
        $batch=DB::table('finance_posting_journal_sources as s')->join('finance_posting_batches as b','b.id','=','s.posting_batch_id')
            ->where('s.journal_voucher_id',$p['voucher_id'])->where('b.project_id',$project)->where('b.voucher_series','SV')->whereNull('b.reversal_of_batch_id')->first(['b.id']);
        if(!$batch){
            $status=DB::table('daily_voucher_approvals')->where('project_id',$project)->where('source_table','journal_vouchers')->where('source_id',$p['voucher_id'])->where('voucher_type','SV')->value('status');
            if($status==='rejected'&&$p['state']!=='rejected'){$p['state']='rejected';$period->update(['new_values'=>$p]);app(NotificationRealtime::class)->campaignChanged($project);}
            return false;
        }
        abort_if(DB::table('finance_posting_batches')->where('project_id',$project)->where('reversal_of_batch_id',$batch->id)->exists(),409,'Reversed billing voucher requires finance review.');
        $header=DB::table('journal_vouchers')->where('project_id',$project)->where('id',$p['voucher_id'])->where('type','SV')->whereNull('deleted_at')->first();
        abort_unless($header&&(string)$header->reference===$p['invoice_reference']&&(string)$header->date===$p['due_date']&&bccomp((string)$header->total_debit,$p['fee'],2)===0&&bccomp((string)$header->total_credit,$p['fee'],2)===0,409,'Billing voucher identity does not reconcile.');
        PostedVoucherLedgerGate::assertLinked($project,(int)$batch->id);
        $lines=DB::table('finance_posting_lines')->where('posting_batch_id',$batch->id)->get();
        abort_unless($lines->count()===2,409,'Billing voucher posting does not reconcile.');
        foreach([['receivable_account_id','debit','credit'],['income_account_id','credit','debit']] as [$account,$positive,$zero]){
            $line=$lines->firstWhere('project_head_subhead_id',$p[$account]);
            abort_unless($line&&(int)($line->is_active??1)===1&&bccomp((string)$line->$positive,$p['fee'],2)===0&&bccomp((string)$line->$zero,'0',2)===0,409,'Billing voucher posting does not reconcile.');
        }
        abort_unless((int)$v['next_period']===(int)$p['period'],409);
        abort_unless((int)$v['next_period']<1200,409,'Maximum billing period reached.');
        $p['state']='posted';$p['posting_batch_id']=(int)$batch->id;
        $period->update(['status'=>'approved','new_values'=>$p]);
        $v['next_period']++;$v['version']++;$schedule->update(['new_values'=>$v]);
        app(NotificationRealtime::class)->campaignChanged($project);
        return true;
    }

    /** CLI uses the persisted schedule operator, never a synthetic superadmin or session. */
    public function scan(?int $project=null,bool $preview=false): array
    {
        $result=['due'=>0,'processed'=>0,'failed'=>0,'skipped'=>0];
        $query=PendingUpdate::where('table_name',self::SCHEDULE)->where('status','approved');
        if($project!==null)$query->where('new_values->project_id',$project);
        foreach($query->lazyById(100) as $row){
            try{
                $v=$row->new_values;$pid=(int)$v['project_id'];$n=(int)$v['next_period'];
                $actor=User::find($v['actor_id']??0);
                if(!$actor||!self::allowed($actor,$pid,true)||!$actor->can('finance sv create')){++$result['skipped'];continue;}
                $this->lead($actor,$pid,(int)$row->record_id,true);
                if(self::due($v['start_date'],$v['frequency'],$n)>now('Asia/Karachi')->toDateString())continue;
                $existing=PendingUpdate::where('table_name',self::PERIOD)->where('record_id',$row->record_id)
                    ->where('new_values->project_id',$pid)->where('new_values->schedule_ref',$v['reference'])
                    ->where('new_values->period',$n)->first();
                if(($existing?->new_values['state']??null)==='rejected'){++$result['skipped'];continue;}
                if($v['status']!=='active'&&!isset($existing->new_values['voucher_id']))continue;
                ++$result['due'];
                if(!$preview&&$this->generate($actor,$pid,$v['reference'],$n))++$result['processed'];
            }catch(\Throwable $e){
                ++$result['failed'];
                Log::warning('Recurring billing schedule requires review.',['schedule_record'=>(int)$row->id,'error_type'=>get_class($e)]);
            }
        }
        return $result;
    }

    public static function settlement(string $fee,string $paid): array
    {
        if(bccomp($fee,'0',2)<=0||bccomp($paid,'0',2)<0)throw new \DomainException('Invalid billing settlement');
        $balance=bcsub($fee,$paid,2);
        return ['paid'=>bcadd($paid,'0',2),'outstanding'=>bccomp($balance,'0',2)>0?$balance:'0.00',
            'excess'=>bccomp($balance,'0',2)<0?bcsub('0',$balance,2):'0.00',
            'payment_status'=>bccomp($paid,'0',2)===0?'unpaid':(bccomp($paid,$fee,2)<0?'partially_paid':'paid')];
    }

    /** Exact invoice reference or invoice reference plus a unique receipt suffix.
     * No inferred allocation from unrelated customer receipts; no ledger writes.
     */
    private function paymentSummary(int $project,int $lead,array $p): array
    {
        $unavailable=['paid'=>null,'outstanding'=>null,'excess'=>null,'payment_status'=>'not_posted','receipts'=>[]];
        if(($p['state']??null)!=='posted')return $unavailable;
        try{
            $batch=(int)($p['posting_batch_id']??0);
            $ref=$p['invoice_reference'];$account=(int)$p['receivable_account_id'];
            if(!$batch||!DB::table('finance_posting_journal_sources as s')->join('finance_posting_batches as b','b.id','=','s.posting_batch_id')
                ->where('b.id',$batch)->where('b.project_id',$project)->where('b.voucher_series','SV')->where('s.journal_voucher_id',$p['voucher_id'])->exists()
                ||DB::table('finance_posting_batches')->where('project_id',$project)->where('reversal_of_batch_id',$batch)->exists())throw new \DomainException('Invoice posting unavailable');
            PostedVoucherLedgerGate::assertLinked($project,$batch);
            $paid='0.00';$receipts=[];
            $sources=DB::table('customer_ledger')->where('project_id',$project)->where('customer_id',$lead)->whereNull('plot_id')
                ->where('is_active',1)->where('is_approve',1)->whereIn('transaction_type',['CR','CCR','BOR'])
                ->where(fn($q)=>$q->where('reference',$ref)->orWhere('reference','like',$ref.'/%'))->get();
            foreach($sources as $source){
                if(!preg_match('/^'.preg_quote($ref,'/').'(?:\/[A-Za-z0-9-]{1,32})?$/D',(string)$source->reference))continue;
                $batches=DB::table('finance_posting_cash_sources as s')->join('finance_posting_batches as b','b.id','=','s.posting_batch_id')
                    ->where('s.customer_ledger_id',$source->id)->where('b.project_id',$project)->whereIn('b.voucher_series',['CR','CCR','BOR'])
                    ->whereNotNull('b.posted_at')->whereNull('b.reversal_of_batch_id')->get(['b.id']);
                if($batches->count()!==1)throw new \DomainException('Receipt posting requires review');
                $b=(int)$batches->first()->id;
                if(DB::table('finance_posting_batches')->where('project_id',$project)->where('reversal_of_batch_id',$b)->exists())continue;
                PostedVoucherLedgerGate::assertLinked($project,$b);
                $lines=DB::table('finance_posting_lines')->where('posting_batch_id',$b)->get();
                $leg=$lines->firstWhere('project_head_subhead_id',$account);
                if($lines->count()!==2||!$leg||(int)($leg->is_active??1)!==1||bccomp((string)$leg->debit,'0',2)!==0
                    ||bccomp((string)$leg->credit,(string)FinancialAmountColumns::credit($source,false),2)!==0||bccomp((string)FinancialAmountColumns::debit($source,false),'0',2)!==0
                    ||bccomp((string)FinancialAmountColumns::credit($source,false),'0',2)<=0)throw new \DomainException('Receipt account mismatch');
                if(in_array((int)$source->payment_type,[2,3],true)&&(int)$source->passing_status!==1)continue;
                $paid=bcadd($paid,(string)$leg->credit,2);
                $receipts[]=['reference'=>(string)$source->reference,'date'=>(string)$source->date,'amount'=>bcadd((string)$leg->credit,'0',2)];
            }
            return self::settlement($p['fee'],$paid)+['receipts'=>$receipts];
        }catch(\DomainException $e){
            return array_replace($unavailable,['payment_status'=>'review_required']);
        }
    }

}
