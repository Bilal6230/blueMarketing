<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Correspondence\NoticeFineTypes;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class NoticeFineMappingController extends Controller
{
    private function project(Request $request, bool $write = false): int
    {
        $actor = $request->user();
        abort_unless($actor?->exists && (int)$actor->status_id===1 && $actor->deleted_at===null && $actor->hasAnyRole(['admin', 'superadmin']) && $actor->can('read setting')
            && (!$write || $actor->can('update setting')), 403);
        $project = (int) getSelectedTown();
        abort_unless($project > 0 && ($actor->hasRole('superadmin') || (int) $actor->project_id === $project)
            && DB::table('projects')->where('id', $project)->where('is_active', 1)->whereNull('deleted_at')->exists(), 403);
        abort_unless(Schema::hasTable('settings') && Schema::hasColumn('charge_types', 'project_ids'), 409,
            'Apply the existing project charge type migration first.');
        return $project;
    }

    private function state(int $project): array
    {
        $options = NoticeFineTypes::options($project)->orderBy('name')->get(['id', 'name']);
        $invalid = false;
        try {
            $ids = NoticeFineTypes::configured($project);
            $invalid = $ids !== null && array_diff($ids, $options->pluck('id')->map(fn ($id) => (int) $id)->all()) !== [];
        } catch (DomainException) {
            $ids = null; $invalid = true;
        }
        // Includes available options so a stale operator selection cannot be saved
        // after a concurrent project-scoping change.
        $version = hash('sha256', json_encode([$project, $ids, $invalid, $options->toArray()], JSON_THROW_ON_ERROR));
        return ['project_id'=>$project, 'configured'=>$ids !== null, 'invalid'=>$invalid,
            'fine_type_ids'=>$ids ?? [], 'options'=>$options, 'version'=>$version];
    }

    public function show(Request $request)
    {
        return response()->json($this->state($this->project($request)));
    }

    public function save(Request $request)
    {
        $project = $this->project($request, true);
        $data = $request->validate([
            'mode'=>['required','in:selected,none'],
            'fine_type_ids'=>['required_if:mode,selected','array','max:250'],
            'fine_type_ids.*'=>['integer','min:1','distinct'],
            'project_id'=>['required','integer','in:'.$project],
            'version'=>['required','string','size:64'],
        ]);
        $ids = array_map('intval', $data['fine_type_ids'] ?? []);
        if ($data['mode'] === 'none' && $ids !== []) throw ValidationException::withMessages(['fine_type_ids'=>'Clear the selected types to confirm this project has no penalty charge types.']);
        sort($ids, SORT_NUMERIC);

        return DB::transaction(function () use ($project, $data, $ids) {
            DB::table('projects')->where('id', $project)->lockForUpdate()->first();
            $state = $this->state($project);
            abort_unless(hash_equals($state['version'], $data['version']), 409, 'Fine type mapping or available charge types changed. Reopen and review.');
            $known = NoticeFineTypes::options($project)->whereIn('id', $ids)->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
            if (array_diff($ids, $known)) throw ValidationException::withMessages(['fine_type_ids'=>'Select charge types belonging to this project.']);
            $rows = Setting::withTrashed()->where('key', NoticeFineTypes::key($project))->lockForUpdate()->get();
            abort_if($rows->count()>1 || ($rows->isNotEmpty() && ($rows->first()->type !== NoticeFineTypes::TYPE || $rows->first()->trashed())),409,
                'The existing fine type setting is ambiguous or archived. Ask Administration to review it.');
            $record = $rows->first() ?? new Setting(['key'=>NoticeFineTypes::key($project)]);
            $record->fill(['name'=>'Notice Fine Types', 'category'=>'information', 'type'=>NoticeFineTypes::TYPE,
                'value'=>json_encode($ids, JSON_THROW_ON_ERROR)])->save();
            return response()->json(['success'=>true, 'message'=>'Project notice fine types saved.', 'mapping'=>$this->state($project)]);
        }, 3);
    }
}
