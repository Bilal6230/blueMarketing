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
        return hash_hmac('sha256',json_encode($input,JSON_THROW_ON_ERROR),(string)config('app.key'));
    }

    private function identityEvidenceDigest(array $input,array $candidateIds): string
    {
        $name=mb_strtolower(trim(preg_replace('/\s+/u',' ',($input['first_name']??'').' '.($input['last_name']??''))));
        $evidence=['name'=>$name,'email'=>mb_strtolower(trim((string)($input['email']??''))),
            'cnic'=>LegacyIdentity::cnic($input['nic_number']??null) ?? trim((string)($input['nic_number']??''))];
        foreach(['phone_number','mobile_number','whatsapp_number'] as $field){
            $raw=trim((string)($input[$field]??''));
            $evidence[$field]=LegacyIdentity::mobile($raw) ?? $raw;
        }
        $candidateIds=array_values(array_unique(array_map('intval',$candidateIds)));sort($candidateIds);
        $evidence['candidate_ids']=$candidateIds;
        return $this->digest($evidence);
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
                // Same identity evidence from the same actor reuses an open review even if unrelated form fields changed.
                $evidenceDigest=$this->identityEvidenceDigest($input,$e->candidateIds);
                $review=PendingUpdate::query()->where('table_name',self::REVIEW)
                    ->where('record_id',$project)->where('submitted_by',$actor->id)
                    ->where('status','pending')->where(fn($q)=>$q->where('new_values->digest',$digest)
                        ->orWhere('new_values->evidence_digest',$evidenceDigest))->first();
                if (!$review) {
                    $review=PendingUpdate::create([
                        'table_name'=>self::REVIEW,'record_id'=>$project,'submitted_by'=>$actor->id,
                        'status'=>'pending','old_values'=>[],
                        'new_values'=>['digest'=>$digest,'evidence_digest'=>$evidenceDigest,'payload'=>Crypt::encryptString(json_encode($input,JSON_THROW_ON_ERROR)),
                            'candidates'=>$e->candidateIds],
                    ]);
                    app(\App\Services\Communication\IdentityReviewNotifications::class)->record($review,'request');
                }
                $errors=$e->errors();
                $first=array_key_first($errors);
                if ($first!==null) $errors[$first][]='Identity review #'.$review->id.' has been submitted for a manager decision.';
                $result=['outcome'=>'review','review_id'=>(int)$review->id,'errors'=>$errors];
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

    public function validateIdentityEdit(Lead $lead,array $changes): void
    {
        $intake=app(LeadIntake::class);
        $errors=[];
        $fields=['phone_number','mobile_number','whatsapp_number','email','nic_number'];
        $changed=[];
        foreach ($fields as $field) {
            if (array_key_exists($field,$changes) && (string)$changes[$field]!==(string)$lead->{$field}
                && trim((string)$changes[$field])!=='') $changed[$field]=$changes[$field];
        }
        if (!$changed) return;
        $root=$this->root((int)$lead->id,(int)$lead->project_id);
        foreach (Lead::query()->where('id','<>',$lead->id)->select(
            'id','project_id','phone_number','mobile_number','whatsapp_number','email','nic_number'
        )->lazyById(500) as $other) {
            if (!$intake->matches($changed,$other)) continue;
            if ((int)$other->project_id===(int)$lead->project_id
                && $this->root((int)$other->id,(int)$lead->project_id)===$root) continue;
            foreach ($changed as $field=>$value) {
                if ($intake->matches([$field=>$value],$other)) $errors[$field]='This identity value matches another customer. Submit an inquiry for authorized identity review.';
            }
        }
        if ($errors) throw ValidationException::withMessages($errors);
    }

    public function mayReview(User $actor,int $project): bool
    {
        // Linking is a stronger authority than observing an assignment request.
        return $actor->hasAnyRole(['admin','superadmin','super-admin'])
            && LeadApprovalNotifications::mayApprove($actor,$project)
            && $actor->can('read lead') && $actor->can('update lead');
    }

    public function mayDecide(User $actor,PendingUpdate $review,int $project): bool
    {
        return $this->mayReview($actor,$project) && ((int)$review->submitted_by!==(int)$actor->id || $actor->hasRole('superadmin'));
    }

    public function payload(PendingUpdate $review): array
    {
        return json_decode(Crypt::decryptString($review->new_values['payload']),true,512,JSON_THROW_ON_ERROR);
    }

    public function candidates(PendingUpdate $review, User $actor,int $project): array
    {
        abort_unless($this->mayReview($actor,$project),403);
        $input=$this->payload($review);
        $members=Lead::query()->where('project_id',$project)->where('is_active',1)
            ->whereIn('id',$review->new_values['candidates']??[])->orderBy('id')->get()
            ->filter(fn ($lead)=>RepeatInquiryNotifications::mayRead($actor,$lead)
                && app(LeadIntake::class)->matches($input,$lead));
        // Include an already-linked root when the submitted contact matched
        // an alias, but only if the reviewer may also read the root.
        $roots=Lead::query()->where('project_id',$project)->where('is_active',1)
            ->whereIn('id',$members->map(fn ($lead)=>$this->root((int)$lead->id,$project))->all())
            ->get()->filter(fn ($lead)=>RepeatInquiryNotifications::mayRead($actor,$lead));
        return $members->concat($roots)->unique('id')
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
            abort_unless($this->mayDecide($actor,$review,$project),403,'Another authorized reviewer must decide this request.');
            $status=$decision==='reject'?'rejected':'approved';
            if ($review->status===$status) {
                abort_unless(($review->new_values['decision']??null)===$decision
                    && ($review->new_values['target_id']??null)===$target
                    && ($review->new_values['aliases']??[])===$aliases,409,'Review already decided differently.');
                return;
            }
            abort_unless($review->status==='pending',409,'Review already decided.');
            if ($decision!=='reject') {
                // Lock the evidence and all explicitly selected records in
                // stable order, then re-read authorization and evidence.
                $ids=array_unique(array_merge($review->new_values['candidates']??[],[$target],$aliases));
                Lead::query()->where('project_id',$project)->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
                $candidates=collect($this->candidates($review,$actor,$project))->keyBy('id');
                if (!$target || !$candidates->has($target) || $this->root($target,$project)!==$target) {
                    throw ValidationException::withMessages(['target_id'=>'Choose a current, accessible canonical customer from the matching records.']);
                }
                $lead=Lead::query()->whereKey($target)->where('project_id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
                abort_unless(RepeatInquiryNotifications::mayRead($actor,$lead),403);
                foreach ($aliases as $alias) {
                    // Only flat same-project links; never move financial references or grant access.
                    if ($alias===$target || !$candidates->has($alias) || $this->root($alias,$project)!==$alias
                        || PendingUpdate::query()->where('table_name',self::LINK)->where('status','approved')
                            ->where('new_values->project_id',$project)->where('new_values->target_id',$alias)->exists()) {
                        throw ValidationException::withMessages(['aliases'=>'Only distinct, currently unlinked matching customers can be linked.']);
                    }
                    $other=Lead::query()->whereKey($alias)->where('project_id',$project)->lockForUpdate()->firstOrFail();
                    abort_unless(RepeatInquiryNotifications::mayRead($actor,$other),403);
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
                        .LeadIntake::opportunityComment($input).' | Identity review #'.$id.' approved by user #'.$actor->id]);
                app(RepeatInquiryNotifications::class)->record($lead,$work);
            }
            $review->update(['status'=>$status,'approved_by'=>$actor->id,'new_values'=>array_merge($review->new_values,[
                'decision'=>$decision,'target_id'=>$target,'aliases'=>$aliases,
            ])]);
            app(\App\Services\Communication\IdentityReviewNotifications::class)->record($review,$status);
        },3);
    }
}
