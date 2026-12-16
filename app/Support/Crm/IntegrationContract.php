<?php
namespace App\Support\Crm;

use App\Models\{Lead,User,Work,PendingUpdate};
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\{DB,Schema};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** External reference exchange only. Never posts sales, receipts or customer changes. */
final class IntegrationContract
{
    public const MAP='crm_integration_map';
    public const EVENT='crm_integration_event';
    public const ADAPTERS=['pos','ecommerce','distribution'];
    public const KINDS=['lead','ticket','activity','sale','recovery'];

    public static function authorize(User $actor,int $project): void
    {
        abort_unless($actor->can('read lead')&&LeadApprovalNotifications::projectAccess($actor,$project),403);
        abort_unless(Schema::hasTable('pending_updates'),503);
    }

    public static function digest(array $data): string
    {
        ksort($data);
        return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
    }

    private function rows(User $actor,int $project,string $adapter,string $type)
    {
        return PendingUpdate::where('table_name',$type)->where('record_id',$project)
            ->where('submitted_by',$actor->id)->where('new_values->adapter',$adapter);
    }

    private function lead(User $actor,int $project,int $id): Lead
    {
        $lead=app(CustomerProfile::class)->scope($actor,$project)->findOrFail($id);
        LeadRecordAccess::require($actor,$lead,'view');
        return $lead;
    }

    public function map(User $actor,int $project,string $adapter,array $input): array
    {
        self::authorize($actor,$project);
        abort_unless($actor->can('update lead'),403);
        $d=validator($input,['external_customer'=>'required|string|max:100|regex:/^[A-Za-z0-9_.:-]+$/D','lead_id'=>'required|integer|min:1'])->validate();
        return DB::transaction(function()use($actor,$project,$adapter,$d){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            self::authorize($actor,$project);abort_unless($actor->can('update lead'),403);
            $lead=$this->lead($actor,$project,(int)$d['lead_id']);
            LeadRecordAccess::require($actor,$lead,'update');
            $row=$this->rows($actor,$project,$adapter,self::MAP)->where('new_values->external_customer',$d['external_customer'])->first();
            if($row)abort_unless((int)$row->new_values['lead_id']===(int)$lead->id,409,'External customer is already mapped.');
            else PendingUpdate::create(['table_name'=>self::MAP,'record_id'=>$project,'submitted_by'=>$actor->id,'status'=>'approved','old_values'=>[],'new_values'=>['adapter'=>$adapter,'external_customer'=>$d['external_customer'],'lead_id'=>(int)$lead->id]]);
            return ['external_customer'=>$d['external_customer'],'lead_id'=>(int)$lead->id];
        },3);
    }

    private function mapped(User $actor,int $project,string $adapter,string $external): Lead
    {
        $row=$this->rows($actor,$project,$adapter,self::MAP)->where('status','approved')->where('new_values->external_customer',$external)->firstOrFail();
        return $this->lead($actor,$project,(int)$row->new_values['lead_id']);
    }

    public function references(User $actor,int $project,string $adapter,string $external,string $kind,int $after=0): array
    {
        self::authorize($actor,$project);
        $lead=$this->mapped($actor,$project,$adapter,$external);
        $id=(int)$lead->id;
        $rows=match($kind){
            'lead'=>[['id'=>$id,'stage'=>$lead->crm_stage]],
            'activity'=>Work::where('lead_id',$id)->whereNotNull('activity_type')->where('id','>',$after)->orderBy('id')->limit(100)->get(['id','activity_type','activity_at'])->toArray(),
            'ticket'=>$this->tickets($actor,$project,$id,$after),
            'sale','recovery'=>$this->bookings($actor,$project,$id,$kind,$after),
        };
        return ['version'=>'1','kind'=>$kind,'lead_id'=>$id,'rows'=>$rows,'next_after'=>count($rows)===100?(int)end($rows)['id']:null];
    }

    private function tickets(User $actor,int $project,int $id,int $after): array
    {
        return app(Tickets::class)->scope($actor,$project)->where('lead_id',$id)->where('id','>',$after)->orderBy('id')->limit(100)->get(['id','public_id','status'])->toArray();
    }

    private function bookings(User $actor,int $project,int $id,string $kind,int $after): array
    {
        abort_unless(RecoveryReadModel::permitted($actor),403);
        abort_unless(Schema::hasTable('bookings')&&Schema::hasTable('booking_details'),503);
        $service=app(RecoveryReadModel::class);
        $rows=[];
        foreach($service->query($project)->where('customer_id',$id)->where('id','>',$after)->orderBy('id')->limit(100)->get() as $b){
            $r=$service->booking($b);
            $rows[]=['id'=>(int)$b->id,'reference'=>$r['reference'],'state'=>$r['state']]
                +($kind==='recovery'?['outstanding'=>$r['outstanding'],'overdue'=>$r['overdue']]:['sale'=>$r['sale']]);
        }
        return $rows;
    }

    /** A webhook announces a reference for reconciliation; never imports unverified money. */
    public function event(User $actor,int $project,string $adapter,array $input): array
    {
        self::authorize($actor,$project);
        $d=validator($input,['event_id'=>'required|uuid','external_customer'=>'required|string|max:100|regex:/^[A-Za-z0-9_.:-]+$/D','kind'=>'required|in:lead,ticket,activity,sale,recovery','reference_id'=>'required|integer|min:1'])->validate();
        $d['reference_id']=(int)$d['reference_id'];$d['event_id']=strtolower($d['event_id']);
        $digest=self::digest($d);
        return DB::transaction(function()use($actor,$project,$adapter,$d,$digest){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            self::authorize($actor,$project);
            $row=$this->rows($actor,$project,$adapter,self::EVENT)->where('new_values->event_id',$d['event_id'])->first();
            if($row)abort_unless(hash_equals($row->new_values['digest'],$digest),409,'Event payload changed.');
            $v=$row?->new_values??($d+['adapter'=>$adapter,'digest'=>$digest,'attempts'=>0]);
            // Reauthorize even on successful replay; never return a stale reference.
            try{
                $result=$this->references($actor,$project,$adapter,$d['external_customer'],$d['kind'],max(0,$d['reference_id']-1));
                abort_unless(in_array($d['reference_id'],array_map('intval',array_column($result['rows'],'id')),true),404);
                if($row&&$row->status==='approved')return ['event_id'=>$d['event_id'],'state'=>'accepted','replay'=>true];
                $status='approved';$v['error']=null;
            }catch(HttpExceptionInterface $e){
                if($e->getStatusCode()===403)throw $e;
                $status='pending';$v['error']='reference_unavailable';
            }catch(\Illuminate\Database\Eloquent\ModelNotFoundException){
                $status='pending';$v['error']='reference_unavailable';
            }
            ++$v['attempts'];
            if($row)$row->update(['status'=>$status,'new_values'=>$v]);
            else PendingUpdate::create(['table_name'=>self::EVENT,'record_id'=>$project,'submitted_by'=>$actor->id,'status'=>$status,'old_values'=>[],'new_values'=>$v]);
            return ['event_id'=>$d['event_id'],'state'=>$status==='approved'?'accepted':'retry_required','replay'=>false];
        },3);
    }

    public function logs(User $actor,int $project,string $adapter,int $after): array
    {
        self::authorize($actor,$project);
        $rows=[];
        foreach($this->rows($actor,$project,$adapter,self::EVENT)->where('id','>',$after)->orderBy('id')->limit(100)->get() as $r){
            $v=$r->new_values;
            // No customer IDs or references in diagnostic logs.
            $rows[]=['id'=>(int)$r->id,'event_id'=>$v['event_id'],'state'=>$r->status==='approved'?'accepted':'retry_required','attempts'=>$v['attempts'],'error'=>$v['error']??null];
        }
        return ['rows'=>$rows,'next_after'=>count($rows)===100?(int)end($rows)['id']:null];
    }
}
