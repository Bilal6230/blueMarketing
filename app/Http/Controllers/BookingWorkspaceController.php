<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;

/**
 * One plot-management directory, with server-authorized tabs. Selecting a tab
 * is navigation; only that tab's native data, forms and handlers are loaded.
 */
final class BookingWorkspaceController extends Controller
{
    public function __invoke(Request $request)
    {
        $actor = $request->user();
        $project = (int) getSelectedTown();
        abort_unless($actor && $project > 0
            && ($actor->hasRole('superadmin') || (int) $actor->project_id === $project)
            && Project::whereKey($project)->where('is_active', 1)->exists(), 403);

        $tabs = [];
        if ($actor->can('read booking proposal')) $tabs[] = 'proposal';
        if ($actor->can('read booking') && config('booking.lifecycle_enabled', false)) $tabs[] = 'draft';
        if ($actor->can('read booking')) $tabs[] = 'sale';
        abort_if(!$tabs, 403);
        $input = $request->validate(['tab' => 'nullable|in:proposal,draft,sale']);
        // Default to the existing plot-sales list for booking users; a
        // proposal-only actor opens the proposal tab instead.
        $tab = $input['tab'] ?? (in_array('sale', $tabs, true) ? 'sale' : $tabs[0]);
        abort_unless(in_array($tab, $tabs, true), 403, 'You do not have access to this booking tab.');
        if (!isset($input['tab'])) {
            return redirect()->route('booking.workspace', ['tab' => $tab] + ($tab==='proposal' ? $request->only('customer') : []));
        }
        return match ($tab) {
            'proposal' => app(BookingProposalController::class)->index($request),
            'draft' => response(app(BookingController::class)->draftDirectory($request))->header('Cache-Control','private, no-store'),
            'sale' => response(app(BookingController::class)->index())->header('Cache-Control','private, no-store'),
        };
    }
}
