<?php

namespace App\Support;

use App\Models\Block;
use App\Models\Plot;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PlotClassification
{
    public static function selectedProject(Request $request): int
    {
        $id = (int) getSelectedTown();
        abort_unless($id > 0, 400, 'Select a project first.');
        $actor = $request->user();
        abort_unless($actor && ($actor->hasRole('superadmin') || (int) $actor->project_id === $id), 403);
        return $id;
    }

    public static function ready(): bool
    {
        return Schema::hasColumns('projects', ['plot_sector_enabled', 'plot_block_enabled'])
            && Schema::hasColumns('plots', ['sector_id', 'block_id'])
            && Schema::hasTable('blocks');
    }

    public static function flags(int $projectId, bool $lock = false): array
    {
        if (!self::ready()) {
            return ['sector' => false, 'block' => false];
        }
        $query = DB::table('projects')->where('id', $projectId);
        if ($lock) {
            $query->lockForUpdate();
        }
        $project = $query->first(['plot_sector_enabled', 'plot_block_enabled']);
        abort_unless($project, 404, 'Project not found.');
        return ['sector' => (bool) $project->plot_sector_enabled, 'block' => (bool) $project->plot_block_enabled];
    }

    public static function blocks(int $projectId)
    {
        return Block::query()->where('project_id', $projectId);
    }

    public static function sectors(int $projectId)
    {
        // Sector names are the existing global Projects > Sectors master.
        // Include archived legacy selections only for their existing project.
        return Zone::query()->where(function ($query) use ($projectId) {
            $query->whereNull('deleted_at')->orWhereIn('id', DB::table('plots')
                ->where('project_id', $projectId)->whereNotNull('sector_id')->select('sector_id'));
        })->orderBy('zone_name')->get(['id', 'zone_name', 'is_active', 'deleted_at']);
    }

    /**
     * Caller holds the selected project row lock in the same transaction.
     * Hidden or omitted values never clear an existing assignment.
     * Inactive master records may be retained, but not newly assigned.
     */
    public static function assignments(Request $request, int $projectId, array $flags, ?Plot $existing = null): array
    {
        $values = [];
        foreach (['sector', 'block'] as $type) {
            $field = $type.'_id';
            if (!array_key_exists($field, $request->all())) {
                continue;
            }
            $value = $request->input($field);
            if (!$flags[$type]) {
                if ($value !== null && $value !== '') {
                    throw ValidationException::withMessages([$field => 'This plot field is disabled in project settings.']);
                }
                continue;
            }
            $validated = Validator::make([$field => $value], [
                $field => ['nullable', 'integer', 'min:1'],
            ])->validate();
            $id = $validated[$field] ?? null;
            if ($id === null || $id === '') {
                $values[$field] = null;
                continue;
            }
            $query = $type === 'sector' ? Zone::query() : self::blocks($projectId);
            $record = $query->whereKey((int) $id)->lockForUpdate()->first();
            $active = $record && (bool) $record->is_active && ($type !== 'sector' || $record->deleted_at === null);
            if (!$record || (!$active && (int) ($existing?->{$field} ?? 0) !== (int) $id)) {
                throw ValidationException::withMessages([$field => 'Select a valid active '.$type.'.']);
            }
            $values[$field] = (int) $id;
        }
        return $values;
    }
}
