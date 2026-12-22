<?php
// Local CLI, read-only evidence report. No customer names, CNICs or addresses.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Services\Finance\PostingGateway;
use App\Services\Finance\PostedVoucherLedgerGate;
use App\Services\Finance\SourceApprovalReadiness;
use App\Services\Finance\ExtraChargeBalance;
use App\Models\CustomerLedger;
use App\Services\Correspondence\NoticeBalanceCalculator;

$project = filter_var($argv[1] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$limit = filter_var($argv[2] ?? '10', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>100]]);
if (!$project || !$limit || !app()->environment('local','testing')) {
    fwrite(STDERR,"Usage on local/testing DB: php tools/correspondence/phase01_audit.php PROJECT_ID [LIMIT]\n"); exit(1);
}
$today = now()->toDateString();
echo "PROJECT $project DATE $today\n";
echo "Charge types: ".json_encode(DB::table('charge_types')->get(['id','name']))."\n";
echo "Roads (not confirmed blocks): ".json_encode(DB::table('plots as p')->join('roads as r','r.id','=','p.road_id')->where('p.project_id',$project)->where('p.sold',1)->whereNull('p.deleted_at')->groupBy('r.id','r.name')->selectRaw('r.id,r.name,count(*) as sold')->get())."\n";
// MySQL ENUM('0','1') must be compared as strings, not numeric indexes.
echo "Project booking states: ".json_encode(DB::table('bookings')->where('project_id',$project)
    ->groupBy('status','cancel_status')->selectRaw('status,cancel_status,count(*) as total,sum(case when deleted_at is null then 1 else 0 end) as non_archived')->get())."\n";
echo "Projects with bookings: ".json_encode(DB::table('bookings')->whereNull('deleted_at')->groupBy('project_id')->selectRaw('project_id,count(*) as total')->get())."\n";
$bookings = DB::table('bookings as b')->join('plots as p','p.id','=','b.plot_id')
    ->where('b.project_id',$project)->where('p.project_id',$project)
    ->where('b.cancel_status','0')->where('b.status','active')->whereNull('b.deleted_at')->whereNull('p.deleted_at')
    ->where('p.sold',1)->orderBy('b.id')->limit($limit)->get(['b.*']);
echo "Eligible sample bookings: ".$bookings->count()."\n";
if ($bookings->isEmpty()) {
    echo "NO_ELIGIBLE_BOOKINGS: check project, sold flag, booking state and archive status; no calculation verified.\n";
    exit(2);
}
$lines = (new PostingGateway())->postingLines($project,null,$today);
$groups = [];
foreach ($lines as $line) {
    if ($line['source_kind'] === 'cash') $groups[$line['source_id']][$line['posting_batch_id']][] = $line;
}
$fail = 0; $pass = 0;
foreach ($bookings as $b) {
    try {
        if (DB::table('bookings')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('cancel_status','0')->where('status','active')->whereNull('deleted_at')->count() !== 1)
            throw new DomainException('AMBIGUOUS_CURRENT_OWNER');
        $schedule = DB::table('booking_details')->where('booking_id',$b->id)->whereNull('deleted_at')->get(['id','due_date','amount'])->map(fn($r)=>(array)$r)->all();
        $receipts = [];
        $links = DB::table('booking_vouchers')->where('booking_id',$b->id)->where('voucher_series','PPR')->get();
        $ids = $links->pluck('customer_ledger_id')->filter()->all();
        $unlinked = DB::table('customer_ledger')->where('project_id',$project)->where('plot_id',$b->plot_id)
            ->where('transaction_type','PPR')->where('is_active',1)
            ->whereDate('date','<=',$today)->whereNotIn('id',$ids)->get();
        if ($unlinked->isNotEmpty()) {
            foreach ($unlinked as $receipt) {
                $owners = DB::table('bookings')->where('project_id',$project)->where('plot_id',$b->plot_id)
                    ->where('customer_id',$receipt->customer_id)->whereDate('booking_date','<=',$receipt->date)->pluck('id')->all();
                $existing = DB::table('booking_vouchers')->where('customer_ledger_id',$receipt->id)
                    ->get(['id','booking_id','project_id','plot_id','voucher_series']);
                $physical = DB::table('ledgers as l')->join('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
                    ->where('l.customer_ledger_id',$receipt->id)->get(['l.id','l.type','l.is_active',...\App\Services\Finance\FinancialAmountColumns::select('ledgers','l',true),'a.project_id','a.plot_id','a.customer_id']);
                $typed = array_keys($groups[$receipt->id] ?? []);
                $reason = $existing->isNotEmpty() ? 'EXISTING_LINK_REVIEW' :
                    ((int)$receipt->customer_id !== (int)$b->customer_id ? 'OWNER_MISMATCH' :
                    (count($owners)!==1 || (int)($owners[0]??0)!==(int)$b->id ? 'AMBIGUOUS_BOOKING_HISTORY' :
                    ($physical->isEmpty() && !$typed ? 'NO_POSTING_EVIDENCE' : 'LEGACY_LINK_CANDIDATE')));
                echo "PPR EVIDENCE ".json_encode(['booking_id'=>$b->id,'receipt_id'=>$receipt->id,
                    'reason'=>$reason,'amount'=>(string)\App\Services\Finance\FinancialAmountColumns::credit($receipt,true),'date'=>$receipt->date,
                    'payment_type'=>$receipt->payment_type,'approved'=>$receipt->is_approve,
                    'passing_status'=>$receipt->passing_status,'bank_posted'=>!empty($receipt->bank_post_at),
                    'candidate_booking_ids'=>$owners,'existing_links'=>$existing,'physical_legs'=>$physical->map(fn($leg)=>[
                        'id'=>$leg->id,'type'=>$leg->type,'active'=>$leg->is_active,'debit'=>\App\Services\Finance\FinancialAmountColumns::debit($leg,true),'credit'=>\App\Services\Finance\FinancialAmountColumns::credit($leg,true),
                        'project_match'=>(int)$leg->project_id===$project,'plot_match'=>(int)$leg->plot_id===(int)$b->plot_id,
                        'customer_match'=>(int)$leg->customer_id===(int)$b->customer_id]),
                    'typed_batches'=>$typed])."\n";
            }
            throw new DomainException('UNATTRIBUTED_PPR');
        }
        foreach ($links as $link) {
            $r = DB::table('customer_ledger')->where('id',$link->customer_ledger_id)->first();
            if (!$r || (int)$r->project_id !== $project || (int)$r->plot_id !== (int)$b->plot_id || (int)$r->customer_id !== (int)$b->customer_id || $r->transaction_type !== 'PPR')
                throw new DomainException('PPR_CONTEXT_MISMATCH');
            $batches = $groups[$r->id] ?? [];
            $original = []; $reversal = [];
            foreach ($batches as $batchId=>$legs) {
                PostedVoucherLedgerGate::assertLinked($project,(int)$batchId);
                if ($legs[0]['is_reversal']) $reversal[] = $legs;
                else $original[] = $legs;
            }
            if (count($original)>1 || count($reversal)>1 || ($reversal && !$original)) throw new DomainException('PPR_POSTING_AMBIGUOUS');
            $readiness = (new SourceApprovalReadiness())->inspect($project,'customer',(int)$r->id,'PPR');
            $effective = substr((string)$r->date,0,10);
            if ($original) {
                if ($original[0][0]['voucher_series'] !== 'PPR') throw new DomainException('PPR_POSTING_SERIES_MISMATCH');
                if (bccomp((string)\App\Services\Finance\FinancialAmountColumns::debit($r,true),'0',2)!==0) throw new DomainException('PPR_DEBIT_REVIEW_REQUIRED');
                $effective = $original[0][0]['effective_date'];
                $sum = '0.00';
                foreach ($original[0] as $leg) $sum = bcadd($sum,(string)$leg['debit'],2);
                if (bccomp($sum,(string)\App\Services\Finance\FinancialAmountColumns::credit($r,true),2)!==0) throw new DomainException('PPR_AMOUNT_MISMATCH');
                $state = $reversal ? 'reversed' : ($readiness['eligible'] ? 'verified' : 'unresolved');
            } elseif ((int)$r->is_active !== 1) $state = 'unresolved';
            elseif (in_array((int)$r->payment_type,[2,3],true) && in_array((int)$r->passing_status,[2,3],true)) $state = 'rejected';
            elseif (in_array((int)$r->payment_type,[2,3],true) && (int)$r->passing_status===0 && empty($r->bank_post_at)) $state = 'pending';
            else $state = 'unresolved';
            if (!in_array((int)$r->payment_type,[1,2,3],true)) $state = 'unresolved';
            $receipts[] = ['id'=>$r->id,'amount'=>(string)\App\Services\Finance\FinancialAmountColumns::credit($r,true),'effective_date'=>$effective,'state'=>$state];
        }
        $charges = [];
        $chargeLinks = DB::table('finance_extra_charge_sources')->where('booking_id',$b->id)->get();
        if (DB::table('customer_ledger')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('customer_id',$b->customer_id)->where('transaction_type','EC')->where('is_active',1)->whereNotIn('id',$chargeLinks->pluck('customer_ledger_id')->all())->exists())
            throw new DomainException('UNATTRIBUTED_EC');
        foreach ($chargeLinks as $link) {
            $charge = CustomerLedger::findOrFail($link->customer_ledger_id);
            if ((int)$charge->project_id!==$project || (int)$charge->plot_id!==(int)$b->plot_id || (int)$charge->customer_id!==(int)$b->customer_id)
                throw new DomainException('EC_CONTEXT_MISMATCH');
            if ((int)$charge->is_active!==1) throw new DomainException('EC_ARCHIVE_REVIEW_REQUIRED');
            $balance = (new ExtraChargeBalance())->read($charge);
            $type = DB::table('charge_types')->where('id',$link->charge_type_id)->value('name');
            // No label guessing: explicit fine IDs supplied by administrator.
            $fineIds = array_filter(explode(',',(string)getenv('NOTICE_FINE_TYPE_IDS')));
            if (!$type || !$fineIds) throw new DomainException('FINE_TYPE_MAPPING_REQUIRED');
            $charges[]=['id'=>$charge->id,'kind'=>in_array((string)$link->charge_type_id,$fineIds,true)?'fine':'other',
                'charged'=>bcdiv((string)$balance['charged_cents'],'100',2),'paid'=>bcdiv((string)$balance['paid_cents'],'100',2)];
        }
        $result=(new NoticeBalanceCalculator())->calculate((string)$b->total_price,$schedule,$receipts,$charges,$today);
        echo "BOOKING {$b->id} PLOT {$b->plot_id} ".json_encode($result)."\n"; $pass++;
    } catch (Throwable $e) {
        echo "BLOCKED BOOKING {$b->id}: ".$e->getMessage()."\n"; $fail++;
    }
}
echo "AUDIT CALCULATED=$pass BLOCKED=$fail (minor units; compare with actual ledger manually)\n";
exit($fail || !$pass ? 2 : 0);
