<?php

namespace App\Http\Controllers;

use App\Models\Plot;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ProjectPlotMapController extends Controller
{
    private function project(): Project
    {
        $id = (int) getSelectedTown();
        abort_if($id < 1, 404, 'Select a project first.');
        return Project::query()->findOrFail($id);
    }

    public function index()
    {
        $project = $this->project();
        return view('admin.plots.master-map', [
            'title' => 'Interactive Plot Map',
            'project' => $project,
            'canEditMap' => (bool) auth()->user()?->can('update plot'),
        ]);
    }

    public function mapImage()
    {
        $project = $this->project();
        $path = $project->master_map_path;
        abort_unless(is_string($path) && str_starts_with($path, 'project-master-maps/')
            && Storage::disk('local')->exists($path), 404);
        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp',
            default => null,
        };
        abort_unless($mime, 404);
        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function data()
    {
        $project = $this->project();
        $canBuyer = (bool) (auth()->user()?->can('read booking') && auth()->user()?->can('read lead'));
        $plots = Plot::query()->where('project_id', $project->id)->where('is_active', 1)
            ->with(['holdPlots' => fn ($q) => $q->select('id', 'plot_id'),
                'bookings' => fn ($q) => $q->where(function ($query) {
                    $query->whereNull('cancel_status')->orWhere('cancel_status', 0);
                })->orderByDesc('id')])
            ->orderBy('name')->get();
        // Eager-load buyer relations only for authorized back-office users.
        $customers = collect();
        if ($canBuyer) {
            $customerIds = $plots->flatMap(fn ($plot) => $plot->bookings->pluck('customer_id'))
                ->filter()->unique()->values();
            $customers = \App\Models\Lead::query()->where('project_id', $project->id)
                ->whereIn('id', $customerIds)->get(['id','first_name','last_name'])
                ->keyBy('id');
        }
        $output = $plots->map(function ($plot) use ($canBuyer, $customers) {
            $booking = $plot->bookings->first();
            $status = (bool) $plot->sold || (bool) $booking ? 'booked'
                : ($plot->holdPlots ? 'hold' : 'available');
            $customer = $canBuyer && $booking ? ($customers[$booking->customer_id] ?? null) : null;
            return [
                'id' => $plot->id,
                'number' => (string) $plot->name,
                'size' => $plot->size,
                'unit' => $plot->unit,
                'status' => $status,
                'polygon' => $plot->map_polygon,
                'buyer' => $customer
                    ? trim($customer->first_name.' '.$customer->last_name) : null,
            ];
        });
        return response()->json([
            'project' => $project->project,
            'has_map' => (bool) $project->master_map_path,
            'can_edit' => (bool) auth()->user()?->can('update plot'),
            'buyer_visible' => $canBuyer,
            'plots' => $output,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function upload(Request $request)
    {
        $project = $this->project();
        $data = $request->validate([
            // Original DWG/DXF/PDF remains offline input; only safe raster map
            // assets are accepted until the planner-provided file is reviewed.
            'master_plan' => ['required','file','max:20480','mimes:png,jpg,jpeg,webp'],
        ]);
        $file = $data['master_plan'];
        $image = @getimagesize($file->getRealPath());
        abort_unless(is_array($image) && $image[0] > 0 && $image[1] > 0
            && $image[0] <= 20000 && $image[1] <= 20000, 422, 'Invalid plan image.');
        $mime = $image['mime'] ?? '';
        $extension = match ($mime) {
            'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp',
            default => null,
        };
        abort_unless($extension, 422, 'Unsupported image format.');
        $path = $file->storeAs('project-master-maps/'.$project->id,
            bin2hex(random_bytes(16)).'.'.$extension, 'local');
        abort_unless(is_string($path) && $path !== '', 500, 'Failed to store the master plan.');
        try {
            DB::transaction(function () use ($project, $path) {
                $locked = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
                // New master plan invalidates old coordinates; prevent silent
                // misalignment with the previous drawing.
                $tagged = Plot::where('project_id',$project->id)
                    ->whereNotNull('map_polygon')->exists();
                if ($tagged) {
                    throw ValidationException::withMessages([
                        'master_plan' => 'Clear existing plot tags before replacing this master plan.',
                    ]);
                }
                $locked->master_map_path = $path;
                $locked->save();
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        // Keep old master files as project history/backups; never delete client assets.
        return response()->json(['success' => true, 'message' => 'Master plan uploaded. Start plot tagging.']);
    }

    public function savePolygon(Request $request, Plot $plot)
    {
        $project = $this->project();
        abort_unless((int) $plot->project_id === (int) $project->id, 404);
        abort_unless($project->master_map_path, 422, 'Upload the master plan first.');
        $data = $request->validate([
            'points' => ['required','array','min:3','max:40'],
            'points.*' => ['required','array','size:2'],
            'points.*.*' => ['required','numeric','between:0,1000'],
        ]);
        $points = array_map(fn ($pair) => [
            round((float) $pair[0], 3), round((float) $pair[1], 3),
        ], $data['points']);
        // Reject collapsed and almost-zero area polygons.
        $area = 0.0;
        for ($i = 0, $n = count($points); $i < $n; $i++) {
            $j = ($i + 1) % $n;
            $area += $points[$i][0] * $points[$j][1] -
                $points[$j][0] * $points[$i][1];
        }
        abort_if(abs($area) < 0.5, 422, 'Select a valid plot boundary.');
        $plot->map_polygon = $points;
        $plot->save();
        return response()->json(['success' => true, 'message' => 'Plot boundary linked.']);
    }

    public function clearPolygon(Plot $plot)
    {
        $project = $this->project();
        abort_unless((int) $plot->project_id === (int) $project->id, 404);
        $plot->map_polygon = null;
        $plot->save();
        return response()->json(['success' => true]);
    }
}
