<?php

namespace App\Services\Assistant;

use App\Models\ServiceIntegration;
use App\Models\User;
use App\Services\Configuration\ServiceIntegrations;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Robin's role entitlement and independent account-level opt-out. */
final class AssistantAccess
{
    public const PERMISSION = 'use erp assistant';
    private const PREFIX = 'robin_user_';

    public function hasRoleGrant(User $user): bool
    {
        // Deliberately query the actual role grant, not Gate::can(), which
        // gives the protected Super Admin role an implicit blanket bypass.
        return $user->exists && (int)$user->status_id === 1 && $user->deleted_at === null
            && $user->roles()->where('guard_name', 'web')->whereHas('permissions', fn ($q) =>
                $q->where('name', self::PERMISSION)->where('guard_name', 'web'))->exists();
    }

    private function key(int $id): string
    {
        return self::PREFIX.$id;
    }

    public function state(?ServiceIntegration $row): array
    {
        if (!$row) return ['enabled'=>true, 'revision'=>0];
        // A damaged account profile fails closed instead of enabling access.
        try {
            return ['enabled'=>($row->configuration['enabled'] ?? null) === true,
                'revision'=>(int)$row->revision];
        } catch (\Throwable) {
            return ['enabled'=>false, 'revision'=>(int)$row->revision];
        }
    }

    public function userState(User $user): array
    {
        return $this->state(ServiceIntegration::where('service', $this->key((int)$user->id))->first());
    }

    private function managerProject(User $actor): int
    {
        // Account-level AI grants affect shared provider usage. Restrict
        // administering them to existing Super Admin, within the selected
        // active project (including when the owner switches projects).
        abort_unless($actor->exists && (int)$actor->status_id === 1 && $actor->deleted_at === null
            && $actor->hasRole('superadmin') && $actor->can('read user') && $actor->can('update user'), 403);
        return app(ErpModuleCatalog::class)->project($actor);
    }

    public function manageableUserStates(User $actor, Collection $users): array
    {
        if (!ServiceIntegrations::ready()) return [];
        try { $project = $this->managerProject($actor); }
        catch (HttpExceptionInterface) { return []; }
        $ids = $users->filter(fn ($u)=>(int)$u->project_id === $project)->pluck('id')->map(fn ($id)=>(int)$id);
        $rows = ServiceIntegration::whereIn('service', $ids->map(fn ($id)=>$this->key($id)))
            ->get()->keyBy('service');
        $states = [];
        foreach ($ids as $id) $states[$id] = $this->state($rows->get($this->key($id)));
        return $states;
    }

    public function saveUser(User $actor, int $userId, bool $enabled, int $expectedRevision): array
    {
        $project = $this->managerProject($actor);
        abort_unless(ServiceIntegrations::ready(), 503, 'Run the existing service integrations migration.');
        return DB::transaction(function () use ($actor, $userId, $enabled, $expectedRevision, $project) {
            $lockedActor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->managerProject($lockedActor) === $project, 403);
            $target = User::whereKey($userId)->where('project_id', $project)->lockForUpdate()->firstOrFail();
            $key = $this->key((int)$target->id);
            $row = ServiceIntegration::where('service', $key)->lockForUpdate()->first();
            $old = $this->state($row);
            abort_unless($old['revision'] === $expectedRevision, 409, 'Assistant access changed. Reload the Users page before saving.');
            if ($old['enabled'] === $enabled) return $old;
            $revision = $old['revision'] + 1;
            $audit = $row?->audit ?? [];
            $audit[] = ['event'=>'user_access_changed','actor_id'=>(int)$lockedActor->id,
                'user_id'=>(int)$target->id,'project_id'=>$project,'enabled'=>$enabled,
                'revision'=>$revision,'at'=>now()->toIso8601String()];
            $payload = ['configuration'=>['enabled'=>$enabled],'revision'=>$revision,
                'updated_by'=>$lockedActor->id,'audit'=>array_slice($audit,-100)];
            if ($row) $row->update($payload);
            else ServiceIntegration::create($payload + ['service'=>$key,'created_by'=>$lockedActor->id]);
            return ['enabled'=>$enabled,'revision'=>$revision];
        }, 3);
    }
}
