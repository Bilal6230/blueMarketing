<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\Schema;

final class LeadRecordAccess
{
    public const LEVELS=['observer','follow_up','conversation','proposal','full'];
    private const OPERATIONS=[
        'observer'=>['view'],
        'follow_up'=>['view','follow_up'],
        'conversation'=>['view','conversation'],
        'proposal'=>['view','proposal'],
        'full'=>['view','follow_up','conversation','proposal','update','pipeline'],
    ];

    public static function permits(string $level,string $operation): bool
    {
        return in_array($operation,self::OPERATIONS[$level]??[],true);
    }

    public static function allows(User $actor,Lead $lead,string $operation): bool
    {
        if (!$actor->can('read lead') || !LeadApprovalNotifications::projectAccess($actor,(int)$lead->project_id)) return false;
        // Existing assignment rows remain authoritative; archived assignments never grant access.
        $relation=$lead->users()->where('users.id',$actor->id);
        if (Schema::hasColumn('lead_user','crm_access_level')) {
            $level=$relation->first(['users.id','lead_user.crm_access_level'])?->crm_access_level;
            // An explicit restricted assignment also constrains an administrator.
            if ($level!==null && $level!=='full') return self::permits($level,$operation);
        }
        if ($actor->hasRole('superadmin')) return true;
        if (!$relation->exists()) return false;
        if ((int)$lead->primary_owner_id===(int)$actor->id) return true;
        // Preserve existing legacy assignment behavior until explicitly classified.
        return self::permits('full',$operation);
    }

    public static function require(User $actor,Lead $lead,string $operation): void
    {
        abort_unless(self::allows($actor,$lead,$operation),403,'Lead record permission denied.');
    }
}
