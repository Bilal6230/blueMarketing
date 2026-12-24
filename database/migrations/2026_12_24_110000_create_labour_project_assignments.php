<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('labour_project_assignments')) {
            Schema::create('labour_project_assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('project_id')->constrained('projects');
                $table->foreignId('labour_id')->constrained('labours');
                $table->foreignId('site_id')->nullable()->constrained('sites');
                $table->timestamps();
                $table->unique(['project_id', 'labour_id'], 'labour_project_assignment_unique');
                $table->index(['project_id', 'site_id']);
            });
        }

        // Recover only proven project memberships; a global master with no
        // project history must be explicitly assigned by the operator.
        DB::transaction(function (): void {
            foreach (['labour_attendances', 'labour_ledgers'] as $source) {
                if (!Schema::hasTable($source)) continue;
                $query = DB::table($source.' as history')
                    ->join('labours', 'labours.id', '=', 'history.labour_id')
                    ->join('projects', 'projects.id', '=', 'history.project_id')
                    ->select('history.project_id', 'history.labour_id')
                    ->distinct()->orderBy('history.project_id')->orderBy('history.labour_id');
                foreach ($query->cursor() as $row) {
                    DB::table('labour_project_assignments')->insertOrIgnore([
                        'project_id'=>$row->project_id, 'labour_id'=>$row->labour_id,
                        'created_at'=>now(), 'updated_at'=>now(),
                    ]);
                }
            }
            // A single observed project site is a safe initial site; don't
            // guess a current site when historical records span multiple sites.
            foreach (DB::table('labour_project_assignments')->whereNull('site_id')->orderBy('id')->cursor() as $assignment) {
                $sites = DB::table('labour_attendances as history')
                    ->join('sites', 'sites.id', '=', 'history.site_id')
                    ->where('history.project_id', $assignment->project_id)
                    ->where('sites.project_id', $assignment->project_id)
                    ->where('history.labour_id', $assignment->labour_id)
                    ->distinct()->limit(2)->pluck('history.site_id');
                if ($sites->count() === 1) {
                    DB::table('labour_project_assignments')->where('id', $assignment->id)
                        ->update(['site_id'=>$sites->first(), 'updated_at'=>now()]);
                }
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Labour assignments contain project membership history and must not be discarded automatically.');
    }
};
