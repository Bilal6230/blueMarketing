<?php
namespace App\Services\Dashboard;

use App\Services\Finance\{CommissionVoucherIntegrityInspector,CommissionReversalEvidence,CommissionVoucherNumber,ProjectVoucherDisplayIdentity,PostedVoucherLedgerGate};
use App\Services\Booking\DealerCommissionAttribution;
use Illuminate\Support\Facades\DB;

final class CommissionVoucherReport
{
    public function report(int $project):array
    {
        return DB::transaction(function()use($project){
            DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $rows=[];$attributions=[];
            foreach(DB::table('commision_vouchers')->where('project_id',$project)->orderByDesc('id')->get() as $v){
                $id=(int)$v->id;$issues=[];$verified='0.00';$reserved='0.00';$details=[];
                $approval=DB::table('daily_voucher_approvals')->where('source_table','commision_vouchers')->where('source_id',$id)->get();
                $central=$approval->first();
                $claims=DB::table('finance_posting_commission_sources')->where('commision_voucher_id',$id)->pluck('posting_batch_id');
                $active=DB::table('ledgers')->where('type','CV')->where('type_id',$id)->where('is_active',1)->exists();
                $status='Review required';
                try{
                    if($approval->count()>1||($central&&((int)$central->project_id!==$project||$central->voucher_type!=='CV')))
                        throw new \DomainException('CV_APPROVAL_SCOPE_MISMATCH');
                    if($v->deleted_at!==null||$v->status==='rejected'||$central?->status==='rejected'){
                        if($active||$claims->isNotEmpty()||$v->status==='approved')throw new \DomainException('CV_INACTIVE_SOURCE_RECONCILIATION_REQUIRED');
                        $status=$v->deleted_at!==null?'Withdrawn':'Rejected';
                    }else{
                        $inspection=app(CommissionVoucherIntegrityInspector::class)->inspect($project,$id);
                        if(!$inspection['header_details_consistent'])throw new \DomainException('CV_HEADER_DETAILS_RECONCILIATION_REQUIRED');
                        if(in_array($v->status,['draft','pending'],true)){
                            if($active||$claims->isNotEmpty()||($central&&$central->status!=='pending'))throw new \DomainException('CV_PENDING_RECONCILIATION_REQUIRED');
                            $status=$central||$v->status==='pending'?'Pending':'Draft';
                        }elseif($v->status==='approved'){
                            if($claims->count()!==1||($central&&$central->status!=='approved'))throw new \DomainException('CV_APPROVAL_RECONCILIATION_REQUIRED');
                            $batch=DB::table('finance_posting_batches')->where('id',$claims->first())->where('project_id',$project)->where('voucher_series','CV')->whereNull('reversal_of_batch_id')->first();
                            if(!$batch||!$batch->posted_at||($batch->archived_at??null)!==null)throw new \DomainException('CV_POSTING_RECONCILIATION_REQUIRED');
                            if(DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batch->id)->exists()){
                                app(CommissionReversalEvidence::class)->assertVerified($project,$id,(int)$batch->id);$status='Reversed';
                            }else{
                                PostedVoucherLedgerGate::assertLinked($project,(int)$batch->id);
                                $status='Posted';
                            }
                        }else throw new \DomainException('CV_UNKNOWN_STATUS');
                    }
                }catch(\DomainException $e){$issues[]=$e->getMessage();}
                foreach(DB::table('commision_voucher_details')->where('commision_voucher_id',$id)->orderBy('id')->get() as $d){
                    $account=DB::table('project_head_subheads')->where('project_id',$project)->where('id',$d->account_id)->first();
                    $dealer=$account?DB::table('dealers')->where('project_id',$project)->where('project_head_subhead_id',$account->id)->first():null;
                    $link=$d->booking_dealer_agreement_id;
                    $agreement=$link?DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')->where('b.project_id',$project)->where('a.id',$link)->first(['a.*','b.final_booking_number']):null;
                    $evidence=$d->deleted_at!==null?'Archived':'General';
                    if($d->deleted_at===null){
                        if(!$account){$issues[]='Missing project account for detail #'.$d->id;$evidence='Review required';}
                        elseif($link||($dealer&&bccomp((string)$d->credit,'0',2)>0)){
                            $evidence='Unattributed';
                            if(!$agreement||!$dealer||(int)$agreement->dealer_id!==(int)$dealer->id){
                                $issues[]='Unverified dealer attribution for detail #'.$d->id;
                            }elseif(in_array($status,['Posted','Pending','Draft'],true)){
                                try{
                                    if(!isset($attributions[$link]))$attributions[$link]=app(DealerCommissionAttribution::class)->resolve($project,$agreement);
                                    $a=$attributions[$link];
                                    if(in_array((int)$d->id,$a['approved_detail_ids'],true)&&$status==='Posted'){
                                        $verified=bcadd($verified,(string)$d->credit,2);$evidence='Verified credit';
                                    }elseif(in_array((int)$d->id,$a['pending_detail_ids'],true)&&in_array($status,['Draft','Pending'],true)){
                                        $reserved=bcadd($reserved,(string)$d->credit,2);$evidence='Reserved credit';
                                    }else throw new \DomainException('CV_DETAIL_RECONCILIATION_REQUIRED');
                                }catch(\DomainException $e){$issues[]='Detail #'.$d->id.': '.$e->getMessage();$evidence='Review required';}
                            }else $evidence='Excluded from current credits';
                        }
                    }
                    $details[]=['id'=>$d->id,'account'=>$account?->id,'dealer'=>$dealer?->name,'booking'=>$agreement?->final_booking_number,'agreement'=>$agreement?->id,'debit'=>$d->debit,'credit'=>$d->credit,'description'=>$d->description,'evidence'=>$evidence];
                }
                $rows[]=['id'=>$id,'number'=>app(ProjectVoucherDisplayIdentity::class)->lookup($project,'commission_voucher',$id)??CommissionVoucherNumber::display($v->voucher_number),
                    'date'=>$v->date,'reference'=>$v->reference,'description'=>$v->description,'status'=>$status,'amount'=>$v->total_debit,
                    'verified'=>$verified,'reserved'=>$reserved,'issues'=>array_values(array_unique($issues)),'details'=>$details];
            }
            return $rows;
        },3);
    }
}
