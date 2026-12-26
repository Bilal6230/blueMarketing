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
        if (!auth()->user()->hasRole('superadmin')) {
            abort_unless((int) auth()->user()->project_id === $id, 403);
        }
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
            'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml',
            default => null,
        };
        abort_unless($mime, 404);
        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /**
     * Read click-selectable, closed M/L/Z paths from the approved vector plan.
     * Other paths remain visible in the background; they can be tagged manually.
     */
    public function shapes()
    {
        $project = $this->project();
        $path = $project->master_map_path;
        if (!$path || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'svg') {
            return response()->json(['shapes' => []]);
        }
        abort_unless(Storage::disk('local')->exists($path), 404);
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            abort_unless($doc->loadXML(Storage::disk('local')->get($path), LIBXML_NONET), 422);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $viewbox = preg_split('/[\\s,]+/', trim($doc->documentElement->getAttribute('viewBox')));
        abort_unless(count($viewbox) === 4 && (float)$viewbox[2] > 0 && (float)$viewbox[3] > 0, 422);
        [$x0,$y0,$w,$h] = array_map('floatval',$viewbox);
        $shapes = [];
        foreach ($doc->getElementsByTagName('path') as $node) {
            // Decorative text paths in layered SVG plans must never become
            // click-to-tag plot boundaries.
            $parent=$node->parentNode;
            $isLabel=false;
            while ($parent instanceof \DOMElement) {
                if ($parent->getAttribute('data-map-layer') === 'labels') {
                    $isLabel=true;break;
                }
                $parent=$parent->parentNode;
            }
            if ($isLabel) continue;
            $d = trim($node->getAttribute('d'));
            // A single straight-sided closed path, not decorative text or curves.
            if (!preg_match('/^[\\s,0-9+\\-.eEMLlZz]+$/', $d)) continue;
            preg_match_all('/[MLmlZz]|[-+]?(?:\\d*\\.\\d+|\\d+\\.?\\d*)(?:[eE][-+]?\\d+)?/', $d, $tokens);
            $command = null; $points = []; $cx=0.0; $cy=0.0;
            $parts=$tokens[0];
            for ($i=0;$i<count($parts);) {
                $value=$parts[$i];
                if (preg_match('/^[MLmlZz]$/',$value)) { $command=$value; $i++; if ($value==='Z'||$value==='z') break; continue; }
                if ($command === null || $i+1>=count($parts)) { $points=[]; break; }
                $px=(float)$parts[$i++];$py=(float)$parts[$i++];
                if (ctype_lower($command)) { $px+=$cx; $py+=$cy; }
                $cx=$px;$cy=$py;
                $points[]=[round(($px-$x0)*1000/$w,3),round(($py-$y0)*1000/$h,3)];
                if ($command==='M') $command='L';
                if ($command==='m') $command='l';
            }
            $closed = preg_match('/[zZ]\\s*$/', $d) === 1;
            if (count($points)>3) {
                $first=$points[0];$last=$points[count($points)-1];
                if (abs($first[0]-$last[0])<0.02 && abs($first[1]-$last[1])<0.02) {
                    $closed=true;
                    array_pop($points);
                }
            }
            if (!$closed || count($points)<3 || count($points)>40) continue;
            $area=0;
            foreach ($points as $i=>$point) {
                $next=$points[($i+1)%count($points)];
                $area+=$point[0]*$next[1]-$next[0]*$point[1];
            }
            if (abs($area)<0.5) continue;
            if (collect($points)->flatten()->contains(fn($v)=>$v<0||$v>1000)) continue;
            $shapes[]=['id'=>'shape-'.count($shapes),'points'=>$points];
            if(count($shapes)>=5000)break;
        }
        // CAD exports can include both individual plot outlines AND a
        // larger block boundary covering many of those plots. Excluding those
        // parents prevents them from swallowing clicks intended for plots.
        $shapes = self::excludeAggregateBoundaries($shapes);
        return response()->json(['shapes'=>$shapes])->header('Cache-Control','private, no-store');
    }

    /**
     * Remove broad SVG enclosure paths when several distinct, fully contained
     * closed paths represent individual plots. Retain standalone larger shapes
     * (such as Masjid/amenities) because they have no enclosed subdivisions.
     */
    private static function excludeAggregateBoundaries(array $shapes): array
    {
        $boxes = [];
        foreach ($shapes as $i => $shape) {
            $xs = array_column($shape['points'], 0);
            $ys = array_column($shape['points'], 1);
            $boxes[$i] = [
                min($xs), min($ys), max($xs), max($ys),
                (max($xs) - min($xs)) * (max($ys) - min($ys)),
            ];
        }

        $kept = [];
        foreach ($shapes as $i => $shape) {
            $outer = $boxes[$i];
            $contained = 0;
            foreach ($shapes as $j => $candidate) {
                if ($i === $j) continue;
                $inner = $boxes[$j];
                // Aggregate boundaries must be substantially larger, not two
                // neighbouring plots touching a shared edge or duplicate art.
                if ($outer[4] < $inner[4] * 1.5 || $inner[4] < 0.01) continue;
                if ($inner[0] < $outer[0] - 0.05 || $inner[1] < $outer[1] - 0.05 ||
                    $inner[2] > $outer[2] + 0.05 || $inner[3] > $outer[3] + 0.05) continue;
                $mid = [($inner[0] + $inner[2]) / 2, ($inner[1] + $inner[3]) / 2];
                if (!self::pointInMapPolygon($mid, $shape['points'])) continue;
                if (++$contained >= 2) break;
            }
            if ($contained < 2) $kept[] = $shape;
        }
        return $kept;
    }

    private static function pointInMapPolygon(array $point, array $polygon): bool
    {
        $inside = false;
        for ($i = 0, $j = count($polygon) - 1; $i < count($polygon); $j = $i++) {
            $a = $polygon[$i];
            $b = $polygon[$j];
            if (($a[1] > $point[1]) !== ($b[1] > $point[1]) &&
                $point[0] < ($b[0] - $a[0]) * ($point[1] - $a[1]) / ($b[1] - $a[1]) + $a[0]) {
                $inside = !$inside;
            }
        }
        return $inside;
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
            'map_revision' => $project->master_map_path ? hash('sha256',(string)$project->master_map_path) : null,
            'can_edit' => (bool) auth()->user()?->can('update plot'),
            'buyer_visible' => $canBuyer,
            'plots' => $output,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function upload(Request $request)
    {
        $project = $this->project();
        $data = $request->validate([
            'master_plan' => ['required','file','max:20480','mimes:png,jpg,jpeg,webp,svg,xml'],
        ]);
        $file = $data['master_plan'];
        $raw = file_get_contents($file->getRealPath());
        $isSvg = preg_match('/<svg\\b/i', substr($raw, 0, 4096)) === 1;
        if ($isSvg) {
            // SVG is served only as an image, never embedded as executable markup.
            // Reject active content, remote refs, foreign objects and XML entities.
            // Local paint/clip references such as fill="url(#gradient1)" are
            // standard SVG and safe. External URLs, scripts and entities are not.
            $stripLocalPaintRefs = static fn (string $value): string => preg_replace(
                '~url\\s*\\(\\s*["\\\']?\\s*\\#[A-Za-z_][A-Za-z0-9_.:-]*\\s*["\\\']?\\s*\\)~i', '', $value
            );
            $safeReferenceScan = $stripLocalPaintRefs($raw);
            abort_if(preg_match('/<!DOCTYPE|<!ENTITY|<script\\b|<foreignObject\\b|<iframe\\b|<image\\b|<use\\b|<animate|<set\\b|<a\\b|<textPath\\b|javascript:|data:|url\\s*\\(|@import|@font-face|expression\\s*\\(|<\\?xml-stylesheet/i', $safeReferenceScan), 422, 'SVG contains active elements or external references. Only local SVG paint references are supported.');
            $doc = new \DOMDocument();
            $previous = libxml_use_internal_errors(true);
            try {
                abort_unless($doc->loadXML($raw, LIBXML_NONET), 422, 'Invalid SVG document.');
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            abort_unless($doc->documentElement?->localName === 'svg'
                && $doc->documentElement?->namespaceURI === 'http://www.w3.org/2000/svg', 422, 'Invalid SVG root.');
            $allowed = ['svg','g','path','rect','line','polyline','polygon','circle','ellipse','defs','style','title','desc','text','tspan','clipPath','linearGradient','radialGradient','stop'];
            $nodes = $doc->getElementsByTagName('*');
            abort_if($nodes->length > 20000, 422, 'SVG is too complex.');
            foreach ($nodes as $node) {
                abort_unless($node->namespaceURI === 'http://www.w3.org/2000/svg'
                    && in_array($node->localName, $allowed, true), 422, 'SVG contains unsupported elements.');
                foreach ($node->attributes as $attr) {
                    abort_if(str_starts_with(strtolower($attr->name),'on')
                        || preg_match('/href|url\\s*\\(|javascript:|data:|@import|@font-face|expression\\s*\\(/i',
                            $attr->name.' '.$stripLocalPaintRefs($attr->value)), 422,
                        'SVG contains external or unsafe attributes.');
                }
            }
            $vb = preg_split('/[\\s,]+/', trim($doc->documentElement->getAttribute('viewBox')));
            abort_unless(count($vb) === 4 && (float)$vb[2] > 0 && (float)$vb[3] > 0, 422, 'SVG requires a valid viewBox.');
            // CAD exports can declare enormous millimetre dimensions; keep the
            // original viewBox but normalize intrinsic display size for browsers.
            $doc->documentElement->setAttribute('width', '1000');
            $doc->documentElement->setAttribute('height', (string) round(1000 * (float)$vb[3] / (float)$vb[2], 2));
            $safeSvg = $doc->saveXML();
            $extension = 'svg';
        } else {
            $image = @getimagesize($file->getRealPath());
            abort_unless(is_array($image) && $image[0] > 0 && $image[1] > 0
                && $image[0] <= 20000 && $image[1] <= 20000, 422, 'Invalid plan image.');
            $mime = $image['mime'] ?? '';
            $extension = match ($mime) {
                'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp',
                default => null,
            };
            abort_unless($extension, 422, 'Unsupported image format.');
        }
        $path = $file->storeAs('project-master-maps/'.$project->id,
            bin2hex(random_bytes(16)).'.'.$extension, 'local');
        abort_unless(is_string($path) && $path !== '', 500, 'Failed to store the master plan.');
        if ($isSvg && !Storage::disk('local')->put($path, $safeSvg)) {
            Storage::disk('local')->delete($path);
            abort(500, 'Unable to store validated SVG master plan.');
        }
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
        // Serialize mappings within the project and reject any shape already
        // occupied by another plot (including edits of sold legacy plots).
        DB::transaction(function () use ($project, $plot, $points) {
            Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $others = Plot::query()->where('project_id', $project->id)
                ->where('id', '!=', $plot->id)->whereNotNull('map_polygon')
                ->get(['id','name','map_polygon']);
            foreach ($others as $other) {
                $existing=$other->map_polygon;
                if (is_array($existing) && count($existing)>=3 && self::intersectPolygons($points, $existing)) {
                    throw ValidationException::withMessages([
                        'points' => 'This map boundary is already assigned to plot '.$other->name.'. Clear or edit the existing tag first.',
                    ]);
                }
            }
            $locked = Plot::query()->where('project_id',$project->id)->whereKey($plot->id)
                ->lockForUpdate()->firstOrFail();
            $locked->map_polygon = $points;
            $locked->save();
        });
        return response()->json(['success' => true, 'message' => 'Plot boundary linked.']);
    }

    private static function intersectPolygons(array $a, array $b): bool
    {
        // Strict interior checks allow adjacent plots to share an edge.
        $cross = static fn($p,$q,$r): float =>
            ($q[0]-$p[0])*($r[1]-$p[1])-($q[1]-$p[1])*($r[0]-$p[0]);
        $inside = static function ($p, $poly) use ($cross): bool {
            $inside=false;$n=count($poly);
            for ($i=0,$j=$n-1;$i<$n;$j=$i++) {
                $a=$poly[$j];$b=$poly[$i];
                if (abs($cross($a,$b,$p))<0.00001
                    && $p[0]>=min($a[0],$b[0])-0.00001 && $p[0]<=max($a[0],$b[0])+0.00001
                    && $p[1]>=min($a[1],$b[1])-0.00001 && $p[1]<=max($a[1],$b[1])+0.00001) return false;
                if (($a[1]>$p[1])!==($b[1]>$p[1])
                    && $p[0]<($b[0]-$a[0])*($p[1]-$a[1])/($b[1]-$a[1])+$a[0]) $inside=!$inside;
            }
            return $inside;
        };
        foreach ([$a,$b] as $p) {
            $other=$p===$a?$b:$a;
            $cx=array_sum(array_column($p,0))/count($p);
            $cy=array_sum(array_column($p,1))/count($p);
            if($inside([$cx,$cy],$other))return true;
            foreach($p as $v)if($inside($v,$other))return true;
        }
        for($i=0;$i<count($a);$i++)for($j=0;$j<count($b);$j++){
            $a1=$a[$i];$a2=$a[($i+1)%count($a)];
            $b1=$b[$j];$b2=$b[($j+1)%count($b)];
            $c1=$cross($a1,$a2,$b1);$c2=$cross($a1,$a2,$b2);
            $c3=$cross($b1,$b2,$a1);$c4=$cross($b1,$b2,$a2);
            if($c1*$c2 < -0.000001 && $c3*$c4 < -0.000001)return true;
        }
        return false;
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
