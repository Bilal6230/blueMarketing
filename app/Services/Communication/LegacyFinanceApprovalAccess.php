<?php

namespace App\Services\Communication;

use App\Models\User;
use App\Http\Controllers\Finance\VoucherController;
use App\Support\Finance\FinanceActionPermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LegacyFinanceApprovalAccess
{
    /** Resolve ownership from persisted source and account mapping, never the pending payload. */
    public static function source(object $pending,int $project,bool $lock=false): ?string
    {
        if ($project<=0) return null;
        $id=(int)$pending->record_id;
        $table=$pending->table_name;
        if (!in_array($table,['ledgers','draft_ledgers','customer_ledger'],true)) return null;
        $query=DB::table($table)->where('id',$id);
        if ($table!=='ledgers') $query->where('project_id',$project);
        $row=$query->when($lock,fn($q)=>$q->lockForUpdate())->first();
        if (!$row) return null;
        if ($table==='draft_ledgers') return 'draft';
        if ($table==='ledgers') {
            $mapping=DB::table('project_head_subheads')->where('id',$row->project_head_subheads_id)
                ->where('project_id',$project)->when($lock,fn($q)=>$q->lockForUpdate())->first();
            if (!$mapping) return null;
            if (!$row->customer_ledger_id) return FinanceActionPermission::moduleForSeries((string)$row->type);
            $row=DB::table('customer_ledger')->where('id',$row->customer_ledger_id)->where('project_id',$project)
                ->when($lock,fn($q)=>$q->lockForUpdate())->first();
            if (!$row) return null;
        }
        $series=Schema::hasTable('project_voucher_display_numbers')
            ? DB::table('project_voucher_display_numbers')->where('project_id',$project)->where('source_kind','customer_ledger')
                ->where('source_id',$row->id)->value('series') : null;
        return FinanceActionPermission::moduleForSeries((string)($series ?: $row->transaction_type));
    }

    public static function reviewer(User $user,int $project,string $module): bool
    {
        return LeadApprovalNotifications::projectAccess($user,$project)
            && VoucherController::canAccessFinanceApprovalsForUser($user)
            && ($user->can(FinanceActionPermission::name($module,'approve'))
                || $user->can(FinanceActionPermission::name($module,'reject')));
    }

    public static function resultReader(User $user,int $project,string $module,int $owner): bool
    {
        return LeadApprovalNotifications::projectAccess($user,$project) && (int)$user->id===$owner
            && $user->can(FinanceActionPermission::name($module,'view'));
    }
}
