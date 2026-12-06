<?php
namespace App\Services\Booking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ProjectPropertyChargeRates
{
    public static function resolve(int $project,string $date): ?array
    {
        if(!Schema::hasTable('project_charge_revisions'))return null;
        $revision=DB::table('project_charge_revisions')->where('project_id',$project)
            ->whereDate('effective_from','<=',$date)->orderByDesc('effective_from')->first();
        return $revision?['corner'=>(string)$revision->corner_charge_percent,'facing'=>(string)$revision->facing_charge_percent]:null;
    }
}
