<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class PassedBankSourcePickerController extends Controller
{
    /**
     * Read-only source picker. A verified management record is NOT permission
     * to create an accounting posting: posting needs an atomic single-use claim.
     */
    public function index(Request $request)
    {
        // The finance.action route guard already enforces the request's
        // series-specific Create grant. Never require hidden legacy permissions.
        $project=(int)getSelectedTown();
        abort_unless($project>0 && DB::table('projects')->where('id',$project)->exists(),403);
        $input=$request->validate([
            // Shared custody picker contract for all seven requested families.
            // Existing CR/DR/BOR/BOP callers may omit voucher_series until
            // migrated; supplying it validates the requested debit/credit side.
            'voucher_series'=>['nullable',Rule::in(['CR','DR','BOR','BOP','BD','BW','PPR','ECP'])],
            'method'=>['required',Rule::in(['online','cheque'])],
            'direction'=>['required',Rule::in(['receipt','payment'])],
            'search'=>['nullable','string','max:120'],
            'customer_id'=>['required_if:voucher_series,PPR,ECP','nullable','integer','min:1'],
            'draft_booking_id'=>['nullable','integer','min:1'],
        ]);
        abort_unless(Schema::hasTable('finance_bank_voucher_allocations')
            && Schema::hasTable('finance_bank_voucher_allocation_releases'),409,
            'Partial bank source allocation migration is required.');
        $search=trim((string)($input['search']??''));
        $direction=$input['direction']==='receipt'?'receipt':'payment';
        $seriesDirection=[
            'CR'=>'receipt','DR'=>'payment',
            'BOR'=>'receipt','BOP'=>'payment',
            'BD'=>'receipt','BW'=>'payment','PPR'=>'receipt','ECP'=>'receipt',
        ];
        if(!empty($input['voucher_series'])
            && ($seriesDirection[$input['voucher_series']]??null)!==$direction) {
            abort(422,'Selected voucher series and bank source direction do not match.');
        }

        $customerAccounts=null;
        if (in_array($input['voucher_series']??null,['PPR','ECP'],true)) {
            try {
                $customerAccounts=app(\App\Services\Finance\VerifiedReceiptParty::class)
                    ->accountIds($project,(int)$input['customer_id']);
            } catch (\DomainException $e) {
                abort(422,$e->getMessage());
            }
        }

        if($input['method']==='online'){
            abort_unless(Schema::hasTable('finance_online_intakes') &&
                Schema::hasTable('finance_online_confirmation_events') &&
                Schema::hasTable('finance_online_voucher_claims'),409,
                'Verified online intake and claim migrations are required.');
            $rows=DB::table('finance_online_intakes as i')
                ->join('finance_online_confirmation_events as verified',function($join)use($project){
                    $join->on('verified.online_intake_id','=','i.id')
                        ->where('verified.project_id',$project)
                        ->where('verified.from_status','pending')
                        ->where('verified.to_status','confirmed');
                })
                ->whereColumn('verified.transaction_type','i.type')
                ->where('i.project_id',$project)->where('i.status','confirmed')
                ->where('i.type',$direction)
                ->whereRaw("i.amount > COALESCE((SELECT SUM(a.amount) FROM finance_bank_voucher_allocations a WHERE a.project_id = i.project_id AND a.source_method = 'online' AND a.source_id = i.id AND NOT EXISTS (SELECT 1 FROM finance_bank_voucher_allocation_releases r WHERE r.allocation_id = a.id)), 0)")
                ->whereExists(function($q)use($project){
                    $q->selectRaw('1')->from('finance_online_confirmation_events as e')
                        ->whereColumn('e.online_intake_id','i.id')
                        ->where('e.project_id',$project)
                        ->where('e.from_status','pending')->where('e.to_status','confirmed')
                        ->whereColumn('e.transaction_type','i.type');
                })->whereNotExists(function($q)use($project){
                    $q->selectRaw('1')->from('finance_online_voucher_claims as c')
                        ->whereColumn('c.online_intake_id','i.id')->where('c.project_id',$project);
                });
            if($customerAccounts!==null)$rows->whereIn('i.account_mapping_id',$customerAccounts);
            if($search!=='')$rows->where('i.reference','like','%'.$search.'%');
            $items=$rows->orderByDesc('i.id')->limit(100)->get([
                'i.id','i.reference','i.transaction_date','i.amount','i.sending_bank',
                'i.receiving_bank','i.purpose','i.account_mapping_id','verified.verification_date',
                'verified.original_amount as confirmed_amount',
            ])->filter(fn($i)=>\App\Services\Finance\BankSourceCorrectionEvidence::matchesOnlineAmount(
                $project,(int)$i->id,$i->confirmed_amount,$i->amount))->map(fn($i)=>[
                'id'=>(int)$i->id,'method'=>'online','reference'=>(string)$i->reference,
                'date'=>(string)$i->transaction_date,'passing_date'=>(string)$i->verification_date,
                'amount'=>(string)$i->amount,'bank'=>(string)($direction==='receipt'?$i->receiving_bank:$i->sending_bank),
                'purpose'=>(string)($i->purpose??''),'account_mapping_id'=>(int)$i->account_mapping_id,
                'status'=>'Confirmed',
                'sending_bank'=>(string)$i->sending_bank,
                'receiving_bank'=>(string)$i->receiving_bank,
            ]);
        } else {
            abort_unless(Schema::hasTable('finance_cheque_intakes') &&
                Schema::hasTable('finance_cheque_intake_actions') &&
                Schema::hasColumn('finance_cheque_intake_actions','verification_confirmed_at'),
                409,'Verified cheque intake migration is required.');
            abort_unless(Schema::hasTable('finance_cheque_voucher_claims'),409,
                'Cheque voucher claim migration is required.');
            $rows=DB::table('finance_cheque_intakes as c')
                ->where('c.project_id',$project)->where('c.status','cleared')
                ->where('c.direction', !empty($input['voucher_series'])
                    ? \App\Services\Finance\VerifiedBankInstrument::chequeDirection($input['voucher_series'])
                    : ($direction==='receipt'?'in':'out'))
                ->whereRaw("c.amount > COALESCE((SELECT SUM(a.amount) FROM finance_bank_voucher_allocations a WHERE a.project_id = c.project_id AND a.source_method = 'cheque' AND a.source_id = c.id AND NOT EXISTS (SELECT 1 FROM finance_bank_voucher_allocation_releases r WHERE r.allocation_id = a.id)), 0)")
                ->whereNotExists(function($q)use($project){
                    $q->selectRaw('1')->from('finance_cheque_voucher_claims as claim')
                        ->whereColumn('claim.cheque_intake_id','c.id')
                        ->where('claim.project_id',$project);
                })
                ->whereExists(function($q)use($project){
                    $q->selectRaw('1')->from('finance_cheque_intake_actions as a')
                        ->whereColumn('a.cheque_intake_id','c.id')->where('a.project_id',$project)
                        ->where('a.action','cleared')
                        ->whereNotNull('a.verification_confirmed_at');
                });
            if($customerAccounts!==null)$rows->whereIn('c.account_mapping_id',$customerAccounts);
            if($search!=='')$rows->where('c.cheque_number','like','%'.$search.'%');
            $items=$rows->orderByDesc('c.id')->limit(100)->get([
                'c.id','c.cheque_number','c.cheque_title','c.cheque_date','c.amount','c.bank_name',
                'c.purpose','c.account_mapping_id',
            ])->map(function($c)use($project){
                $verified=DB::table('finance_cheque_intake_actions')->where('project_id',$project)
                    ->where('cheque_intake_id',$c->id)->where('action','cleared')
                    ->whereNotNull('verification_confirmed_at')->orderByDesc('id')->first(['action_date','bank_name']);
                return [
                    'id'=>(int)$c->id,'method'=>'cheque','reference'=>(string)$c->cheque_number,
                    'date'=>(string)$c->cheque_date,'passing_date'=>(string)($verified->action_date??''),
                    'amount'=>(string)$c->amount,'bank'=>(string)($verified->bank_name?:$c->bank_name),
                    'purpose'=>(string)($c->purpose??''),'account_mapping_id'=>(int)$c->account_mapping_id,
                    'status'=>'Cleared',
                    'cheque_title'=>(string)$c->cheque_title,
                    'cheque_last4'=>substr((string)$c->cheque_number,-4),
                ];
            });
        }
        // Pending correction approval freezes new vouchers; otherwise an
        // approver might decide on a stale graph and leave mixed postings.
        if(Schema::hasTable('finance_bank_correction_requests')) {
            $pendingIds=DB::table('finance_bank_correction_requests')
                ->where('project_id',$project)->where('source_method',$input['method'])
                ->where('status','pending')->pluck('source_id')->all();
            $items=$items->reject(fn(array $row)=>in_array($row['id'],$pendingIds))->values();
        }
        // Display remaining balance and explicit Partial/Available status, but never
        // trust picker values for saving: the writer recalculates under row locks.
        $ids=$items->pluck('id')->all();
        $used=$ids ? DB::table('finance_bank_voucher_allocations as a')
            ->where('a.project_id',$project)->where('a.source_method',$input['method'])
            ->whereIn('a.source_id',$ids)
            ->whereNotExists(function($q){
                $q->selectRaw('1')->from('finance_bank_voucher_allocation_releases as r')
                    ->whereColumn('r.allocation_id','a.id');
            })->select('a.source_id')
            ->selectRaw('SUM(a.amount) AS allocated')->groupBy('a.source_id')->get()
            ->keyBy('source_id') : collect();
        $items=$items->map(function(array $row)use($used){
            $total=(int)round((float)$row['amount']*100);
            $allocated=(int)round((float)($used->get($row['id'])->allocated??0)*100);
            $remaining=max(0,$total-$allocated);
            $row['remaining_amount']=number_format($remaining/100,2,'.','');
            $row['allocated_amount']=number_format($allocated/100,2,'.','');
            $row['source_status']=$row['status'];
            $row['status']=$allocated>0?'Partial':'Available';
            return $row;
        })->filter(fn(array $row)=>(float)$row['remaining_amount']>0)->values();
        // Reserved instruments must not be offered to another booking or a normal voucher.
        $draftId=(int)($input['draft_booking_id']??0);
        if($draftId){
            abort_unless(config('booking.lifecycle_enabled',false) && $request->user()->can('read booking')
                && ($input['voucher_series']??null)==='CR' && $direction==='receipt',403);
            abort_unless(\App\Models\Booking::lifecycleQuery()->where('project_id',$project)
                ->whereIn('lifecycle_status',['draft','returned'])->whereKey($draftId)->exists(),404);
        }
        if(Schema::hasTable('booking_edit_audits')){
            $open=\App\Services\Booking\PendingDraftInstrument::open($project);
            $method=$input['method'];
            $items=$items->filter(function(array $row)use($open,$method,$draftId){
                $owner=$open[$method.':'.$row['id']]??null;
                return !$owner || ($draftId>0 && (int)$owner['booking_id']===$draftId);
            })->map(function(array $row)use($open,$method){
                $row['reserved_for_draft']=isset($open[$method.':'.$row['id']]);
                return $row;
            })->values();
        }
        $mappingIds=$items->pluck('account_mapping_id')->filter()->unique()->all();
        $mappings=$mappingIds
            ? DB::table('project_head_subheads as p')
                ->join('head_accountings as h','h.id','=','p.head_accounting_id')
                ->where('p.project_id',$project)->whereIn('p.id',$mappingIds)
                ->get(['p.id','p.head_accounting_id','p.subhead_accounting_id','h.acct_type'])
                ->keyBy('id') : collect();
        $items=$items->map(function(array $row)use($mappings){
            $mapping=$mappings->get($row['account_mapping_id']);
            $row['head_id']=$mapping?(int)$mapping->head_accounting_id:null;
            $row['subhead_id']=$mapping?(int)$mapping->subhead_accounting_id:null;
            $row['account_type']=$mapping?(int)$mapping->acct_type:null;
            return $row;
        });
        if (in_array($input['voucher_series']??null,['PPR','ECP'],true)) {
            $items=$items->map(function(array $row)use($project){
                try {
                    $bank=app(\App\Services\Finance\PprBankProfile::class)->resolve($project,$row['method'],$row['id']);
                    $row['funding_account_mapping_id']=(int)$bank->account_mapping_id;
                    $row['bank']=(string)($bank->bank_name??$row['bank']);
                    $row['funding_error']=null;
                } catch (\DomainException $error) {
                    $row['funding_account_mapping_id']=null;
                    $row['funding_error']=$error->getMessage();
                }
                return $row;
            });
        }
        return response()->json(['data'=>$items,'count'=>$items->count(),'source_only'=>true,
            'message'=>'Verified management records with remaining allocatable balances. Saving a voucher reserves only its selected amount.'])
            ->header('Cache-Control','private, no-store');
    }
}
