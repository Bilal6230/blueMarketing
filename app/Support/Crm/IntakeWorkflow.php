<?php

namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Models\Work;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Communication\RepeatInquiryNotifications;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Existing pending_updates is the durable, domain-discriminated approval/audit store. */
final class IntakeWorkflow
{
    public const REVIEW='crm_identity_review';
    public const RECEIPT='crm_intake_receipt';
    public const LINK='crm_identity_link';

    public function lock(): void
    {
        DB::table('projects')->orderBy('id')->lockForUpdate()->pluck('id');
    }

    private function digest(array $input): string
    {
        unset($input['intake_key']);
        ksort($input);
        return hash('sha256',json_encode($input,JSON_THROW_ON_ERROR));
    }

    public function execute(array $input, User $actor, int $project, callable $create): array
    {
        return DB::transaction(function () use ($input,$actor,$project,$create) {
            $this->lock();
            abort_unless(LeadApprovalNotifications::projectAccess($actor,$project) && $actor->can('create lead'),403);
            $key=$input['intake_key']??null;
            $digest=$this->digest($input);
            if ($key) {
                $receipt=PendingUpdate::query()->where('table_name',self::RECEIPT)
                    ->where('record_id',$project)->where('submitted_by',$actor->id)
                    ->where('new_values->key',hash('sha256',$key))->first();
                if ($receipt) {
                    $stored=$receipt->new_values;
                    abort_unless(hash_equals($stored['digest'],$digest),409,'This request key was already used for different lead details.');
                    $result=$stored['result'];
                    if (isset($result['id'])) {
                        $lead=Lead::query()->whereKey($result['id'])->where('project_id',$project)->first();
                        abort_unless($lead && RepeatInquiryNotifications::mayRead($actor,$lead),409,'The saved inquiry is no longer accessible.');
                    }
                    return $result;
                }
            }
            try {
                $lead=app(LeadIntake::class)->repeat($input,$actor,$project);
                $outcome=$lead?'repeat':'created';
                $lead=$lead?:$create();
                $result=['outcome'=>$outcome,'id'=>(int)$lead->id];
            } catch (IdentityReviewRequired $e) {
                // Same submitted evidence from the same actor reuses an open review.
                $review=PendingUpdate::query()->where('table_name',self::REVIEW)
                    ->where('record_id',$project)->where('submitted_by',$actor->id)
                    ->where('status','pending')->where('new_values->digest',$digest)->first();
                if (!$review) {
                    $review=PendingUpdate::create([
                        'table_name'=>self::REVIEW,'record_id'=>$project,'submitted_by'=>$actor->id,
                        'status'=>'pending','old_values'=>[],
                        'new_values'=>['digest'=>$digest,'payload'=>Crypt::encryptString(json_encode($input,JSON_THROW_ON_ERROR)),
                            'candidates'=>$e->candidateIds],
                    ]);
                }
                $result=['outcome'=>'review','review_id'=>(int)$review->id,'errors'=>$e->errors()];
            }
            if ($key) PendingUpdate::create([
                'table_name'=>self::RECEIPT,'record_id'=>$project,'submitted_by'=>$actor->id,
                'status'=>'approved','old_values'=>[],'new_values'=>[
                    'key'=>hash('sha256',$key),'digest'=>$digest,'result'=>$result,
                ],
            ]);
            return $result;
        },3);
    }

    public function mayReview(User $actor,int $project): bool
    {
        // Linking is a stronger authority than observing an assignment request.
        return LeadApprovalNotifications::mayApprove($actor,$project)
            && $actor->can('read lead') && $actor->can('update lead');
    }

    public function payload(PendingUpdate $review): array
    {
        return json_decode(Crypt::decryptString($review->new_values['payload']),true,512,JSON_THROW_ON_ERROR);
    }

    public function candidates(PendingUpdate $review, User $actor,int $project): array
    {
        abort_unless($this->mayReview($actor,$project),403);
        $input=$this->payload($review);
        return Lead::query()->where('project_id',$project)->where('is_active',1)
            ->whereIn('id',$review->new_values['candidates']??[])->get()
            ->filter(fn ($lead)=>RepeatInquiryNotifications::mayRead($actor,$lead)
                && app(LeadIntake::class)->matches($input,$lead))
            ->map(fn ($lead)=>['id'=>(int)$lead->id,'name'=>$lead->first_name.' '.$lead->last_name,
                'phone'=>$lead->phone_number,'email'=>$lead->email,'cnic'=>$lead->nic_number,
                'canonical_id'=>$this->root((int)$lead->id,$project)])
            ->values()->all();
    }

    public function root(int $id,int $project): int
    {
        $link=PendingUpdate::query()->where('table_name',self::LINK)->where('record_id',$id)
            ->where('status','approved')->where('new_values->project_id',$project)->first();
        return $link?(int)$link->new_values['target_id']:$id;
    }

    public function decide(User $actor,int $project,int $id,string $decision,?int $target,array $aliases): void
    {
        DB::transaction(function () use ($actor,$project,$id,$decision,$target,$aliases) {
            $this->lock();
            abort_unless($this->mayReview($actor,$project),403);
            $review=PendingUpdate::query()->whereKey($id)->where('table_name',self::REVIEW)
                ->where('record_id',$project)->lockForUpdate()->firstOrFail();
            abort_unless((int)$review->submitted_by!==(int)$actor->id,403,'Another authorized reviewer must decide this request.');
            $status=$decision==='reject'?'rejected':'approved';
            if ($review->status===$status) {
                abort_unless(($review->new_values['decision']??null)===$decision
                    && ($review->new_values['target_id']??null)===$target
                    && ($review->new_values['aliases']??[])===$aliases,409,'Review already decided differently.');
                return;
            }
            abort_unless($review->status==='pending',409,'Review already decided.');
            if ($decision!=='reject') {
                $candidates=collect($this->candidates($review,$actor,$project))->keyBy('id');
                if (!$target || !$candidates->has($target) || $this->root($target,$project)!==$target) {
                    throw ValidationException::withMessages(['target_id'=>'Choose a current, accessible canonical customer from the matching records.']);
                }
                $lead=Lead::query()->whereKey($target)->where('project_id',$project)->lockForUpdate()->firstOrFail();
                foreach ($aliases as $alias) {
                    // Only flat same-project links; never move financial references or grant access.
                    if ($alias===$target || !$candidates->has($alias) || $this->root($alias,$project)!==$alias
                        || PendingUpdate::query()->where('table_name',self::LINK)->where('status','approved')
                            ->where('new_values->project_id',$project)->where('new_values->target_id',$alias)->exists()) {
                        throw ValidationException::withMessages(['aliases'=>'Only distinct, currently unlinked matching customers can be linked.']);
                    }
                    $other=Lead::query()->whereKey($alias)->where('project_id',$project)->lockForUpdate()->firstOrFail();
                    if (!app(LeadIntake::class)->matches($lead->getAttributes(),$other)) {
                        throw ValidationException::withMessages(['aliases'=>'The selected customers do not share identity evidence.']);
                    }
                    PendingUpdate::create(['table_name'=>self::LINK,'record_id'=>$alias,'status'=>'approved',
                        'submitted_by'=>$review->submitted_by,'approved_by'=>$actor->id,'old_values'=>[],
                        'new_values'=>['project_id'=>$project,'target_id'=>$target,'review_id'=>$id]]);
                }
                $input=$this->payload($review);
                $work=Work::create(['lead_id'=>$target,'user_id'=>$review->submitted_by,'type'=>1,
                    'comment'=>'Repeat inquiry | Source: '.$input['crm_source'].' | Business type: '.($input['crm_business_type']??'')
                        .' | Identity review #'.$id.' approved by user #'.$actor->id]);
                app(RepeatInquiryNotifications::class)->record($lead,$work);
            }
            $review->update(['status'=>$status,'approved_by'=>$actor->id,'new_values'=>array_merge($review->new_values,[
                'decision'=>$decision,'target_id'=>$target,'aliases'=>$aliases,
            ])]);
        },3);
    }
}
