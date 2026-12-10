<?php

namespace App\Services\Communication;

use App\Models\User;

/** Match the existing Notice Register superadmin project-access rule.
 * Callers still authorize the active project and every source record independently.
 */
final class WhatsAppAccess
{
    public static function allows(?User $user, int $projectId, string ...$permissions): bool
    {
        if (! $user || $projectId < 1 || (int) $user->status_id !== 1 || $user->deleted_at !== null
            || ((int) $user->project_id !== $projectId && ! $user->hasRole('superadmin'))) {
            return false;
        }
        foreach ($permissions as $permission) {
            if (! $user->can($permission)) return false;
        }
        return true;
    }

    /** Must be called inside the existing project-scoped transaction. */
    public static function lockedActor(int $actorId, int $projectId, string ...$permissions): ?User
    {
        $actor = User::query()->whereKey($actorId)->where('status_id', 1)
            ->whereNull('deleted_at')->lockForUpdate()->first();
        return self::allows($actor, $projectId, ...$permissions) ? $actor : null;
    }
}
