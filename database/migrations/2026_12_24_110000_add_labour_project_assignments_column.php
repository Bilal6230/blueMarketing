<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('labours', 'project_assignments')) {
            Schema::table('labours', function (Blueprint $table): void {
                $table->json('project_assignments')->nullable();
            });
        }

        // Use proven project memberships only. Never manufacture an attendance
        // record, change history or guess a project for an unassigned identity.
        DB::table('labours')->select('id')->orderBy('id')->chunkById(200, function ($workers): void {
            DB::transaction(function () use ($workers): void {
                $locked = DB::table('labours')->whereIn('id', $workers->pluck('id'))
                    ->orderBy('id')->lockForUpdate()->get(['id','project_assignments']);
                foreach ($locked as $worker) {
                    $assignments = $worker->project_assignments === null ? []
                        : json_decode($worker->project_assignments, true, 512, JSON_THROW_ON_ERROR);
                    $original = $assignments;
                    $projects = collect();
                    foreach (['labour_attendances','labour_ledgers'] as $source) {
                        if (!Schema::hasTable($source)) continue;
                        $projects = $projects->merge(DB::table($source.' as history')
                            ->join('projects','projects.id','=','history.project_id')
                            ->where('history.labour_id',$worker->id)
                            ->where('history.project_id','>',0)
                            ->distinct()->pluck('history.project_id'));
                    }
                    foreach ($projects->unique() as $projectId) {
                        $projectId = (int) $projectId;
                        if (array_key_exists($projectId,$assignments)) continue;
                        $sites = Schema::hasTable('labour_attendances')
                            ? DB::table('labour_attendances as history')
                                ->join('sites','sites.id','=','history.site_id')
                                ->where('history.labour_id',$worker->id)->where('history.project_id',$projectId)
                                ->where('sites.project_id',$projectId)->distinct()->limit(2)->pluck('history.site_id')
                            : collect();
                        // Keep membership but leave site unknown where the
                        // historical attendance evidence does not identify one.
                        $assignments[$projectId] = ['site_id' => $sites->count() === 1 ? (int)$sites->first() : null];
                    }
                    if ($assignments !== $original) {
                        DB::table('labours')->where('id',$worker->id)->update([
                            'project_assignments'=>json_encode((object)$assignments, JSON_THROW_ON_ERROR),
                        ]);
                    }
                }
            });
        });
    }

    public function down(): void
    {
        // This existing-table column holds original membership assignments.
        // Preserve it rather than discarding new data on application rollback.
    }
};
