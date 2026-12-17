<?php
namespace App\Services\Booking;

use App\Models\BookingProposal;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ProposalLifecycle
{
    public static function status(BookingProposal $proposal): string
    {
        if(in_array($proposal->status,['draft','issued','accepted'],true)
            && $proposal->valid_until->toDateString()<now()->toDateString()) return 'expired';
        return $proposal->status;
    }

    public static function actions(BookingProposal $proposal,$actor): array
    {
        if(!$actor || !$actor->can('read booking proposal') || $proposal->converted_booking_id)return [];
        $lead=\App\Models\Lead::where('project_id',$proposal->project_id)->find($proposal->customer_id);
        if(!$lead)return [];
        if(($actor->can('read lead')||\App\Support\Crm\LeadRecordAccess::level($actor,$lead)!==null)&&!\App\Support\Crm\LeadRecordAccess::allows($actor,$lead,'proposal'))return [];
        $status=self::status($proposal);
        $actions=[];
        if($actor->can('update booking proposal')){
            if($status==='draft')$actions['issue']='Issue';
            if(in_array($status,['draft','issued','accepted','expired'],true))$actions['cancel']='Cancel';
            if(in_array($status,['issued','rejected','expired'],true) && $actor->can('create booking proposal'))$actions['revise']='Create revision';
        }
        if($status==='issued' && $actor->can('accept booking proposal')){
            if(ProposalConversion::allowed($actor))$actions['accept']='Accept and create draft';
            $actions['reject']='Record rejection';
        }
        return $actions;
    }

    public function transition(int $project,int $id,array $input,$actor): BookingProposal
    {
        abort_unless($actor && $actor->can('read booking proposal') && $project>0
            && ($actor->hasRole('superadmin') || (int)$actor->project_id===$project),403);
        $data=Validator::make($input,[
            'action'=>'required|in:issue,accept,reject,cancel,revise',
            'expected_version'=>'required|string|size:64',
            'reason'=>'required|string|max:1000',
            'valid_until'=>'required_if:action,revise|nullable|date_format:Y-m-d|after_or_equal:today',
        ])->validate();
        $action=$data['action'];
        abort_unless($actor->can(in_array($action,['accept','reject'],true)?'accept booking proposal':'update booking proposal'),403);
        if($action==='revise')abort_unless($actor->can('create booking proposal'),403);
        return DB::transaction(function()use($project,$id,$data,$actor,$action){
            Project::whereKey($project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $proposal=BookingProposal::where('project_id',$project)->lockForUpdate()->findOrFail($id);
            \App\Support\Crm\LeadRecordAccess::requireProposal($actor,\App\Models\Lead::where('project_id',$project)->lockForUpdate()->findOrFail($proposal->customer_id));
            abort_unless(hash_equals(ProposalWriter::version($proposal),$data['expected_version']),409,'Proposal changed. Reopen details.');
            abort_unless(isset(self::actions($proposal,$actor)[$action]),409,'Action unavailable for current proposal status.');
            $root=$proposal->root_id??$proposal->id;
            $latest=BookingProposal::where('project_id',$project)->where(fn($q)=>$q->where('id',$root)->orWhere('root_id',$root))->orderByDesc('revision')->lockForUpdate()->firstOrFail();
            abort_unless((int)$latest->id===(int)$proposal->id,409,'Only the latest revision may change status.');
            $old=$proposal->status;
            $next=match($action){'issue'=>'issued','accept'=>'accepted','reject'=>'rejected','cancel'=>'cancelled','revise'=>'superseded'};
            $proposal->status=$next;
            $proposal->save();
            $result=$proposal;
            if($action==='revise'){
                $result=BookingProposal::create([
                    'project_id'=>$project,'customer_id'=>$proposal->customer_id,'plot_id'=>$proposal->plot_id,
                    'root_id'=>$root,'revision'=>$proposal->revision+1,'status'=>'draft',
                    'valid_until'=>$data['valid_until'],'total_price'=>$proposal->total_price,
                    'snapshot'=>$proposal->snapshot,'created_by'=>$actor->id,
                ]);
            }
            $eventId=DB::table('booking_proposal_events')->insertGetId([
                'project_id'=>$project,'proposal_id'=>$proposal->id,'actor_id'=>$actor->id,
                'action'=>$action,'old_status'=>$old,'new_status'=>$next,'reason'=>trim($data['reason']),
                'related_proposal_id'=>$action==='revise'?$result->id:null,'created_at'=>now(),
            ]);
            app(\App\Services\Communication\ErpApprovalNotifications::class)->recorded('proposal',$project,(int)$eventId);
            if($action==='accept'){
                app(ProposalConversion::class)->convert($project,$proposal->id,[
                    'expected_version'=>ProposalWriter::version($proposal),
                    'reason'=>$data['reason'],
                ],$actor);
                $result=$proposal->fresh();
            }
            return $result;
        },3);
    }
}
