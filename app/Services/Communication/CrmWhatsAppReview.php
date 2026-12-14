<?php
namespace App\Services\Communication;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\IntakeWorkflow;
use App\Support\Crm\LeadIntake;
use App\Support\Crm\LeadCatalog;
use App\Support\Crm\PrimaryLeadOwner;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class CrmWhatsAppReview
{
    public function resolve(User $actor,int $project,int $receipt,array $input): int
    {
        abort_unless($actor->hasRole('superadmin')&&$actor->can('read lead')
            &&$actor->can('update lead')&&LeadApprovalNotifications::projectAccess($actor,$project),403);
        return DB::transaction(function()use($actor,$project,$receipt,$input){
            $workflow=app(IntakeWorkflow::class);$workflow->lock();
            $row=PendingUpdate::where('table_name',CrmWhatsAppInbox::TYPE)->where('record_id',$project)->lockForUpdate()->findOrFail($receipt);
            $v=$row->new_values;
            if($row->status==='approved'){
                abort_unless($input['decision']==='link' && (int)($input['lead_id']??0)===(int)$v['lead_id'],409);
                return (int)$v['lead_id'];
            }
            abort_unless($row->status==='pending'&&empty($v['lead_id']),409);
            $payload=json_decode(Crypt::decryptString($v['payload']),true,32,JSON_THROW_ON_ERROR);
            $phone=$payload['from'];
            $matches=[];
            foreach(DB::table('leads')->select('id','project_id','phone_number','mobile_number','whatsapp_number','is_active','deleted_at')->lazyById(500) as $candidate){
                foreach(['phone_number','mobile_number','whatsapp_number'] as $field){
                    if(app(WhatsAppService::class)->matchesPhone((int)$candidate->project_id,(string)$candidate->$field,$phone)){
                        $matches[]=$candidate;break;
                    }
                }
            }
            if($input['decision']==='link'){
                $lead=Lead::where('project_id',$project)->where('is_active',1)->whereNull('deleted_at')->lockForUpdate()->findOrFail($input['lead_id']);
                abort_unless(CrmWhatsAppInbox::mayRead($actor,$lead),403);
                // A manager cannot use this endpoint to attach a message to unrelated contact data.
                abort_unless(collect($matches)->contains(fn($m)=>(int)$m->id===(int)$lead->id),422,'Selected lead does not match the sender.');
            }else{
                abort_unless($actor->can('create lead')&&!$matches,409,'Existing identity requires review; cannot create duplicate.');
                $data=validator($input,[
                    'first_name'=>'required|string|max:25','last_name'=>'required|string|max:25',
                    'gender'=>'required|integer|in:1,2','type'=>'required|integer|min:1',
                    'area_id'=>'required|integer|exists:areas,id','office_address'=>'required|string|max:1000',
                    'owner_id'=>'required|integer|min:1',
                ])->validate();
                $owner=(int)$data['owner_id'];unset($data['owner_id']);
                PrimaryLeadOwner::choose($actor,$project,[$owner],$owner);
                $data+=['phone_number'=>substr($phone,1),'whatsapp_number'=>$phone,'crm_source'=>'integration_whatsapp',
                    'follow_id'=>$owner,'is_active'=>1];
                $result=$workflow->execute($data,$actor,$project,function()use($data,$project,$actor,$owner){
                    $lead=Lead::create($data+['project_id'=>$project,'create_by'=>$actor->id]);
                    $lead->users()->sync([$owner]);
                    PrimaryLeadOwner::establish($lead,$actor,$owner,false);
                    app(LeadApprovalNotifications::class)->created($lead,$actor,true);
                    return $lead;
                });
                abort_unless($result['outcome']==='created',409,'Identity review required.');
                $lead=Lead::where('project_id',$project)->findOrFail($result['id']);
            }
            $v['lead_id']=(int)$lead->id;$v['resolved_by']=(int)$actor->id;$v['resolved_at']=now()->timestamp;
            $row->update(['status'=>'approved','approved_by'=>$actor->id,'new_values'=>$v]);
            app(CrmWhatsAppInbox::class)->notify($row,$lead,$project);
            return (int)$lead->id;
        },3);
    }
}
