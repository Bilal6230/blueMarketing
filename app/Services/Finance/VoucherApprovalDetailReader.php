<?php

namespace App\Services\Finance;

use App\Models\DailyVoucherApproval;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Project-scoped, read-only details for the existing approval modal. */
final class VoucherApprovalDetailReader
{
    public function read(DailyVoucherApproval $approval): array
    {
        $project=(int)$approval->project_id;
        $base=['number'=>'—','date'=>null,'reference'=>null,'description'=>null,
            'amount'=>null,'status'=>(string)$approval->status,'lines'=>[],
            'created_at'=>null,'updated_at'=>null,'payment_type'=>null,
            'transaction_reference'=>null,'bank'=>null,'passing_date'=>null,
            'pending_edit'=>false,'revision_reason'=>null,'rejection_reason'=>$approval->rejection_reason,
            'edit_history'=>[]];
        $identity=app(ProjectVoucherDisplayIdentity::class);
        if ($approval->source_table==='customer_ledger' && Schema::hasTable('customer_ledger')) {
            $s=DB::table('customer_ledger')->where('id',$approval->source_id)
                ->where('project_id',$project)->first();
            if (!$s) return $base;
            $type=(string)$s->transaction_type;
            $number=$identity->lookup($project,'customer_ledger',(int)$s->id)
                ?: (($type==='CP'?'DR':$type).'-'.($s->type_id ?: $s->id));
            $base=array_merge($base,[
                'number'=>$number,'date'=>$s->date,'reference'=>$s->reference,
                'description'=>$s->description,
                'amount'=>(float)FinancialAmountColumns::sourceMagnitude($s),
                'created_at'=>$s->created_at??null,'updated_at'=>$s->updated_at??null,
                'payment_type'=>[1=>'Cash',2=>'Online',3=>'Cheque'][(int)$s->payment_type]??'Other',
                'transaction_reference'=>$s->t_number??null,'passing_date'=>$s->passing_date??null,
            ]);
            if (in_array($type,['CCR','CDR'],true) && Schema::hasTable('cash_voucher_attachments')
                && Schema::hasColumn('cash_voucher_attachments','status')) {
                $file=DB::table('cash_voucher_attachments')
                    ->where('project_id',$project)->where('customer_ledger_id',$s->id)
                    ->where('status','applied')
                    ->orderByDesc('id')->first(['id','original_name']);
                if ($file) {
                    $base['attachment_url']=route('finance.voucher.cash-only.attachment',['attachment'=>$file->id]);
                    $base['attachment_name']=$file->original_name;
                }
            }
            if (in_array($type,['CCR','CDR'],true)
                && $approval->status==='pending'
                && Schema::hasTable('cash_voucher_attachments')
                && Schema::hasColumn('cash_voucher_attachments','edit_snapshot_id')
                && Schema::hasColumn('cash_voucher_attachments','status')
                && Schema::hasTable('daily_voucher_edit_snapshots')
                && \App\Services\Finance\VoucherApproverAccess::mayDecide(
                    auth()->user(),$project,(int)$approval->assigned_approver_id,
                    (int)$approval->submitted_by,$approval->voucher_type)) {
                $file=DB::table('cash_voucher_attachments as file')
                    ->join('daily_voucher_edit_snapshots as snapshot',
                        'snapshot.id','=','file.edit_snapshot_id')
                    ->where('file.project_id',$project)
                    ->where('file.customer_ledger_id',$s->id)
                    ->where('file.status','pending')
                    ->where('snapshot.approval_id',$approval->id)
                    ->where('snapshot.status','pending')
                    ->orderByDesc('file.id')->first(['file.id','file.original_name']);
                if($file) {
                    $base['pending_attachment_url']=route('finance.voucher.cash-only.attachment',
                        ['attachment'=>$file->id]);
                    $base['pending_attachment_name']=$file->original_name;
                }
            }
            if ($s->bank_id && Schema::hasTable('banks')) {
                // Use the canonical bank lookup used by voucher create/edit.
                // The legacy banks table has no 'name' column in client DBs.
                $base['bank'] = getBankNameById((int) $s->bank_id) ?: null;
            }
            if (Schema::hasTable('ledgers')) {
                $direction=CanonicalLedgerProjection::expressions('l');
                $base['lines']=DB::table('ledgers as l')
                    ->join('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
                    ->leftJoin('head_accountings as h','h.id','=','a.head_accounting_id')
                    ->leftJoin('subhead_accountings as sub','sub.id','=','a.subhead_accounting_id')
                    ->where('a.project_id',$project)->where('l.customer_ledger_id',$s->id)
                    // BOR/BOP may have historical CR/CP source identity,
                    // while their canonical linked ledger legs use BOR/BOP.
                    ->whereIn('l.type',array_values(array_unique([$type,(string)$approval->voucher_type])))
                    ->orderBy('l.id')
                    ->select(['h.name as head','sub.name as child','l.detail as description','l.is_active'])
                    ->selectRaw("{$direction['debit']} AS debit, {$direction['credit']} AS credit")->get()
                    ->map(fn($l)=>['account'=>trim(($l->head??'').' / '.($l->child??''),' /'),
                        'description'=>$l->description,'debit'=>(float)$l->debit,
                        'credit'=>(float)$l->credit,'active'=>(int)$l->is_active===1])
                    ->all();
            }
        } elseif($approval->source_table==='finance_plot_approval_drafts'
            && in_array((string)$approval->voucher_type,['PPR','PP'],true)
            && Schema::hasTable('finance_plot_approval_drafts')){
            $draft=DB::table('finance_plot_approval_drafts')
                ->where('id',$approval->source_id)->where('project_id',$project)
                ->where('voucher_type',$approval->voucher_type)->first();
            if(!$draft)return $base;
            $payload=json_decode((string)$draft->payload_json,true);
            if(!is_array($payload))return $base;
            $isReceipt=$approval->voucher_type==='PPR';
            $amount=$isReceipt?(float)($payload['amount']??0):0;
            $lines=[];
            if($isReceipt){
                $lines[]=['account'=>'Cash / receipt account #'.(int)($payload['cash_account_id']??0),
                    'description'=>$payload['narration']??'',
                    'debit'=>$amount,'credit'=>0,'active'=>$approval->status==='approved'];
                foreach($payload['allocations']??[] as $item){
                    $lines[]=['account'=>'Plot #'.(int)($item['plot_id']??0),
                        'description'=>$payload['narration']??'',
                        'debit'=>0,'credit'=>(float)($item['amount']??0),
                        'active'=>$approval->status==='approved'];
                }
            }else{
                foreach($payload['items']??[] as $item){
                    $lineAmount=round((float)($item['area']??0)*(float)($item['unit_rate']??0),2);
                    $amount+=$lineAmount;
                    $lines[]=['account'=>'Inventory: '.(string)($item['plot_code']??''),
                        'description'=>$item['description']??'',
                        'debit'=>$lineAmount,'credit'=>0,'active'=>$approval->status==='approved'];
                }
                $lines[]=['account'=>'Seller #'.(int)($payload['seller_account_id']??0),
                    'description'=>$payload['narration']??'',
                    'debit'=>0,'credit'=>$amount,'active'=>$approval->status==='approved'];
            }
            $base=array_merge($base,[
                'number'=>$draft->source_number,'date'=>$draft->effective_date,
                'reference'=>null,'description'=>$payload['narration']??null,
                'amount'=>$amount,'created_at'=>$draft->created_at,
                'updated_at'=>$draft->updated_at,'lines'=>$lines,
            ]);
        } elseif($approval->source_table==='commision_vouchers'
            && $approval->voucher_type==='CV' && Schema::hasTable('commision_vouchers')){
            $voucher=DB::table('commision_vouchers')->where('id',$approval->source_id)
                ->where('project_id',$project)->first();
            if(!$voucher)return $base;
            $base=array_merge($base,[
                'number'=>$identity->lookup($project,'commission_voucher',(int)$voucher->id)
                    ?: 'CV-'.$voucher->voucher_number,
                'date'=>$voucher->date,'reference'=>$voucher->reference??null,
                'description'=>$voucher->description??null,
                'amount'=>(float)$voucher->total_debit,
                'created_at'=>$voucher->created_at,'updated_at'=>$voucher->updated_at,
            ]);
            $base['lines']=DB::table('commision_voucher_details as line')
                ->join('project_head_subheads as account',function($join)use($project){
                    $join->on('account.id','=','line.account_id')
                        ->where('account.project_id',$project);
                })
                ->leftJoin('head_accountings as head','head.id','=','account.head_accounting_id')
                ->leftJoin('subhead_accountings as sub','sub.id','=','account.subhead_accounting_id')
                ->where('line.commision_voucher_id',$voucher->id)
                ->whereNull('line.deleted_at')->orderBy('line.id')
                ->get(['head.name as head','sub.name as child',
                    'line.description','line.debit','line.credit'])
                ->map(fn($line)=>[
                    'account'=>trim(($line->head??'').' / '.($line->child??''),' /'),
                    'description'=>$line->description,'debit'=>(float)$line->debit,
                    'credit'=>(float)$line->credit,'active'=>$approval->status==='approved',
                ])->all();
        } elseif ($approval->source_table==='finance_bank_transfer_approval_drafts'
            && Schema::hasTable('finance_bank_transfer_approval_drafts')) {
            $draft=DB::table('finance_bank_transfer_approval_drafts as draft')
                ->leftJoin('project_bank_accounts as bank',function($join)use($project){
                    $join->on('bank.id','=','draft.bank_account_id')
                        ->where('bank.project_id',$project);
                })
                ->where('draft.id',$approval->source_id)->where('draft.project_id',$project)
                ->first(['draft.*','bank.bank_name','bank.account_title']);
            if(!$draft)return $base;
            $cash=DB::table('project_head_subheads as a')
                ->leftJoin('head_accountings as h','h.id','=','a.head_accounting_id')
                ->leftJoin('subhead_accountings as sub','sub.id','=','a.subhead_accounting_id')
                ->where('a.id',$draft->cash_account_id)->where('a.project_id',$project)
                ->first(['h.name as head','sub.name as child']);
            $cashLabel=trim(($cash->head??'').' / '.($cash->child??''),' /');
            $bankLabel=trim(($draft->bank_name??'').' / '.($draft->account_title??''),' /');
            $isDeposit=$draft->transfer_kind==='deposit';
            $base=array_merge($base,[
                'number'=>$approval->voucher_type.'-'.$draft->voucher_number,
                'date'=>$draft->effective_date,
                'reference'=>null,'description'=>$draft->narration,
                'amount'=>(float)$draft->amount,
                'bank'=>$bankLabel,
                'created_at'=>$draft->created_at,
                'updated_at'=>$draft->updated_at,
                'lines'=>[
                    ['account'=>$bankLabel,'description'=>$draft->narration,
                        'debit'=>$isDeposit?(float)$draft->amount:0,
                        'credit'=>$isDeposit?0:(float)$draft->amount,'active'=>false],
                    ['account'=>$cashLabel,'description'=>$draft->narration,
                        'debit'=>$isDeposit?0:(float)$draft->amount,
                        'credit'=>$isDeposit?(float)$draft->amount:0,'active'=>false],
                ],
            ]);
        } elseif (in_array($approval->source_table,['journal_vouchers','journal_voucher'],true) &&
            Schema::hasTable('journal_vouchers')) {
            $j=DB::table('journal_vouchers')->where('id',$approval->source_id)
                ->where('project_id',$project)->first();
            if (!$j) return $base;
            $stored=trim((string)($j->voucher_number??''));
            $base=array_merge($base,[
                'number'=>$identity->lookup($project,'journal_voucher',(int)$j->id)
                    ?: ($stored===''?$approval->voucher_type.'-'.$j->id:(preg_match('/^(JV|SV)-/i',$stored)?$stored:$approval->voucher_type.'-'.$stored)),
                'date'=>$j->date,'reference'=>$j->reference??null,'description'=>$j->description,
                'amount'=>max((float)($j->total_debit??0),(float)($j->total_credit??0)),
                'created_at'=>$j->created_at??null,'updated_at'=>$j->updated_at??null,
            ]);
            if (Schema::hasTable('journal_voucher_details')) {
                $base['lines']=DB::table('journal_voucher_details as d')
                    ->join('project_head_subheads as a','a.id','=','d.account_id')
                    ->leftJoin('head_accountings as h','h.id','=','a.head_accounting_id')
                    ->leftJoin('subhead_accountings as sub','sub.id','=','a.subhead_accounting_id')
                    ->where('a.project_id',$project)->where('d.journal_voucher_id',$j->id)
                    ->whereNull('d.deleted_at')->orderBy('d.id')
                    ->get(['h.name as head','sub.name as child','d.description',
                        'd.debit','d.credit'])
                    ->map(fn($d)=>['account'=>trim(($d->head??'').' / '.($d->child??''),' /'),
                        'description'=>$d->description,'debit'=>(float)$d->debit,
                        'credit'=>(float)$d->credit,'active'=>true])->all();
            }
        } else {
            return $base;
        }
        if ($approval->source_table==='customer_ledger' &&
            Schema::hasTable('daily_voucher_edit_snapshots')) {
            $snapshots=DB::table('daily_voucher_edit_snapshots')
                ->where('project_id',$project)->where('source_id',$approval->source_id)
                ->orderByDesc('id')->limit(25)->get();
            $base['edit_history']=$snapshots->map(function($snapshot) {
                $previous=FinancialAmountColumns::normalizeVoucherSnapshot(json_decode((string)$snapshot->before_snapshot,true)??[]);
                $proposed=FinancialAmountColumns::normalizeVoucherSnapshot(json_decode((string)$snapshot->proposed_snapshot,true)??[]);
                return [
                    'status'=>$snapshot->status,'reason'=>$snapshot->reason,
                    'created_at'=>$snapshot->created_at,
                    'before'=>$previous,'after'=>$proposed,
                ];
            })->all();
            $snapshot=DB::table('daily_voucher_edit_snapshots')
                ->where('project_id',$project)->where('source_id',$approval->source_id)
                ->where('approval_id',$approval->id)->where('status','pending')
                ->latest('id')->first();
            if ($snapshot) {
                $p=json_decode((string)$snapshot->proposed_snapshot,true);
                if (is_array($p)) {
                    $base['pending_edit']=true;
                    $base['revision_reason']=$snapshot->reason;
                    $base['date']=$p['date']??$base['date'];
                    $base['description']=$p['description']??$base['description'];
                    $base['amount']=FinancialAmountColumns::snapshotMagnitude($p);
                    // These are PROPOSED amounts. Original posted ledger lines
                    // remain in the line table and are explicitly labeled.
                    $base['proposed_amount']=$base['amount'];
                    $base['proposed_account_id']=$p['account_id']??null;
                }
            }
        }
        return $base;
    }
}
