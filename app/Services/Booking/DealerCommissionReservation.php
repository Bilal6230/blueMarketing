<?php
namespace App\Services\Booking;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reservation is the exact active CV detail, not a second financial record. */
final class DealerCommissionReservation
{
    private function enabled():bool
    {
        return Schema::hasColumn('commision_voucher_details','booking_dealer_agreement_id');
    }
    public function linkFields(array $line):array
    {
        $id=$line['booking_dealer_agreement_id']??null;
        if(!$this->enabled()){
            if($id)throw new DomainException('CV_AGREEMENT_SCHEMA_REQUIRED');
            return [];
        }
        return ['booking_dealer_agreement_id'=>$id?(int)$id:null];
    }
    /** Only active approved sales are new choices; retain exact historical selections on edit. */
    public function options(int $project,array $retainedIds=[])
    {
        if(!$this->enabled())return collect();
        $retainedIds=array_values(array_unique(array_filter(array_map('intval',$retainedIds))));
        return DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->join('dealers as d','d.id','=','a.dealer_id')
            ->leftJoin('plots as pl','pl.id','=','b.plot_id')
            ->leftJoin('leads as customer',function($join){
                $join->on('customer.id','=','b.customer_id')->on('customer.project_id','=','b.project_id');
            })
            ->where('b.project_id',$project)->where('d.project_id',$project)
            ->where(function($q)use($retainedIds){
                $q->where(function($active){
                    $active->whereNull('b.deleted_at')->where('b.lifecycle_status','approved')
                        ->where('b.status','active')->where('b.cancel_status','0')->whereNull('b.cancel_posted_at')
                        ->whereExists(function($account){
                            $account->selectRaw('1')->from('project_head_subheads as p')
                                ->whereColumn('p.id','d.project_head_subhead_id')->whereColumn('p.project_id','b.project_id');
                        });
                });
                if($retainedIds)$q->orWhereIn('a.id',$retainedIds);
            })
            ->orderByDesc('a.id')->get(['a.id','a.dealer_name','b.final_booking_number','pl.name as plot_name',
                'b.customer_id','b.buyer_snapshot','customer.first_name','customer.last_name','b.status as booking_status',
                'b.lifecycle_status','b.cancel_status','b.cancel_posted_at','b.deleted_at','d.project_head_subhead_id'])
            ->map(function($row){
                $snapshot=json_decode((string)$row->buyer_snapshot,true);
                $name=trim((string)($snapshot['buyer_name']??''));
                $row->customer_name=$name!==''?$name:trim(($row->first_name??'').' '.($row->last_name??''));
                if($row->customer_name==='')$row->customer_name='Customer #'.$row->customer_id;
                $row->historical=$row->deleted_at!==null||$row->lifecycle_status!=='approved'
                    ||$row->booking_status!=='active'||(string)$row->cancel_status!=='0'||$row->cancel_posted_at!==null;
                unset($row->buyer_snapshot,$row->first_name,$row->last_name);
                return $row;
            });
    }
    /** A voucher-level selection is mapped only to its dealer's credit rows. */
    public function applyVoucherAgreement(int $project,array $lines,?int $agreementId):array
    {
        if(!$agreementId)return $lines;
        if(!$this->enabled())throw new DomainException('CV_AGREEMENT_SCHEMA_REQUIRED');
        $account=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->join('dealers as d','d.id','=','a.dealer_id')->where('a.id',$agreementId)
            ->where('b.project_id',$project)->where('d.project_id',$project)->whereNull('b.deleted_at')
            ->value('d.project_head_subhead_id');
        if(!$account)throw new DomainException('CV_AGREEMENT_ACCOUNT_MISMATCH');
        $matched=false;
        foreach($lines as &$line){
            if((int)$line['account_id']===(int)$account && bccomp((string)$line['credit'],'0',2)>0 && bccomp((string)$line['debit'],'0',2)===0){
                $line['booking_dealer_agreement_id']=$agreementId;$matched=true;
            }
        }
        unset($line);
        if(!$matched)throw new DomainException('CV_AGREEMENT_MATCHING_CREDIT_REQUIRED');
        return $lines;
    }
    public static function message(string $code):string
    {
        return match($code){
            'CV_AGREEMENT_MATCHING_CREDIT_REQUIRED','CV_AGREEMENT_ACCOUNT_MISMATCH'=>'Select the chosen booking dealer’s actual sub-account on a credit row.',
            'CV_AGREEMENT_REQUIRES_CREDIT'=>'Booking agreement can only be linked to a dealer credit row.',
            'CV_BOOKING_AGREEMENT_REQUIRED'=>'Select a booking agreement for the dealer credit.',
            'CV_COMMISSION_ELIGIBILITY_EXCEEDED'=>'Commission exceeds the available recovery-based eligibility.',
            'CV_ATTRIBUTION_REQUIRED'=>'Existing dealer commission requires reconciliation before another commission can be reserved.',
            'CV_MULTIPLE_AGREEMENTS_EDIT'=>'This existing voucher has multiple booking agreements and requires a reviewed correction.',
            default=>$code,
        };
    }
    public function sameLinks($old,array $lines):bool
    {
        foreach($old->values() as $i=>$row)
            if((int)($row->booking_dealer_agreement_id??0)!==(int)($lines[$i]['booking_dealer_agreement_id']??0))return false;
        return true;
    }
    public static function assertAmount(string $eligible,string $other,string $requested):void
    {
        if(bccomp(bcadd($other,$requested,2),$eligible,2)>0)
            throw new DomainException('CV_COMMISSION_ELIGIBILITY_EXCEEDED');
    }
    /** Caller owns the project lock; replace the current voucher only, never other reservations. */
    public function assertCapacity(int $project,array $lines,?int $source=null):void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('CV reservation requires transaction.');
        if(!$this->enabled()){
            foreach($lines as $line)$this->linkFields($line);
            return;
        }
        $totals=[];
        foreach($lines as $line){
            $id=(int)($line['booking_dealer_agreement_id']??0);
            $credit=(string)$line['credit'];
            $account=(int)$line['account_id'];
            if(!$id){
                if(bccomp($credit,'0',2)>0 && DB::table('dealers as d')
                    ->join('booking_dealer_agreements as a','a.dealer_id','=','d.id')
                    ->join('bookings as b','b.id','=','a.booking_id')
                    ->where('d.project_id',$project)->where('b.project_id',$project)
                    ->where('d.project_head_subhead_id',$account)->where('b.lifecycle_status','approved')
                    ->whereNull('b.deleted_at')->exists())
                    throw new DomainException('CV_BOOKING_AGREEMENT_REQUIRED');
                continue;
            }
            if(bccomp($credit,'0',2)<=0||bccomp((string)$line['debit'],'0',2)!==0)
                throw new DomainException('CV_AGREEMENT_REQUIRES_CREDIT');
            $valid=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
                ->join('dealers as d','d.id','=','a.dealer_id')->where('a.id',$id)
                ->where('b.project_id',$project)->where('d.project_id',$project)
                ->where('d.project_head_subhead_id',$account)->whereNull('b.deleted_at')->exists();
            if(!$valid)throw new DomainException('CV_AGREEMENT_ACCOUNT_MISMATCH');
            $totals[$id]=bcadd($totals[$id]??'0.00',$credit,2);
        }
        ksort($totals);
        foreach($totals as $id=>$requested){
            $estimate=app(DealerCommissionEligibility::class)->estimate($project,$id);
            if(!$estimate['authorization_ready'])throw new DomainException('CV_ATTRIBUTION_REQUIRED');
            $other=bcadd($estimate['approved'],$estimate['pending'],2);
            if($source){
                $ids=array_merge($estimate['approved_detail_ids'],$estimate['pending_detail_ids']);
                $own=DB::table('commision_voucher_details')->where('commision_voucher_id',$source)
                    ->where('booking_dealer_agreement_id',$id)->whereIn('id',$ids)->get(['credit']);
                foreach($own as $row)$other=bcsub($other,(string)$row->credit,2);
            }
            self::assertAmount($estimate['eligible'],$other,$requested);
        }
    }
    public function assertStoredCapacity(int $project,int $source):void
    {
        $lines=DB::table('commision_voucher_details')->where('commision_voucher_id',$source)
            ->whereNull('deleted_at')->get()->map(fn($row)=>(array)$row)->all();
        $this->assertCapacity($project,$lines,$source);
    }
    public function assertLegacyEditable(int $project,int $source,array $lines):void
    {
        if(!$this->enabled())return;
        DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
        if(DB::table('commision_voucher_details')->where('commision_voucher_id',$source)
            ->whereNull('deleted_at')->whereNotNull('booking_dealer_agreement_id')->exists())
            throw new DomainException('CV_LINKED_EDIT_REQUIRES_TYPED_WORKFLOW');
        foreach($lines as $line)if(!empty($line['booking_dealer_agreement_id']))
            throw new DomainException('CV_LINKED_EDIT_REQUIRES_TYPED_WORKFLOW');
        $this->assertCapacity($project,$lines,$source);
    }
}
