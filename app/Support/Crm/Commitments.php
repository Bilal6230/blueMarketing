<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Models\PendingUpdate;
use App\Models\Work;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Commitments
{
    public const TYPE='crm_payment_commitment';
    public const NOTICE='App\\Notifications\\CrmCommitmentReminder';

    private function rows(Lead $lead)
    {
        return PendingUpdate::where('table_name',self::TYPE)->where('record_id',$lead->id)
            ->where('new_values->project_id',(int)$lead->project_id);
    }

    public function listing(User $actor,Lead $lead): ?array
    {
        if (!Schema::hasTable('pending_updates') || !LeadRecordAccess::allows($actor,$lead,'view')) return null;
        return $this->rows($lead)->latest('id')->limit(100)->get()->map(function($row){
            $v=$row->new_values;
            return ['id'=>$row->id,'status'=>$row->status==='pending'?(now()->timestamp>$v['due_at']?'Missed':'Open'):($v['state']??'Closed')]+$v;
        })->all();
    }

    private function authorize(User $actor,Lead $lead): void
    {
        abort_unless($actor->can('read lead') && $actor->can('create calllog') && (int)$lead->is_active===1,403);
        LeadRecordAccess::require($actor,$lead,'follow_up');
    }

    public function create(User $actor,int $project,int $id,array $input): void
    {
        $data=validator($input,[
            'request_key'=>'required|uuid','amount'=>'required|numeric|decimal:0,2|gt:0|max:999999999999.99',
            'due_at'=>'required|date|after:now','offset'=>'required|integer|in:0,60,1440,4320',
            'method'=>'required|in:call,meeting,email,whatsapp,other','response'=>'required|string|max:1000',
            'next_action'=>'required|string|max:500',
        ])->validate();
        DB::transaction(function()use($actor,$project,$id,$data){
            $lead=Lead::where('project_id',$project)->lockForUpdate()->findOrFail($id);
            $this->authorize($actor,$lead);
            $owner=PrimaryLeadOwner::describe($lead)['id'];
            abort_unless($owner,422,'Establish a primary owner first.');
            $due=\Carbon\Carbon::parse($data['due_at'])->timestamp;
            $v=['project_id'=>$project,'owner_id'=>$owner,'request_key'=>$data['request_key'],
                'amount'=>bcadd((string)$data['amount'],'0',2),'due_at'=>$due,'offset'=>(int)$data['offset'],
                'method'=>$data['method'],'response'=>$data['response'],'next_action'=>$data['next_action']];
            $existing=$this->rows($lead)->where('new_values->request_key',$data['request_key'])->first();
            if($existing){
                abort_unless((int)$existing->submitted_by===(int)$actor->id && array_intersect_key($existing->new_values,$v)==$v,409,'Commitment request changed.');
                return;
            }
            $row=PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$id,'submitted_by'=>$actor->id,'status'=>'pending','old_values'=>[],'new_values'=>$v]);
            Work::create(['lead_id'=>$id,'user_id'=>$actor->id,'type'=>1,'comment'=>'Payment commitment #'.$row->id.' recorded (not a payment).']);
        },3);
    }

    public function close(User $actor,int $project,int $id,int $commitment,array $input): void
    {
        $data=validator($input,['outcome'=>'required|in:contacted,cancelled','reason'=>'required|string|max:500'])->validate();
        DB::transaction(function()use($actor,$project,$id,$commitment,$data){
            $lead=Lead::where('project_id',$project)->lockForUpdate()->findOrFail($id);
            $this->authorize($actor,$lead);
            $row=$this->rows($lead)->whereKey($commitment)->lockForUpdate()->firstOrFail();
            abort_unless($row->status==='pending',409,'Commitment already closed.');
            $v=$row->new_values;$v['state']=$data['outcome'];$v['closed_at']=now()->timestamp;$v['reason']=$data['reason'];
            $row->update(['status'=>'approved','new_values'=>$v,'approved_by'=>$actor->id]);
            Work::create(['lead_id'=>$id,'user_id'=>$actor->id,'type'=>1,'comment'=>'Payment commitment #'.$row->id.' closed: '.$data['outcome'].'. '.$data['reason']]);
        },3);
    }

    public static function event(array $v,int $now): ?string
    {
        if($now>$v['due_at'])return empty($v['missed_at'])?'missed':null;
        if($now>=$v['due_at']-$v['offset']*60 && empty($v['reminder_at']))return 'reminder';
        return null;
    }

    public static function mayRead(User $actor,PendingUpdate $row,Lead $lead,string $event): bool
    {
        $v=$row->new_values;
        return $row->table_name===self::TYPE && (int)$row->record_id===(int)$lead->id
            && (int)$v['project_id']===(int)$lead->project_id && (int)$lead->is_active===1
            && (int)$actor->id===(int)$v['owner_id'] && (int)$lead->primary_owner_id===(int)$actor->id
            && in_array($event,['reminder','missed'],true) && !empty($v[$event.'_at'])
            && LeadRecordAccess::allows($actor,$lead,'view');
    }

    public function scan(): int
    {
        if(!Schema::hasTable('pending_updates')||!Schema::hasTable('notifications'))return 0;
        $count=0;
        foreach(PendingUpdate::where('table_name',self::TYPE)->where('status','pending')->lazyById(100) as $candidate){
            $count+=DB::transaction(function()use($candidate){
                $lead=Lead::where('project_id',(int)$candidate->new_values['project_id'])->lockForUpdate()->find($candidate->record_id);
                if(!$lead || !(int)$lead->is_active)return 0;
                $row=$this->rows($lead)->whereKey($candidate->id)->where('status','pending')->lockForUpdate()->first();
                if(!$row)return 0;
                $v=$row->new_values;$event=self::event($v,now()->timestamp);
                if(!$event)return 0;
                $user=User::where('status_id',1)->find($v['owner_id']);
                if(!$user || (int)$lead->primary_owner_id!==(int)$user->id || !LeadRecordAccess::allows($user,$lead,'view'))return 0;
                $v[$event.'_at']=now()->timestamp;
                $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-commitment:'.$row->id.':'.$event.':'.$user->id);
                $title=$event==='missed'?'Payment commitment overdue':'Payment commitment reminder';
                DB::table('notifications')->insertOrIgnore(['id'=>$uuid,'type'=>self::NOTICE,'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                    'data'=>json_encode(['project_id'=>(int)$lead->project_id,'lead_id'=>(int)$lead->id,'pending_id'=>(int)$row->id,'event'=>$event,'title'=>$title,'message'=>$title.' — review CRM commitment.'],JSON_THROW_ON_ERROR),
                    'created_at'=>now(),'updated_at'=>now()]);
                $row->update(['new_values'=>$v]);
                app(NotificationRealtime::class)->changed($user);
                return 1;
            },3);
        }
        return $count;
    }
}
