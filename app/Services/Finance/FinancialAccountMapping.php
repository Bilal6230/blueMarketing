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

    public function resolve(int $project,string $key): int
    {
        $label=self::LABELS[$key] ?? throw new \LogicException('Unknown financial account role.');
        $id=Schema::hasTable('project_financial_account_mappings')
            ? DB::table('project_financial_account_mappings')->where('project_id',$project)->where('account_key',$key)->value('account_mapping_id') : null;
        $account=$id ? $this->options($project)->whereKey($id)->lockForUpdate()->first() : null;
        abort_unless($account,409,"{$label} is not configured or is inactive. Go to System Settings > Financial Account Mapping > {$label}, link an active project account, then retry the transaction.");
        return (int)$account->id;
    }
}
