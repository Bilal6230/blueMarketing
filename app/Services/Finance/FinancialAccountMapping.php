<?php
namespace App\Services\Finance;

use App\Models\ProjectHeadSubhead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class FinancialAccountMapping
{
    public const LABELS = [
        'booking.advance' => 'Booking Advance Account',
        'booking.advance_cash' => 'Cash Account for Booking Advances',
    ];

    public function options(int $project)
    {
        return ProjectHeadSubhead::availableForPosting()->where('project_id',$project)
            ->whereNull('customer_id')->whereNull('plot_id');
    }

    public function values(int $project): array
    {
        if (!Schema::hasColumn('projects','financial_account_mappings')) return [];
        $raw=DB::table('projects')->where('id',$project)->value('financial_account_mappings');
        return $raw === null ? [] : json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    }

    public function resolve(int $project,string $key): int
    {
        $label=self::LABELS[$key] ?? throw new \LogicException('Unknown financial account role.');
        $id=$this->values($project)[$key] ?? null;
        $account=$id ? $this->options($project)->whereKey($id)->lockForUpdate()->first() : null;
        abort_unless($account,409,"{$label} is not configured or is inactive. Go to System Settings > Financial Account Mapping > {$label}, link an active project account, then retry the transaction.");
        return (int)$account->id;
    }
}
