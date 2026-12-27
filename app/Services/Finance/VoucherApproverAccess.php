<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Support\Finance\FinanceActionPermission;

/** Assign and decide only within the selected project and granted voucher family. */
final class VoucherApproverAccess
{
    public const TYPES = ['CR','CP','DR','CCR','CDR','BOR','BOP','JV','SV','CV','BD','BW','PPR','PP','ONL_CORR','CHQ_CORR'];

    public static function isSuperAdmin(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(['superadmin', 'super-admin']);
    }

    private static function permissionPrefix(string $type): ?string
    {
        return match ($type) {
            'ONL_CORR' => 'finance online correction',
            'CHQ_CORR' => 'finance cheque correction',
            'PPR' => 'finance plot-receipt', // exact centralized route permission
            default => ($module=FinanceActionPermission::moduleForSeries($type)) ? 'finance '.$module : null,
        };
    }

    private static function granular(User $user,string $type): bool
    {
        $prefix=self::permissionPrefix($type);
        if (!$prefix || !in_array($type,self::TYPES,true)) return false;
        $viewPrefix=match($type){
            'ONL_CORR'=>'finance online',
            'CHQ_CORR'=>'finance cheque',
            default=>$prefix,
        };
        return $user->can($viewPrefix.' view') && $user->can($prefix.' approve')
            && (in_array($type,['ONL_CORR','CHQ_CORR'],true) || $user->can($prefix.' reject'));
    }

    public static function mayApprove(?User $user, ?string $type=null): bool
    {
        if(!$user) return false;
        if(self::isSuperAdmin($user) || $user->can('voucher approver')) return true; // preserve existing grants
        if($type!==null) return self::granular($user,$type);
        foreach(self::TYPES as $series) if(self::granular($user,$series)) return true;
        return false;
    }

    public static function eligibleForAssignment(?User $user, int $projectId, ?string $type=null): bool
    {
        return $user !== null && $projectId>0
            && (int) $user->status_id === 1 && !$user->deleted_at
            && (self::isSuperAdmin($user) || (int) $user->project_id === $projectId)
            && self::mayApprove($user,$type);
    }

    public static function mayDecide(?User $user, int $projectId, int $assignedId, int $submitterId, ?string $type=null): bool
    {
        if (!self::eligibleForAssignment($user,$projectId,$type)) return false;
        // Explicit superadmin override, including own requests, with full audit.
        if (self::isSuperAdmin($user)) return true;
        return (int) $user->id === $assignedId && (int) $user->id !== $submitterId;
    }
}
