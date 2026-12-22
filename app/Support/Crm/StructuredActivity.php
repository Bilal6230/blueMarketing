<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Models\Work;
use App\Services\Crm\FollowUpStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

final class StructuredActivity
{
    public const TYPES=['whatsapp','message','call','meeting','email','other'];
    public const FIELDS=['activity_type','purpose','response','next_action','activity_at','activity_attachment'];

    public function record(Request $request,User $actor,callable $lockedLead): Work
    {
        abort_unless($actor->can('read lead') && $actor->can('create calllog'),403);
        abort_unless(Schema::hasColumns('works',self::FIELDS),503,'CRM activity migration is required.');
        $data=$request->validate([
            'activity_type'=>['required',Rule::in(self::TYPES)],
            'purpose'=>['required','string','max:160'],
            'response'=>['required','string','max:1000'],
            'activity_at'=>['required','date','before_or_equal:now'],
            'comment'=>['required','string','max:4000'],
            'call_status'=>['required','integer',Rule::in(FollowUpStatus::VALUES)],
            'call_duration'=>['nullable','required_if:activity_type,call','integer','min:0','max:86400'],
            'next_action'=>['nullable','string','max:500'],
            'follow_up'=>['nullable','date','after:now'],
            'booking_proposal_id'=>['nullable','integer','min:1'],
            'attachment'=>['nullable','file','mimes:pdf,jpg,jpeg,png','max:5120'],
        ], [
            'activity_at.before_or_equal' => 'Activity time cannot be later than current Pakistan time.',
            'follow_up.after' => 'Next follow-up must be after current Pakistan time.',
        ]);
        if (FollowUpStatus::isOpen((int)$data['call_status'])) {
            validator($data,['next_action'=>'required|string|max:500','follow_up'=>'required|date|after:now'],['follow_up.after'=>'Next follow-up must be after current Pakistan time.'])->validate();
        }
        $path=null;
        try {
            return DB::transaction(function()use($request,$actor,$lockedLead,$data,&$path){
                $lead=$lockedLead();
                abort_unless(\App\Support\Crm\LeadRecordAccess::allows($actor,$lead,'conversation') || \App\Support\Crm\LeadRecordAccess::allows($actor,$lead,'follow_up'),403);
                abort_unless((int)$lead->is_active===1,404);
                $proposalLink=[];
                if (!empty($data['booking_proposal_id'])) {
                    abort_unless(Schema::hasColumn('works','booking_proposal_id'),503,'CRM proposal link migration is required.');
                    abort_unless($actor->can('read booking proposal'),403);
                    LeadRecordAccess::require($actor,$lead,'proposal');
                    $proposal=\App\Models\BookingProposal::where('project_id',$lead->project_id)
                        ->where('customer_id',$lead->id)->findOrFail($data['booking_proposal_id']);
                    $proposalLink=['booking_proposal_id'=>$proposal->id];
                }
                if ($request->hasFile('attachment')) {
                    $path=$request->file('attachment')->store('crm-activity-private','local');
                    abort_unless(is_string($path)&&$path!=='',503,'Attachment could not be stored.');
                }
                $previous=$lead->follow_status;
                $work=Work::create([
                    'lead_id'=>$lead->id,'user_id'=>$actor->id,
                    'type'=>$data['activity_type']==='meeting'?2:1,
                    'activity_type'=>$data['activity_type'],'purpose'=>$data['purpose'],'response'=>$data['response'],
                    'activity_at'=>\Carbon\Carbon::parse($data['activity_at']),
                    'comment'=>$data['comment'],'call_status'=>$data['call_status'],
                    'call_duration'=>$data['activity_type']==='call'?$data['call_duration']:null,
                    'next_action'=>$data['next_action']??null,'follow_up'=>$data['follow_up']??null,
                    'activity_attachment'=>$path,
                ]+$proposalLink);
                if ((string)$previous!==(string)$data['call_status']) {
                    Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,
                        'comment'=>FollowUpStatus::transition($previous,(int)$data['call_status'])]);
                }
                $lead->update(['follow_status'=>$data['call_status'],'follow_up'=>$data['follow_up']??null]);
                app(LeadSla::class)->respond($lead,$actor,$work);
                return $work;
            });
        } catch (\Throwable $e) {
            if (is_string($path)) Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function download(Work $work)
    {
        $path=$work->activity_attachment;
        abort_unless(is_string($path)&&preg_match('~^crm-activity-private/[A-Za-z0-9]+\\.(pdf|jpg|jpeg|png)$~D',$path)&&Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->download($path,'activity-'.$work->id.'.'.pathinfo($path,PATHINFO_EXTENSION),['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}
