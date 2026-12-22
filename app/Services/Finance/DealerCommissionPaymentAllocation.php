<?php
namespace App\Services\Finance;

use Illuminate\Support\Facades\{DB,Schema};

final class DealerCommissionPaymentAllocation
{
    public const TABLE='dealer_commission_payment_allocations';
    public const RELEASES='dealer_commission_payment_releases';

    private function money(mixed $value):string
    {
        if(!preg_match('/^\d{1,14}(?:\.\d{1,2})?$/D',(string)$value))
            throw new \DomainException('Invalid commission payment amount.');
        return bcadd((string)$value,'0',2);
    }

    /** Only verified rejected or audited released payments restore capacity. */
    public function available(int $project,int $dealer,int $detail):array
    {
        if(!Schema::hasTable(self::TABLE))throw new \DomainException('Commission payment allocation migration required.');
        if(DB::transactionLevel()<1)throw new \LogicException('Project-locked transaction required.');
        $row=DB::table('commision_voucher_details as d')
            ->join('commision_vouchers as v','v.id','=','d.commision_voucher_id')
            ->join('dealers as dealer','dealer.project_head_subhead_id','=','d.account_id')
            ->join('booking_dealer_agreements as a','a.id','=','d.booking_dealer_agreement_id')
            ->join('bookings as b','b.id','=','a.booking_id')
            ->where('d.id',$detail)->where('dealer.id',$dealer)->where('dealer.project_id',$project)
            ->where('a.dealer_id',$dealer)->where('b.project_id',$project)->where('v.project_id',$project)
            ->where('v.status','approved')->whereNull('v.deleted_at')->whereNull('d.deleted_at')
            ->first(['d.*','v.date as voucher_date','dealer.id as dealer_id']);
        if(!$row || $this->money($row->debit)!=='0.00'||$this->money($row->credit)==='0.00')
            throw new \DomainException('Select an approved, attributed dealer commission credit.');
        $agreement=DB::table('booking_dealer_agreements')->where('id',$row->booking_dealer_agreement_id)->first();
        $position=app(\App\Services\Booking\DealerCommissionAttribution::class)->resolve($project,$agreement);
        if(!in_array($detail,$position['approved_detail_ids'],true))
            throw new \DomainException('Commission credit is not verified or has been reversed.');
        $used='0.00';$posted='0.00';$pending='0.00';$held='0.00';
        foreach(DB::table(self::TABLE)->where('commision_voucher_detail_id',$detail)->lockForUpdate()->get() as $allocation){
            if((int)$allocation->project_id!==$project||(int)$allocation->dealer_id!==$dealer)
                throw new \DomainException('Commission allocation scope mismatch.');
            $part=$this->money($allocation->amount);
            $status=$this->paymentStatus($project,(int)$allocation->customer_ledger_id,(int)$allocation->dealer_ledger_id,(string)$allocation->series);
            if(in_array($status,['released','rejected'],true))continue;
            $used=bcadd($used,$part,2);
            if($status==='posted')$posted=bcadd($posted,$part,2);
            elseif($status==='pending')$pending=bcadd($pending,$part,2);
            else $held=bcadd($held,$part,2);
        }
        $available=bcsub($this->money($row->credit),$used,2);
        if(bccomp($available,'0',2)<0)throw new \DomainException('Commission allocation reconciliation required.');
        return ['id'=>$detail,'voucher_id'=>(int)$row->commision_voucher_id,'date'=>$row->voucher_date,
            'credit'=>$this->money($row->credit),'reserved'=>$used,'posted'=>$posted,'pending'=>$pending,'held'=>$held,'available'=>$available,'account'=>(int)$row->account_id];
    }

    /** Derive status from persisted posting evidence; metadata approvals do not unpost a payment. */
    public function paymentStatus(int $project,int $sourceId,int $debitId,string $series):string
    {
        $source=DB::table('customer_ledger')->where('project_id',$project)->where('id',$sourceId)->first();
        $legs=DB::table('ledgers as l')->join('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
            ->where('a.project_id',$project)->where('l.customer_ledger_id',$sourceId)->get(['l.*']);
        if(!$source||!in_array($series,['DR','BOP'],true)||$legs->count()!==2
            ||DB::table('ledgers')->where('customer_ledger_id',$sourceId)->count()!==2
            ||!$legs->firstWhere('id',$debitId)||$legs->contains(fn($l)=>$l->type!==$series))
            return 'held';
        $debit=$legs->firstWhere('id',$debitId);
        $funding=$legs->first(fn($l)=>(int)$l->id!==$debitId);
        try{
            $amount=$this->money(FinancialAmountColumns::debit($source,false));
            if(bccomp($amount,'0',2)<=0||$this->money(FinancialAmountColumns::credit($source,false))!=='0.00'
                ||$this->money(FinancialAmountColumns::debit($debit,true))!==$amount||$this->money(FinancialAmountColumns::credit($debit,true))!=='0.00'
                ||$this->money(FinancialAmountColumns::debit($funding,true))!=='0.00'||$this->money(FinancialAmountColumns::credit($funding,true))!==$amount
                ||(int)$debit->project_head_subheads_id===(int)$funding->project_head_subheads_id)
                return 'held';
        }catch(\DomainException $e){return 'held';}
        $dealer=DealerPaymentAccount::dealer($project,(int)$debit->project_head_subheads_id);
        if(!$dealer||!in_array((string)$source->transaction_type,['CP',$series],true)
            ||($series==='DR'?(int)$source->payment_type!==1:!in_array((int)$source->payment_type,[2,3],true)))return 'held';
        $total='0.00';
        foreach(DB::table(self::TABLE)->where('customer_ledger_id',$sourceId)->get() as $row){
            if((int)$row->project_id!==$project||(int)$row->dealer_id!==(int)$dealer->id
                ||(int)$row->dealer_ledger_id!==$debitId||$row->series!==$series)return 'held';
            try{
                $part=$this->money($row->amount);
                if(bccomp($part,'0',2)<=0)return 'held';
                $total=bcadd($total,$part,2);
            }catch(\DomainException $e){return 'held';}
        }
        if($total!==$amount)return 'held';
        $approvals=Schema::hasTable('daily_voucher_approvals')
            ?DB::table('daily_voucher_approvals')->where('source_table','customer_ledger')
                ->where('source_id',$sourceId)->get():collect();
        if($approvals->count()>1||$approvals->contains(fn($a)=>(int)$a->project_id!==$project||$a->voucher_type!==$series))return 'held';
        $approval=$approvals->first();
        $release=Schema::hasTable(self::RELEASES)?DB::table(self::RELEASES)
            ->where('customer_ledger_id',$sourceId)->first():null;
        if($release){
            if((int)$release->project_id!==$project||$release->series!==$series
                ||$this->money($release->amount)!==$amount||(int)$source->is_active!==0
                ||$legs->contains(fn($l)=>(int)$l->is_active!==0))return 'held';
            if($series==='BOP'){
                if(!$release->bank_release_id||!Schema::hasTable('finance_bank_voucher_allocation_releases')
                    ||!DB::table('finance_bank_voucher_allocation_releases as r')
                        ->join('finance_bank_voucher_allocations as b','b.id','=','r.allocation_id')
                        ->where('r.id',$release->bank_release_id)->where('b.project_id',$project)
                        ->where('b.voucher_type','BOP')->where('b.voucher_id',$sourceId)
                        ->where('b.amount',$amount)->exists())return 'held';
            }
            return 'released';
        }
        if((int)$source->is_active===1&&!$legs->contains(fn($l)=>(int)$l->is_active!==1)){
            // Normal ERP direct posting leaves is_approve=0 when no approval
            // was submitted. Current policy must not reinterpret historical payments.
            if(!$approval&&in_array((int)$source->is_approve,[0,1],true))return 'posted';
            if($approval?->status==='approved'&&(int)$source->is_approve===1)return 'posted';
            // Same-source metadata corrections never unpost the original.
            // Require persisted snapshot evidence, not merely an active source.
            if($approval&&Schema::hasTable('daily_voucher_edit_snapshots')){
                $snapshot=DB::table('daily_voucher_edit_snapshots')->where('project_id',$project)
                    ->where('source_id',$sourceId)->where('approval_id',$approval->id)
                    ->orderByDesc('id')->first();
                $before=$snapshot?FinancialAmountColumns::normalizeVoucherSnapshot(json_decode((string)$snapshot->before_snapshot,true)??[]):null;
                $expected=match($approval->status){
                    'pending'=>['pending'],'approved'=>['applied','rejected'],'posted'=>['rejected','applied'],default=>[],
                };
                if($snapshot&&in_array($snapshot->status,$expected,true)&&is_array($before)
                    &&($before['commission_metadata_only']??false)===true
                    &&($before['active']??null)===1&&($before['series']??null)===$series
                    &&($before['commission_allocations']??null)===self::snapshot($project,$sourceId)
                    &&($before['debit']??null)===$amount)return 'posted';
            }
            return 'held';
        }
        if((int)$source->is_active===0&&!$legs->contains(fn($l)=>(int)$l->is_active!==0)){
            if($approval?->status==='pending')return 'pending';
            if($approval?->status==='rejected'&&(int)$source->is_approve!==1)return 'rejected';
        }
        return 'held';
    }

    public function assertPendingApproval(int $project,int $source,string $series):void
    {
        if(!Schema::hasTable(self::TABLE))return;
        if(!DB::table(self::TABLE)->where('customer_ledger_id',$source)->exists())return;
        if(DB::transactionLevel()<1)throw new \LogicException('Project-locked transaction required.');
        DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
        if(Schema::hasTable(self::RELEASES)&&DB::table(self::RELEASES)->where('customer_ledger_id',$source)->exists())
            throw new \DomainException('Released commission payment cannot be approved.');
        $evidence=$this->correctionEvidence($project,$source,0);
        if($evidence['series']!==$series)throw new \DomainException('Commission payment approval series mismatch.');
    }

    /** Rejection must not silently deactivate an already posted commission payment. */
    public function assertPendingRejection(int $project,int $source):void
    {
        if(!Schema::hasTable(self::TABLE)||!DB::table(self::TABLE)->where('customer_ledger_id',$source)->exists())return;
        $payment=DB::table('customer_ledger')->where('project_id',$project)->where('id',$source)->lockForUpdate()->first();
        if(!$payment||(int)$payment->is_active!==0
            ||DB::table('ledgers')->where('customer_ledger_id',$source)->where('is_active',1)->exists())
            throw new \DomainException('Commission payment rejection requires inactive posting evidence.');
    }

    /** Administrative void follows existing bank voucher semantics, preserving original rows. */
    public function voidCash(int $project,int $source,int $actor,string $reason):int
    {
        $reason=trim($reason);
        if($actor<1||mb_strlen($reason)<3||mb_strlen($reason)>200)
            throw new \DomainException('Valid commission payment reversal reason required.');
        return DB::transaction(function()use($project,$source,$actor,$reason){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            app(VoucherReversalPolicy::class)->assertEnabled($project,'DR');
            $this->assertReleaseAvailable($project,$source);
            if(Schema::hasTable('finance_posting_cash_sources')&&DB::table('finance_posting_cash_sources')
                ->where('customer_ledger_id',$source)->exists())
                throw new \DomainException('Typed commission payment requires its own offsetting posting lifecycle.');
            $evidence=$this->correctionEvidence($project,$source);
            $first=$evidence['commission_allocations'][0];
            if($this->paymentStatus($project,$source,$first['ledger_id'],$first['series'])!=='posted')
                throw new \DomainException('Only verified posted commission payments can be voided.');
            if($evidence['series']!=='DR')throw new \DomainException('Only cash DR can use cash void.');
            DB::table('customer_ledger')->where('project_id',$project)->where('id',$source)
                ->update(['is_active'=>0,'delete_reason'=>$reason,'updated_at'=>now()]);
            DB::table('ledgers')->where('customer_ledger_id',$source)
                ->whereIn('id',[$evidence['leg_id'],$evidence['counter_leg_id']])
                ->update(['is_active'=>0,'delete_reason'=>$reason,'update_by'=>$actor,'updated_at'=>now()]);
            return $this->recordRelease($project,$source,$actor,$reason,$evidence,'posted_void_release');
        },3);
    }

    public function assertReleaseAvailable(int $project,int $source):void
    {
        if(!Schema::hasTable(self::RELEASES))throw new \DomainException('Commission payment release migration required.');
        if(DB::table(self::RELEASES)->where('customer_ledger_id',$source)->exists())
            throw new \DomainException('Commission payment already released.');
        app(VoucherApprovalMutationGuard::class)->assertNoPendingCorrection($project,$source,true);
        if(Schema::hasTable('daily_voucher_approvals')&&DB::table('daily_voucher_approvals')
            ->where('project_id',$project)->where('source_table','customer_ledger')->where('source_id',$source)
            ->where('status','pending')->exists())throw new \DomainException('Decide pending approval before release.');
        if(Schema::hasTable('daily_voucher_edit_snapshots')&&DB::table('daily_voucher_edit_snapshots')
            ->where('project_id',$project)->where('source_id',$source)->where('status','pending')->exists())
            throw new \DomainException('Resolve pending correction before release.');
    }

    public function recordRelease(int $project,int $source,int $actor,string $reason,array $evidence,string $action,?int $bankRelease=null):int
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Project-locked transaction required.');
        if(!in_array($action,['posted_void_release','rejected_release'],true)
            ||($evidence['series']==='BOP')!==($bankRelease!==null))
            throw new \DomainException('Commission release action or bank evidence invalid.');
        if(DB::table('customer_ledger')->where('id',$source)->where('project_id',$project)->where('is_active',0)->count()!==1
            ||DB::table('ledgers')->where('customer_ledger_id',$source)->where('is_active',0)->count()!==2
            ||DB::table('ledgers')->where('customer_ledger_id',$source)->count()!==2)
            throw new \DomainException('Commission release requires inactive source and both ledger legs.');
        $releaseId=DB::table(self::RELEASES)->insertGetId([
            'project_id'=>$project,'customer_ledger_id'=>$source,'series'=>$evidence['series'],
            'amount'=>$evidence['debit'],'action'=>$action,'reason'=>$reason,'released_by'=>$actor,
            'bank_release_id'=>$bankRelease,'created_at'=>now(),'updated_at'=>now(),
        ]);
        app(\App\Services\Booking\DealerCrmActivity::class)->payment($project,$source,$action,$actor);
        return $releaseId;
    }

    public function options(int $project,int $dealer):array
    {
        if(!Schema::hasTable(self::TABLE))return [];
        return DB::transaction(function()use($project,$dealer){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $ids=DB::table('commision_voucher_details as d')->join('commision_vouchers as v','v.id','=','d.commision_voucher_id')
                ->join('dealers as dealer','dealer.project_head_subhead_id','=','d.account_id')
                ->where('dealer.id',$dealer)->where('dealer.project_id',$project)->where('v.project_id',$project)
                ->where('v.status','approved')->whereNull('v.deleted_at')->whereNull('d.deleted_at')
                ->whereNotNull('d.booking_dealer_agreement_id')->where('d.credit','>',0)->orderByDesc('d.id')->pluck('d.id');
            $result=[];
            foreach($ids as $id){
                try{$item=$this->available($project,$dealer,(int)$id);}
                catch(\DomainException $e){continue;}
                if(bccomp($item['available'],'0',2)<=0)continue;
                $item['number']=app(ProjectVoucherDisplayIdentity::class)->lookup($project,'commission_voucher',$item['voucher_id'])
                    ?: 'CV source #'.$item['voucher_id'];
                $result[]=$item;
            }
            return $result;
        });
    }

    public function allocate(int $project,int $dealer,int $detail,int $source,string $series,string $amount,int $actor):void
    {
        $this->allocateMany($project,$dealer,$source,$series,$amount,[['detail_id'=>$detail,'amount'=>$amount]],$actor);
    }

    public function allocateMany(int $project,int $dealer,int $source,string $series,string $amount,array $allocations,int $actor):void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Project-locked transaction required.');
        DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
        if(!in_array($series,['DR','BOP'],true))throw new \DomainException('Unsupported commission payment series.');
        $amount=$this->money($amount);
        if(count($allocations)<1||count($allocations)>100)throw new \DomainException('Select 1–100 commission credits.');
        $total='0.00';$prepared=[];$account=null;
        foreach($allocations as $allocation){
            $detail=(int)($allocation['detail_id']??0);
            if($detail<1||isset($prepared[$detail]))throw new \DomainException('Duplicate or invalid commission credit.');
            $part=$this->money($allocation['amount']??'');
            $target=$this->available($project,$dealer,$detail);
            if(bccomp($part,'0',2)<=0||bccomp($part,$target['available'],2)>0)
                throw new \DomainException('Payment exceeds remaining approved commission credit.');
            if($account!==null&&$account!==$target['account'])throw new \DomainException('Commission credits must use the same dealer account.');
            $account=$target['account'];$prepared[$detail]=$part;$total=bcadd($total,$part,2);
        }
        if(bccomp($total,$amount,2)!==0)throw new \DomainException('Allocated total must equal payment amount.');
        $payment=DB::table('customer_ledger')->where('project_id',$project)->where('id',$source)->lockForUpdate()->first();
        $legs=DB::table('ledgers as l')->join('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
            ->where('a.project_id',$project)->where('l.customer_ledger_id',$source)->get(['l.*']);
        $debit=$legs->where('project_head_subheads_id',$account)->values();
        if(!$payment||$this->money(FinancialAmountColumns::debit($payment,false))!==$amount||$this->money(FinancialAmountColumns::credit($payment,false))!=='0.00'
            ||$legs->count()!==2||DB::table('ledgers')->where('customer_ledger_id',$source)->count()!==2
            ||$debit->count()!==1||$this->money(FinancialAmountColumns::debit($debit[0],true))!==$amount||$this->money(FinancialAmountColumns::credit($debit[0],true))!=='0.00'
            ||$legs->contains(fn($l)=>$l->type!==$series)
            ||$legs->reject(fn($l)=>(int)$l->id===(int)$debit[0]->id)->contains(fn($l)=>$this->money(FinancialAmountColumns::debit($l,true))!=='0.00'||$this->money(FinancialAmountColumns::credit($l,true))!==$amount)
            ||!in_array((string)$payment->transaction_type,['CP',$series],true)
            ||($series==='DR'?(int)$payment->payment_type!==1:!in_array((int)$payment->payment_type,[2,3],true))
            ||DB::table(self::TABLE)->where('customer_ledger_id',$source)->exists())
            throw new \DomainException('Commission payment ledger evidence does not match allocation.');
        foreach($prepared as $detail=>$part)DB::table(self::TABLE)->insert(['project_id'=>$project,'dealer_id'=>$dealer,'customer_ledger_id'=>$source,
            'commision_voucher_detail_id'=>$detail,'dealer_ledger_id'=>$debit[0]->id,'series'=>$series,'amount'=>$part,
            'allocated_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
    }

    public function history(int $project,int $source):array
    {
        if(!Schema::hasTable(self::TABLE))return [];
        return DB::table(self::TABLE.' as p')->join('customer_ledger as c','c.id','=','p.customer_ledger_id')
            ->join('dealers as dealer','dealer.id','=','p.dealer_id')
            ->join('commision_voucher_details as d','d.id','=','p.commision_voucher_detail_id')
            ->join('commision_vouchers as v','v.id','=','d.commision_voucher_id')
            ->where('p.project_id',$project)->where('c.project_id',$project)->where('dealer.project_id',$project)
            ->where('v.project_id',$project)->where('p.customer_ledger_id',$source)->orderBy('p.id')
            ->get(['p.amount','p.dealer_id','dealer.name as dealer_name','v.id as voucher_id','v.voucher_number','p.commision_voucher_detail_id','p.dealer_ledger_id','p.series'])
            ->map(fn($r)=>array_merge((array)$r,['payment_status'=>$this->paymentStatus($project,$source,(int)$r->dealer_ledger_id,(string)$r->series)]))->all();
    }

    /** Metadata-only correction preserves all financial and allocation identities. */
    public static function snapshot(int $project,int $source):array
    {
        if(!Schema::hasTable(self::TABLE))return [];
        return DB::table(self::TABLE)->where('project_id',$project)
            ->where('customer_ledger_id',$source)->orderBy('id')->lockForUpdate()->get()
            ->map(fn($r)=>['id'=>(int)$r->id,'detail_id'=>(int)$r->commision_voucher_detail_id,
                'dealer_id'=>(int)$r->dealer_id,'ledger_id'=>(int)$r->dealer_ledger_id,
                'amount'=>bcadd((string)$r->amount,'0',2),'series'=>(string)$r->series])->all();
    }

    /**
     * Exact persisted payment and allocation evidence for metadata corrections.
     * Caller holds project lock. No change to source/leg amounts or activation.
     */
    public function correctionEvidence(int $project,int $sourceId,int $expectedActive=1):array
    {
        $allocations=self::snapshot($project,$sourceId);
        if(!$allocations||DB::table(self::TABLE)->where('customer_ledger_id',$sourceId)->count()!==count($allocations))throw new \DomainException('Commission allocation evidence missing or outside project.');
        $source=DB::table('customer_ledger')->where('project_id',$project)->where('id',$sourceId)->lockForUpdate()->first();
        if(!$source||(int)$source->is_active!==$expectedActive)throw new \DomainException('Allocated payment source state mismatch.');
        $series=$allocations[0]['series'];$dealer=$allocations[0]['dealer_id'];
        $debitId=$allocations[0]['ledger_id'];$total='0.00';$seen=[];
        $legs=DB::table('ledgers as l')->join('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
            ->where('a.project_id',$project)->where('l.customer_ledger_id',$sourceId)
            ->orderBy('l.id')->lockForUpdate()->get(['l.*']);
        if($legs->count()!==2||DB::table('ledgers')->where('customer_ledger_id',$sourceId)->count()!==2
            ||$legs->contains(fn($l)=>(int)$l->is_active!==$expectedActive||$l->type!==$series))
            throw new \DomainException('Allocated payment ledger ownership or state mismatch.');
        $debit=$legs->firstWhere('id',$debitId);
        $dealerRow=$debit?DealerPaymentAccount::dealer($project,(int)$debit->project_head_subheads_id):null;
        if(!$dealerRow||(int)$dealerRow->id!==$dealer)throw new \DomainException('Allocated dealer account mismatch.');
        foreach($allocations as $row){
            if($row['series']!==$series||$row['dealer_id']!==$dealer||$row['ledger_id']!==$debitId||isset($seen[$row['detail_id']]))
                throw new \DomainException('Commission allocation identity mismatch.');
            $seen[$row['detail_id']]=true;
            $target=$this->available($project,$dealer,$row['detail_id']);
            if($target['account']!==(int)$debit->project_head_subheads_id||bccomp($row['amount'],'0',2)<=0)
                throw new \DomainException('Commission allocation target mismatch.');
            $total=bcadd($total,$row['amount'],2);
        }
        if($this->money(FinancialAmountColumns::debit($source,false))!==$total||$this->money(FinancialAmountColumns::credit($source,false))!=='0.00'
            ||$this->money(FinancialAmountColumns::debit($debit,true))!==$total||$this->money(FinancialAmountColumns::credit($debit,true))!=='0.00')
            throw new \DomainException('Commission payment amount mismatch.');
        $funding=$legs->first(fn($l)=>(int)$l->id!==$debitId);
        if($this->money(FinancialAmountColumns::debit($funding,true))!=='0.00'||$this->money(FinancialAmountColumns::credit($funding,true))!==$total)
            throw new \DomainException('Commission funding amount mismatch.');
        $bank=null;
        if($series==='DR'){
            BalancedStandardVoucherIntegrity::assert('DR',$source,$legs);
            DealerPaymentAccount::assertOutgoing($project,'DR',(int)$funding->project_head_subheads_id,(int)$debit->project_head_subheads_id,(int)$source->payment_type);
        }elseif($series==='BOP'){
            $bank=DB::table('finance_bank_voucher_allocations')->where('project_id',$project)
                ->where('voucher_type','BOP')->where('voucher_id',$sourceId)->lockForUpdate()->first();
            if(!$bank||!in_array((int)$source->payment_type,[2,3],true)
                ||($bank->source_method==='online'?2:($bank->source_method==='cheque'?3:0))!==(int)$source->payment_type
                ||DB::table('finance_bank_voucher_allocation_releases')->where('allocation_id',$bank->id)->exists())
                throw new \DomainException('Verified bank allocation unavailable for correction.');
            BalancedBankVoucherIntegrity::assert($project,'BOP',$source,$bank,$legs);
        }else throw new \DomainException('Unsupported commission payment series.');
        return [
            'commission_metadata_only'=>true,'commission_allocations'=>$allocations,
            'series'=>$series,'date'=>(string)$source->date,
            'credit'=>$this->money(FinancialAmountColumns::credit($source,false)),'debit'=>$total,
            'account_id'=>(int)$legs[0]->project_head_subheads_id,'counter_account_id'=>(int)$legs[1]->project_head_subheads_id,
            'customer_id'=>$source->customer_id,'plot_id'=>$source->plot_id,
            'active'=>(int)$source->is_active,'type'=>(string)$source->transaction_type,'type_id'=>(int)$source->type_id,
            'leg_id'=>(int)$legs[0]->id,'counter_leg_id'=>(int)$legs[1]->id,
            'payment_type'=>(int)$source->payment_type,'source_reference'=>(string)$source->reference,
            'description'=>(string)$source->description,
            'source_bank'=>[$source->t_number??null,$source->bank_id??null,$source->passing_date??null,$source->cheque_purpose??null],
            'bank_allocation'=>$bank?[(int)$bank->id,(int)$bank->source_id,(int)$bank->bank_account_id,(string)$bank->source_method,$this->money($bank->amount)]:null,
            'ledger_evidence'=>$legs->map(fn($l)=>['id'=>(int)$l->id,'account'=>(int)$l->project_head_subheads_id,
                'type'=>(string)$l->type,'type_id'=>(int)$l->type_id,'number'=>(string)$l->voucher_number,
                'date'=>(string)$l->date,'reference'=>(string)$l->reference,'detail'=>(string)$l->detail,
                'debit'=>$this->money(FinancialAmountColumns::debit($l,true)),'credit'=>$this->money(FinancialAmountColumns::credit($l,true))])->all(),
        ];
    }

    public function applyMetadataCorrection(int $project,int $source,array $before,array $next):void
    {
        $before=FinancialAmountColumns::normalizeVoucherSnapshot($before);
        $next=FinancialAmountColumns::normalizeVoucherSnapshot($next);
        $current=$this->correctionEvidence($project,$source);
        if($current!==$before)throw new \DomainException('Commission payment evidence changed while correction was pending.');
        self::assertMetadataCorrection($before,$next);
        foreach($before as $key=>$value){
            if($key!=='description'&&(!array_key_exists($key,$next)||$next[$key]!==$value))
                throw new \DomainException('Commission payment correction cannot change financial evidence.');
        }
        DB::table('customer_ledger')->where('project_id',$project)->where('id',$source)
            ->update(['description'=>$next['description'],'updated_at'=>now()]);
        DB::table('ledgers')->where('customer_ledger_id',$source)
            ->whereIn('id',[$before['leg_id'],$before['counter_leg_id']])
            ->update(['detail'=>$next['description'],'updated_at'=>now()]);
    }

    public static function assertMetadataCorrection(array $before,array $next):void
    {
        foreach(['date','credit','debit','account_id','counter_account_id','customer_id','plot_id'] as $key){
            $old=$before[$key]??null;$new=$next[$key]??null;
            $same=in_array($key,['credit','debit'],true)
                ? bccomp((string)$old,(string)$new,2)===0 : (string)$old===(string)$new;
            if(!$same)throw new \DomainException('Allocated payment financial fields are protected; use allocation-aware reversal and replacement.');
        }
    }

    public static function assertPaymentMutable(int $project,int $source):void
    {
        if(Schema::hasTable(self::TABLE)&&DB::table(self::TABLE)->where('project_id',$project)->where('customer_ledger_id',$source)->exists())
            throw new \DomainException('Allocated commission payment requires an allocation-aware correction or reversal.');
    }

    public static function assertCommissionMutable(int $project,int $voucher):void
    {
        if(Schema::hasTable(self::TABLE)&&DB::table(self::TABLE.' as p')
            ->join('commision_voucher_details as d','d.id','=','p.commision_voucher_detail_id')
            ->where('p.project_id',$project)->where('d.commision_voucher_id',$voucher)->exists())
            throw new \DomainException('Commission has payment allocations; reconcile payments before correction or reversal.');
    }
}
