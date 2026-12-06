<?php
namespace App\Services\Finance;

use Illuminate\Support\Facades\{DB,Schema};

final class DealerCommissionPaymentAllocation
{
    public const TABLE='dealer_commission_payment_allocations';

    private function money(mixed $value):string
    {
        if(!preg_match('/^\d{1,14}(?:\.\d{1,2})?$/D',(string)$value))
            throw new \DomainException('Invalid commission payment amount.');
        return bcadd((string)$value,'0',2);
    }

    /** Until allocation-aware release is implemented, every persisted allocation
     * reserves capacity, including rejected/voided sources. Never guess release. */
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
        $used='0.00';
        foreach(DB::table(self::TABLE)->where('commision_voucher_detail_id',$detail)->lockForUpdate()->get() as $allocation){
            if((int)$allocation->project_id!==$project||(int)$allocation->dealer_id!==$dealer)
                throw new \DomainException('Commission allocation scope mismatch.');
            $used=bcadd($used,$this->money($allocation->amount),2);
        }
        $available=bcsub($this->money($row->credit),$used,2);
        if(bccomp($available,'0',2)<0)throw new \DomainException('Commission allocation reconciliation required.');
        return ['id'=>$detail,'voucher_id'=>(int)$row->commision_voucher_id,'date'=>$row->voucher_date,
            'credit'=>$this->money($row->credit),'reserved'=>$used,'available'=>$available,'account'=>(int)$row->account_id];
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
        if(!$payment||$this->money($payment->amount_out)!==$amount||$this->money($payment->amount_in)!=='0.00'
            ||$legs->count()!==2||DB::table('ledgers')->where('customer_ledger_id',$source)->count()!==2
            ||$debit->count()!==1||$this->money($debit[0]->amount_in)!==$amount||$this->money($debit[0]->amount_out)!=='0.00'
            ||$legs->contains(fn($l)=>$l->type!==$series)
            ||$legs->reject(fn($l)=>(int)$l->id===(int)$debit[0]->id)->contains(fn($l)=>$this->money($l->amount_in)!=='0.00'||$this->money($l->amount_out)!==$amount)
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
            ->get(['p.amount','p.dealer_id','dealer.name as dealer_name','v.id as voucher_id','v.voucher_number','p.commision_voucher_detail_id'])
            ->map(fn($r)=>(array)$r)->all();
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

    public static function assertMetadataCorrection(array $before,array $next):void
    {
        foreach(['date','amount_in','amount_out','account_id','counter_account_id','customer_id','plot_id'] as $key){
            $old=$before[$key]??null;$new=$next[$key]??null;
            $same=in_array($key,['amount_in','amount_out'],true)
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
