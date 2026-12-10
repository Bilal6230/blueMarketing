<?php

namespace App\Http\Controllers;

use App\Models\Block;
use App\Support\PlotClassification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlotClassificationController extends Controller
{
    public function saveSettings(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'superadmin']), 403);
        $projectId = PlotClassification::selectedProject($request);
        abort_unless(PlotClassification::ready(), 409, 'Run the plot classification migration first.');
        $data = $request->validate([
            'plot_sector_enabled' => ['required', 'boolean'],
            'plot_block_enabled' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($projectId, $data) {
            PlotClassification::flags($projectId, true);
            DB::table('projects')->where('id', $projectId)->update($data);
        });
        return response()->json(['success' => true, 'message' => 'Plot settings saved.']);
    }

    public function index(Request $request)
    {
        $projectId = PlotClassification::selectedProject($request);
        $this->requireBlocks($projectId);
        return response()->json(['blocks' => PlotClassification::blocks($projectId)
            ->orderBy('name')->get(['id', 'name', 'is_active'])]);
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $block)
    {
        return $this->save($request, $block);
    }

    private function save(Request $request, ?int $id = null)
    {
        $projectId = PlotClassification::selectedProject($request);
        $block = DB::transaction(function () use ($request, $projectId, $id) {
            $this->requireBlocks($projectId, true);
            $block = $id === null ? new Block() : PlotClassification::blocks($projectId)->whereKey($id)->lockForUpdate()->firstOrFail();
            $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
            $unique = Rule::unique('blocks', 'name')->where('project_id', $projectId);
            if ($id !== null) {
                $unique->ignore($block->id);
            }
            $data = $request->validate([
                'name' => ['required', 'string', 'max:120', $unique],
                'is_active' => ['required', 'boolean'],
            ]);
            if (PlotClassification::blocks($projectId)->when($id !== null, fn ($q) => $q->where('id', '<>', $id))
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->exists()) {
                throw ValidationException::withMessages(['name' => 'This block name is already used in this project.']);
            }
            if ($id === null) {
                $block->fill(['project_id' => $projectId, 'create_by' => $request->user()->id]);
            }
            $block->fill($data)->save();
            return $block;
        });
        return response()->json(['success' => true, 'message' => $id === null ? 'Block created.' : 'Block updated.',
            'block' => $block->only(['id', 'name', 'is_active'])], $id === null ? 201 : 200);
    }

    public function destroy(Request $request, int $block)
    {
        $projectId = PlotClassification::selectedProject($request);
        DB::transaction(function () use ($projectId, $block) {
            $this->requireBlocks($projectId, true);
            $record = PlotClassification::blocks($projectId)->whereKey($block)->lockForUpdate()->firstOrFail();
            // Include archived plots: their historical assignment must survive.
            abort_if(DB::table('plots')->where('block_id', $record->id)->exists(), 409,
                'This block is assigned to plots. Deactivate it instead.');
            $record->delete();
        });
        return response()->json(['success' => true, 'message' => 'Unused block deleted.']);
    }

    private function requireBlocks(int $projectId, bool $lock = false): void
    {
        abort_unless(PlotClassification::flags($projectId, $lock)['block'], 403, 'Block management is disabled in project settings.');
    }
}
