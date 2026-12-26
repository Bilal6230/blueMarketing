<?php

namespace App\Http\Controllers;

use App\Models\HoldPlot;
use App\Models\Plot;
use App\Support\PlotClassification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RealRashid\SweetAlert\Facades\Alert;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;


use App\Models\Role;

class PlotController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $x['title']     = 'Plots List';
        $projectId = PlotClassification::selectedProject(request());
        $filters = request()->validate([
            'availability'=>'nullable|in:available,sold,held,all',
            'type'=>'nullable|in:residential,commercial,others',
            'number'=>'nullable|string|max:100',
        ]);
        $query = Plot::where('project_id', $projectId);
        // Availability is the same active, unsold, non-held definition used
        // by the existing inventory report (not merely a Sold column search).
        match ($filters['availability'] ?? 'all') {
            'available' => $query->where('is_active',1)->where('sold',0)->whereDoesntHave('holdPlots'),
            'sold' => $query->where('is_active',1)->where('sold',1),
            'held' => $query->where('is_active',1)->where('sold',0)->whereHas('holdPlots'),
            default => null,
        };
        if (!empty($filters['type'])) $query->where('type',['residential'=>1,'commercial'=>2,'others'=>3][$filters['type']]);
        if (!empty($filters['number'])) $query->where('name',$filters['number']);
        $x['data'] = $query->get();
        $x['plotDirectoryFilters'] = $filters;
        // Acquisition rates are financial data, separate from public sale rates.
        $x['purchaseRates'] = Auth::user()->can('finance plot-purchase view')
            ? app(\App\Services\Finance\PlotPurchaseDirectoryRates::class)->forProject($projectId) : collect();
        $x['plotFlags'] = PlotClassification::flags($projectId);
        $x['plotSectors'] = $x['plotFlags']['sector'] ? PlotClassification::sectors($projectId) : collect();
        $x['plotBlocks'] = $x['plotFlags']['block']
            ? PlotClassification::blocks($projectId)->orderBy('name')->get(['id', 'name', 'is_active'])
            : collect();
        $x['role']      = Role::get();
        // dd($x['data']);
        return view('admin.plots.index', $x);
    }
    public function holdPlots()
    {
        $x['title']     = "Plots on Hold";
        $x['data']      = Plot::with('holdPlots')->whereHas('holdPlots')->where(['project_id' => getSelectedTown()])->get();
        $x['role']      = Role::get();
        // dd($x['data']);
        return view('admin.plots.hold_plots', $x);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $selectedProjectId = PlotClassification::selectedProject($request);
        $amount = str_replace(',', '', (string) $request->amount);
        $request->merge(['amount' => $amount]);

        $validator = Validator::make($request->all(), [
            'name'      => [
                                'required',
                                'string',
                                'max:255',
                                Rule::unique('plots')->where(function ($query) use ($selectedProjectId) {
                                    return $query->where('project_id', $selectedProjectId);
                                }),
                            ],
            'type'      => ['required', 'string', Rule::in(['1','2','3'])],
            'size'      => ['required', 'numeric', 'gt:0', 'max:255'],
            'unit'      => ['required', 'string',  'max:255'],
            'amount'    => ['required', 'numeric', 'min:0'],
            'is_corner' => ['required', 'boolean'],
            'project_id' => ['required', 'integer', Rule::in([$selectedProjectId])],
            'road_id'   => ['required', 'integer', Rule::exists('roads', 'id')->where('is_active', 1)],
            'facing_id' => ['required', 'integer', Rule::exists('facings', 'id')->where('is_active', 1)],
            'is_active' => ['required', 'boolean'],

        ]);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                throw new ValidationException($validator);
            }
            return back()->withErrors($validator)->withInput();
        }

        try {
            $data = DB::transaction(function () use ($request, $selectedProjectId, $amount) {
                $flags = PlotClassification::flags($selectedProjectId, true);
                return Plot::create(array_merge([
                    'name'          => $request->name,
                    'type'         => $request->type,
                    'size'         => $request->size,
                    'unit'         => $request->unit,
                    'amount'       => $amount,
                    'is_corner'         => $request->is_corner,
                    'project_id'         => $selectedProjectId,
                    'road_id'         => $request->road_id,
                    'facing_id'         => $request->facing_id,
                    'description'         => $request->description,
                    'is_active'     => $request->is_active,
                    'create_by'     => Auth::user()->id,
                ], PlotClassification::assignments($request, $selectedProjectId, $flags)));
            });
            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'message' => 'Plot saved successfully.',
                    'plot_id' => $data->id, 'tag_on_map' => $request->boolean('tag_on_map') && Auth::user()->can('update plot')], 201);
            }
            Alert::success('Notification', 'Plot saved successfully')->toToast()->toHtml();
            if ($request->boolean('tag_on_map') && Auth::user()->can('update plot')) {
                return redirect()->route('project.plot.index', ['tag_plot' => $data->id]);
            }
        } catch (ValidationException | \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $th) {
            throw $th;
        } catch (\Throwable $th) {
            report($th);
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Unable to save plot. Please try again or contact support.'], 500);
            }
            Alert::error('Notification', 'Unable to save plot. Please try again or contact support.')->toToast()->toHtml();
        }
        return back();
    }

    public function hold(Request $request)
    {
        $data = $request->validate(['plot_id' => 'required|integer', 'reason' => 'required|string']);
        DB::transaction(function () use ($data): void {
            $plot = Plot::query()->whereKey($data['plot_id'])
                ->where('project_id', (int) getSelectedTown())
                ->where('sold', 0)->where('is_active', 1)->lockForUpdate()->firstOrFail();
            abort_if($plot->holdPlots()->exists(), 409, 'Plot is already on hold.');
            HoldPlot::create(['plot_id' => $plot->id, 'reason' => $data['reason'], 'user_id' => Auth::id()]);
        });
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Plot placed on hold.'], 201);
        }
        Alert::success('Notification', 'Plot placed on hold.')->toToast()->toHtml();
        return back();
    }

    public function show(Request $request)
    {
        $data_list = Plot::query()->whereKey($request->id)
            ->where('project_id', PlotClassification::selectedProject($request))->firstOrFail();

        return response()->json([
            'status'    => Response::HTTP_OK,
            'message'   => 'Data Project by id',
            'data'      => $data_list
        ], Response::HTTP_OK);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Plot  $plot
     * @return \Illuminate\Http\Response
     */
    public function edit(Plot $plot)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Plot  $plot
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Plot $plot)
    {
        $selectedProjectId = PlotClassification::selectedProject($request);
        $amount = str_replace(',', '', (string) $request->amount);
        $request->merge(['amount' => $amount]);

        // Validate the incoming request data
        $validator = Validator::make($request->all(), [
            'name'      => ['required', 'string', 'max:255', Rule::unique('plots')->where(fn ($query) => $query->where('project_id', $selectedProjectId))->ignore($request->integer('id'))],
            'type'      => ['required', 'string', Rule::in(['1','2','3'])],
            'size'      => ['required', 'numeric', 'gt:0', 'max:255'],
            'unit'      => ['required', 'string'],
            'amount'    => ['required', 'numeric', 'min:0'],
            'is_corner' => ['required', 'boolean'],
            'id'         => ['required', 'integer'],
            'project_id' => ['required', 'integer', Rule::in([$selectedProjectId])],
            'road_id'   => ['required', 'integer', Rule::exists('roads', 'id')->where('is_active', 1)],
            'facing_id' => ['required', 'integer', Rule::exists('facings', 'id')->where('is_active', 1)],
            'description' => ['nullable', 'string'], // Adjust if this should be required
            'is_active' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                throw new ValidationException($validator);
            }
            return back()->withErrors($validator)->withInput();
        }
        // Find the plot by ID
        $plot = Plot::query()->whereKey($request->id)
            ->where('project_id', $selectedProjectId)->first();
        if (!$plot) {
            // Handle the case where the plot doesn't exist
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Plot not found.'], 404);
            }
            Alert::error('Error', 'Plot not found!')->toToast()->toHtml();
            return back();
        }

        try {
            DB::transaction(function () use ($plot, $request, $amount, $selectedProjectId) {
                $flags = PlotClassification::flags($selectedProjectId, true);
                $lockedPlot = Plot::query()->whereKey($plot->getKey())
                    ->where('project_id', $selectedProjectId)->lockForUpdate()->firstOrFail();
                $lockedPlot->update(array_merge([
                    'name'          => $request->name,
                    'type'          => $request->type,
                    'size'          => $request->size,
                    'unit'          => $request->unit,
                    'amount'        => $amount,
                    'is_corner'     => (bool) $request->is_corner,
                    'project_id'    => $selectedProjectId,
                    'road_id'       => $request->road_id,
                    'facing_id'     => $request->facing_id,
                    'description'   => $request->description,
                    'is_active'     => (bool) $request->is_active,
                ], PlotClassification::assignments($request, $selectedProjectId, $flags, $lockedPlot)));
            });

            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'message' => 'Plot updated successfully.']);
            }
            Alert::success('Notification', 'Plot updated successfully.')->toToast()->toHtml();
        } catch (ValidationException | \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $th) {
            throw $th;
        } catch (\Throwable $th) {
            report($th);
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Unable to update plot. Please try again or contact support.'], 500);
            }
            return back()->withErrors('Unable to update plot.')->withInput();
        }

        return back();
    }

    public function update_plot_number(Request $request)
    {
        $selectedProjectId = (int) getSelectedTown();
        // Validate the incoming request data
        $validatedData = $request->validate([
            'plot_id' => 'required|integer',
            'plot_number' => 'required|string|max:255',     // Validate the plot number field
            'plot_size_update' => 'required|numeric|min:0.01|max:255',
        ]);

        $duplicateName = Plot::query()->where('project_id', $selectedProjectId)
            ->where('name', $validatedData['plot_number'])
            ->where('id', '<>', $validatedData['plot_id'])->exists();
        if ($duplicateName) {
            return response()->json(['success' => false, 'message' => 'That plot number is already in use in this project.'], 422);
        }

        try {
            $plot = DB::transaction(function () use ($validatedData, $selectedProjectId) {
                $plot = Plot::query()->whereKey($validatedData['plot_id'])
                    ->where('project_id', $selectedProjectId)->lockForUpdate()->first();
                if (!$plot) return null;
                $plot->name = $validatedData['plot_number'];
                $plot->size = $validatedData['plot_size_update'];
                $plot->save();
                return $plot;
            });

            if ($plot) {
                // Return a successful response
                return response()->json([
                    'success' => true,
                    'message' => 'Plot number and size updated. Existing booking records were left unchanged.',
                    'plot' => $plot, // Return the updated plot details if needed
                ], 200);
            }

            // If no plot is found (unlikely due to validation)
            return response()->json([
                'success' => false,
                'message' => 'Plot not found!',
            ], 404);
        } catch (\Exception $e) {
            // Handle any unexpected errors
            return response()->json([
                'success' => false,
                'message' => 'An error occurred while updating the plot number.',
            ], 500);
        }
    }

    public function destroy(Request $request)
    {
        $request->validate(['id' => ['required', 'integer']]);
        try {
            $deleted = DB::transaction(function () use ($request) {
                $plot = Plot::query()->whereKey($request->id)->where('project_id', getSelectedTown())
                    ->where('sold', '!=', 1)->lockForUpdate()->first();
                if (!$plot) return false;
                $plot->delete();
                return true;
            });
            if (!$deleted) {
                if ($request->expectsJson()) return response()->json(['success' => false, 'message' => 'Plot not found or already sold.'], 409);
                Alert::error('Error', 'Plot not found or already sold.')->toToast()->toHtml();
                return back();
            }
            if ($request->expectsJson()) return response()->json(['success' => true, 'message' => 'Plot deleted successfully.']);
            Alert::success('Notification', 'Plot deleted successfully.')->toToast()->toHtml();
        } catch (\Throwable $th) {
            report($th);
            if ($request->expectsJson()) return response()->json(['success' => false, 'message' => 'Unable to delete plot.'], 500);
            Alert::error('Error', 'Unable to delete plot.')->toToast()->toHtml();
        }
        return back();
    }
    public function unHold(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer']);
        DB::transaction(function () use ($data): void {
            $plot = Plot::query()->whereKey($data['id'])
                ->where('project_id', (int) getSelectedTown())->where('sold', 0)
                ->lockForUpdate()->firstOrFail();
            $holds = HoldPlot::where('plot_id', $plot->id)->lockForUpdate()->get();
            abort_if($holds->isEmpty(), 404, 'Plot is not on hold.');
            abort_if($holds->contains(fn ($hold) => $hold->booking_id !== null), 409,
                'Booking-owned holds must be released through the booking workflow.');
            foreach ($holds as $hold) {
                $hold->delete();
            }
        });
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Plot hold released.'], 200);
        }
        Alert::success('Notification', 'Plot hold released.')->toToast()->toHtml();
        return back();
    }

    public function inventory(Request $request)
    {
        $projectId = getSelectedTown();

        // Fetch all active plots for the selected project
        $plots = Plot::whereDoesntHave('holdPlots')->where([
            'project_id' => $projectId,
            'is_active' => 1
        ])->get();
        $totalPlots = Plot::where([
            'project_id' => $projectId,
            'is_active' => 1
        ])->get();
        $holdPlots = Plot::whereHas('holdPlots')->where([
            'project_id' => $projectId,
            'is_active' => 1
        ])->get();

        // Categorize plots
        $soldPlots = $totalPlots->where('sold', 1);
        $unsoldPlots = $plots->where('sold', 0);
        $holdPlots = $holdPlots->where('sold', 0);

        // Categorize by type
        $soldResidential = $soldPlots->where('type', 1);
        $unsoldResidential = $unsoldPlots->where('type', 1);
        $holdResidential = $holdPlots->where('type', 1);
        $soldShops = $soldPlots->where('type', 2);
        $unsoldShops = $unsoldPlots->where('type', 2);
        $holdShops = $holdPlots->where('type', 2);

        // Calculate total plot size
        $totalSize = $totalPlots->sum('size');
        $soldSize = $soldPlots->sum('size');
        $unsoldSize = $unsoldPlots->sum('size');
        $holdSize = $holdPlots->sum('size');
        // Inventory amount is a rate per stored size unit, not a plot total.
        $rateValue = static fn ($rows) => $rows->reduce(
            static fn ($sum, $plot) => bcadd($sum, bcadd(bcmul((string) ($plot->amount ?? 0), (string) ($plot->size ?? 0), 4), '0.005', 2), 2),
            '0.00'
        );
        $totalInventoryValue = $rateValue($totalPlots);
        $unsoldInventoryValue = $rateValue($unsoldPlots);
        $holdInventoryValue = $rateValue($holdPlots);
        // Use the current finalized, non-cancelled agreement, once per sold plot.
        $agreements = \App\Models\Booking::query()
            ->where('project_id', $projectId)->whereIn('plot_id', $soldPlots->pluck('id'))
            ->where('cancel_status', '0')->whereNull('cancel_posted_at')->where('status', 'active')
            ->orderByDesc('id')->get(['id', 'plot_id', 'total_price'])->unique('plot_id');
        $soldInventoryValue = $agreements->reduce(
            static fn ($sum, $agreement) => bcadd($sum, (string) $agreement->total_price, 2), '0.00'
        );
        $missingSoldAgreementCount = $soldPlots->count() - $agreements->count();
        $valueChartData = [
            'sold' => (float) $soldInventoryValue,
            'pending' => (float) $unsoldInventoryValue,
            'hold' => (float) $holdInventoryValue,
        ];

        // Chart Data: Total Plots

        $chartData = [
            'total'  => $totalPlots->count(),
            'sold'   => $soldPlots->count(),
            'unsold' => $unsoldPlots->count(),
            'hold' => $holdPlots->count(),
        ];

        // Chart Data: Plot Size Distribution
        $sizeChartData = [
            'totalSize'  => $totalSize ?: 1, // Prevent division by zero
            'soldSize'   => $soldSize,
            'unsoldSize' => $unsoldSize,
            'holdSize' => $holdSize,
        ];

        // Chart Data: Residential (Sold vs. Unsold)
        $residentialChartData = [
            'sold'   => $soldResidential->count(),
            'unsold' => $unsoldResidential->count(),
            'hold' => $holdResidential->count(),
        ];
        // Chart Data: Shops (Sold vs. Unsold)
        $shopsChartData = [
            'sold'   => $soldShops->count(),
            'unsold' => $unsoldShops->count(),
            'hold' => $holdShops->count(),
        ];

        return view('admin.plots.inventory', compact(
            'soldPlots',
            'unsoldPlots',
            'holdPlots',
            'soldResidential',
            'unsoldResidential',
            'holdResidential',
            'soldShops',
            'unsoldShops',
            'holdShops',
            'chartData',
            'sizeChartData',
            'residentialChartData',
            'shopsChartData',
            'totalInventoryValue',
            'soldInventoryValue',
            'unsoldInventoryValue',
            'holdInventoryValue',
            'valueChartData',
            'missingSoldAgreementCount'
        ))->with('title', 'Plots Inventory');
    }

    public function showPlotHistory($id)
    {
        $plot = Plot::findOrFail($id);

        // Decode JSON history
        $plotHistory = json_decode($plot->plot_history, true) ?? [];

        return view('admin.plots.history', compact('plot', 'plotHistory'))->with('title', 'Plot Booking History');
    }
}
