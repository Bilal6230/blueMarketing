<?php

namespace App\Http\Controllers;

use App\Services\Finance\FinancialAmountColumns;

use App\Models\Booking;
use App\Services\Booking\BookingAmendmentService;
use App\Services\Booking\BookingPaidAmountResolver;
use App\Models\BookingDetail;
use App\Models\BookingEditAudit;
use App\Models\BookingVoucher;
use App\Models\ChargeType;
use App\Models\CustomerLedger;
use App\Models\DraftLedger;
use App\Models\HeadAccounting;
use App\Models\Installment;
use App\Models\JournalVoucher;
use App\Models\JournalVoucherDetail;
use App\Models\Lead;
use App\Models\Ledger;
use App\Models\PendingUpdate;
use App\Models\Plot;
use App\Models\Project;
use App\Models\ProjectHeadSubhead;
use App\Models\SubheadAccounting;
use App\Models\User;
use App\Services\Booking\BookingEditLifecycleInspector;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RealRashid\SweetAlert\Facades\Alert;
use App\Models\Role;
use Symfony\Component\HttpFoundation\Response;

class BookingController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $projectId = getSelectedTown();
        $x['title'] = 'Plots Sale List';
        $x['data'] = Booking::with('customer', 'plot.holdPlots', 'project', 'broker')->where('project_id', $projectId)->get();
        $x['role'] = Role::get();
        $x['transferredBookings'] = JournalVoucher::where('project_id',$projectId)
            ->whereIn('reference',$x['data']->map(fn($booking)=>'TRANSFER-'.$booking->id)->all())
            ->pluck('reference')->flip();

        $x['ownershipHistories'] = collect();
        foreach ($x['data'] as $record) {
            if (!$x['transferredBookings']->has('TRANSFER-'.$record->id)) continue;
            try {
                $history = \App\Services\Booking\BookingTransferRecoveryHistory::resolve($record);
                $periods = collect($history['periods'] ?? []);
                $rows = $periods->map(function ($period, $index) use ($record, $periods) {
                    $lead = \App\Models\Lead::find($period['customer_id']);
                    $date = Carbon::parse($period['transfer_date'])->toDateString();
                    $start = $index ? Carbon::parse($periods[$index-1]['transfer_date'])->toDateString() : Carbon::parse($record->booking_date)->toDateString();
                    // Only explicitly linked receipts, never guess from plot alone.
                    $receipts = DB::table('customer_ledger')->where('project_id', $record->project_id)
                        ->where('plot_id', $record->plot_id)->where('customer_id', $period['customer_id'])
                        ->where('transaction_type','PPR')
                        ->whereIn('id', \App\Models\BookingVoucher::where('booking_id',$record->id)->where('voucher_series','PPR')->select('customer_ledger_id'))
                        ->whereDate('date','>=',$start)->whereDate('date','<=',$date)
                        ->orderBy('id')->get(['id','date',...array_values(FinancialAmountColumns::columns('customer_ledger',true)),'payment_type','passing_status','is_active'])
                        ->map(fn($receipt)=>['id'=>$receipt->id,'date'=>$receipt->date,'credit'=>FinancialAmountColumns::credit($receipt,true),'payment_type'=>$receipt->payment_type,'passing_status'=>$receipt->passing_status,'is_active'=>$receipt->is_active]);
                    return (object) ['booking_id'=>$record->id,'transfer_date'=>$date,'snapshot'=>json_encode([
                        'booking'=>['total_price'=>$period['total_price'],'plot_type'=>$record->plot_type],
                        'customer'=>$lead ? trim($lead->first_name.' '.$lead->last_name) : 'Customer #'.$period['customer_id'],
                        'phone'=>$lead?->phone_number,'broker'=>null,'plot'=>$record->plot?->name,
                        'schedule'=>[], 'receipts'=>$receipts->toArray(),
                    ], JSON_THROW_ON_ERROR)];
                });
                $x['ownershipHistories']->put($record->id,$rows);
            } catch (DomainException $exception) {
                Log::warning('Booking ownership history requires reconciliation', ['booking_id'=>$record->id,'reason'=>$exception->getMessage()]);
            }
        }

        // Calculate the sum of the sale amount
        $x['totalSaleAmount'] = $x['data']->filter(fn($booking)=>(string)$booking->cancel_status==='0' && !$booking->cancel_posted_at && $booking->status==='active')->sum('total_price');

        return view('admin.booking.index', $x);
    }


    public function recovery_list()
    {
        $x['title'] = 'Project Recovery Report';
        $today = Carbon::today()->toDateString();

        // Fetch data with required relations
        $x['data'] = Booking::with([
            'customer',
            'plot',
            'project',
            'broker',
            'bookingDetails' => function ($query) use ($today) {
                $query->whereDate('due_date', '<=', $today);
            }
        ])
            ->where('project_id', getSelectedTown())
            ->where('cancel_status', '0')->whereNull('cancel_posted_at')->where('status','active')
            ->get();

        $x['recoveryRows']=[];
        $x['sum_due_amount']='0.00';$x['sum_received']='0.00';$x['sum_transferred']='0.00';$x['sum_balance']='0.00';$x['unreconciled']=0;
        foreach($x['data'] as $booking){
            $due=number_format((float)getSumDueAmount($booking->id),2,'.','');
            try {
                $report=app(\App\Services\Booking\BookingRecoveryReport::class);
                $paid=$report->currentReceipts($booking)->reduce(fn($sum,$receipt)=>bcadd($sum,(string)FinancialAmountColumns::credit($receipt,true),2),'0.00');
                $shift=$report->transferredCredit($booking);
                $balances=\App\Services\Booking\BookingRecoveryReport::balances($due,(string)$booking->total_price,bcadd($paid,$shift,2));
                $balance=$balances['balance'];
                $x['recoveryRows'][$booking->id]=['due'=>$due,'paid'=>$paid,'transferred'=>$shift]+$balances;
                $x['sum_due_amount']=bcadd($x['sum_due_amount'],$due,2);
                $x['sum_received']=bcadd($x['sum_received'],$paid,2);
                $x['sum_transferred']=bcadd($x['sum_transferred'],$shift,2);
                $x['sum_balance']=bcadd($x['sum_balance'],$balance,2);
            }catch(\DomainException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Validation\ValidationException $e){
                $x['unreconciled']++;
                $x['recoveryRows'][$booking->id]=['due'=>$due,'paid'=>null,'transferred'=>null,'balance'=>null,'overall_balance'=>null];
            }
        }

        $x['role'] = Role::get();

        return view('admin.reports.bookings.project_recovery', $x);
    }



    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function sale()
    {
        $x['title'] = 'New Booking invoice';
        $x['selectedProject'] = Project::findOrFail((int) getSelectedTown());
        $x['agreementEmployees'] = $this->agreementEmployees((int)getSelectedTown());
        $x['agreementDealers'] = DB::table('dealers')->where('project_id',getSelectedTown())->where('is_active',1)->orderBy('name')->get(['id','name']);
        // Retrieve the joined data from project_head_subheads and subhead_accountings
        $brokers = app(\App\Services\Booking\BookingBrokerOptions::class)->options((int)getSelectedTown());

        $x['brokers'] = $brokers;

        return view('admin.booking.sale', $x);
    }

    private function agreementEmployees(int $project)
    {
        return User::query()->where('project_id',$project)->orderBy('name')->get(['id','name']);
    }

    public function bookingBuyerOptions(Request $request)
    {
        $projectId = (int) getSelectedTown();
        $actor = $request->user();
        abort_unless($actor && ($actor->hasRole('superadmin') || (int) $actor->project_id === $projectId), 403);
        $data = $request->validate(['q'=>['nullable','string','max:100'],'id'=>['nullable','integer','min:1']]);
        $term = trim($data['q'] ?? '');
        $query = Lead::query()->where('project_id',$projectId)->where('is_active',1);
        $query->bookingBuyers();
        if (!empty($data['id'])) $query->whereKey($data['id']);
        elseif ($term !== '') {
            $query->where(function ($q) use ($term) {
                foreach (['first_name','last_name','father_name','nic_number','phone_number','mobile_number'] as $field)
                    $q->orWhere($field,'like','%'.$term.'%');
                $q->orWhereRaw("CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,'')) LIKE ?", ['%'.$term.'%']);
                if (ctype_digit($term)) $q->orWhere('id',(int)$term);
            });
        }
        $rows = $query->orderBy('first_name')->orderBy('id')->limit(30)
            ->get(['id','first_name','last_name','father_name','nic_number','phone_number','mobile_number','home_address','office_address','email','whatsapp']);
        return response()->json(['items'=>$rows->map(fn($lead)=>[
            'id'=>(string)$lead->id,'text'=>'#'.$lead->id.' — '.trim($lead->first_name.' '.$lead->last_name).' — '.$lead->mobile_number,
            'buyer_name'=>trim($lead->first_name.' '.$lead->last_name),'father_name'=>$lead->father_name,
            'cnic'=>$lead->nic_number,'mobile'=>$lead->mobile_number,'phone'=>$lead->phone_number,
            'address'=>$lead->home_address ?: $lead->office_address,'email'=>$lead->email,'whatsapp'=>$lead->whatsapp,
            'version'=>\App\Services\Booking\BookingAgreementFields::version($lead),
        ])->values()]);
    }

    public function editBooking($id, ?BookingEditLifecycleInspector $inspector = null)
    {
        $inspector ??= app(BookingEditLifecycleInspector::class);
        $booking = Booking::with(['project', 'customer', 'plot', 'broker'])
            ->where('project_id', getSelectedTown())
            ->where('cancel_status', '0')
            ->findOrFail($id);

        $brokers = app(\App\Services\Booking\BookingBrokerOptions::class)->options(
            (int)$booking->project_id, $booking->broker_id === null ? null : (int)$booking->broker_id);

        try {
            $paymentSummary = app(BookingPaidAmountResolver::class)->resolve($booking);
            $paymentAttributionRequired = false;
        } catch (DomainException $exception) {
            $paymentSummary = null;
            $paymentAttributionRequired = $exception->getMessage() === 'PAYMENT_ATTRIBUTION_REQUIRED';
        }

        return view('admin.booking.edit', [
            'title' => 'Edit Booking #' . $booking->id,
            'booking' => $booking,
            'brokers' => $brokers,
            'agreementEmployees' => $this->agreementEmployees((int)$booking->project_id),
            'agreementDealers' => collect(),
            'savedDealerAgreements' => Schema::hasTable('booking_dealer_agreements') ? DB::table('booking_dealer_agreements')->where('booking_id',$booking->id)->get() : collect(),
            'pricingLifecycle' => $inspector->inspect($booking)->toArray(),
            'paymentSummary' => $paymentSummary,
            'paymentAttributionRequired' => $paymentAttributionRequired,
            'scheduleRows' => BookingDetail::where('booking_id',$booking->id)->orderBy('id')->get(),
            'scheduleVersion' => \App\Services\Booking\IntegratedPaymentSchedule::version($booking),
        ]);
    }

    public function legacyPriceRedirect($id)
    {
        $booking = Booking::query()
            ->where('project_id', (int) getSelectedTown())
            ->where('cancel_status', '0')
            ->findOrFail($id);

        return redirect(route('booking.edit', ['id' => $booking->id]) . '#pricing');
    }

    public function updateBooking(Request $request, $id, BookingAmendmentService $service)
    {
        $projectId = (int) getSelectedTown();
        Booking::query()
            ->where('project_id', $projectId)
            ->where('cancel_status', '0')
            ->findOrFail($id);

        $request->validate([
            'expected_updated_at' => ['present', 'nullable', 'string'],
            'expected_broker_id' => ['present', 'nullable', 'integer'],
            'expected_booking_date' => ['required', 'date'],
            'expected_status' => ['required', 'string', 'in:active,inactive'],
            'broker_id' => ['nullable', 'integer'],
            'booking_date' => ['required', 'date'],
            'status' => ['required', 'string', 'in:active,inactive'],
            'expected_plot_rate' => ['required'],
            'expected_is_park' => ['required', 'integer', 'in:0,1'],
            'expected_park_facing' => ['required'],
            'expected_is_corner' => ['required', 'integer', 'in:0,1'],
            'expected_carner_price' => ['required'],
            'expected_dicount_value' => ['required'],
            'expected_total_price' => ['required'],
            'plot_rate' => ['nullable'],
            'is_park' => ['nullable', 'integer', 'in:0,1'],
            'park_facing' => ['nullable'],
            'is_corner' => ['nullable', 'integer', 'in:0,1'],
            'carner_price' => ['nullable'],
            'dicount_value' => ['nullable'],
            'reason' => ['nullable', 'string', 'max:500'],
            'total_price' => ['prohibited'],
        ]);

        try {
            $booking = Booking::where('project_id', $projectId)->findOrFail($id);
            $this->validateImmutableBookingFields($request, $booking);
            $result = DB::transaction(function()use($service,$id,$projectId,$request){
                DB::table('projects')->where('id',$projectId)->lockForUpdate()->firstOrFail();
                $result=$service->update((int)$id,$projectId,$request->all(),Auth::user()->can('update booking'),Auth::user()->can('update booking price'),Auth::id());
                if($request->boolean('buyer_edit')||$request->boolean('crm_sync')||$request->has('agreement')||$request->has('dealers')){
                    abort_unless(Auth::user()->can('update booking'),403);
                    $record=Booking::where('project_id',$projectId)->lockForUpdate()->findOrFail($id);
                    $lead=Lead::where('project_id',$projectId)->lockForUpdate()->findOrFail($record->customer_id);
                    app(\App\Services\Booking\BookingAgreementFields::class)->capture($record,$lead,$request->all(),$request->user(),false);
                    $result['changed']=true;
                }
                if($request->has('custom_fields')){
                    abort_unless(Auth::user()->can('update booking'),403);
                    \App\Services\Booking\CustomFields::save(Booking::where('project_id',$projectId)->lockForUpdate()->findOrFail($id),(array)$request->input('custom_fields'),(int)Auth::id());
                    $result['changed']=true;
                }
                if($request->boolean('replace_payment_schedule')){
                    abort_unless(Auth::user()->can('update booking'),403);
                    $request->validate(['payment_schedule'=>'required|array','expected_schedule_version'=>'required|string|size:64','schedule_reason'=>'required|string|max:500']);
                    if($result['price_changed']){
                        if(empty($result['integrated_schedule_replaced']))throw new DomainException('SEPARATE_SCHEDULE_AMENDMENT_REQUIRED');
                        return $result;
                    }
                    $record=Booking::where('project_id',$projectId)->lockForUpdate()->findOrFail($id);
                    app(\App\Services\Booking\IntegratedPaymentSchedule::class)->replace($record,$request->input('payment_schedule'),$request->input('expected_schedule_version'),Auth::id(),$request->input('schedule_reason'));
                    $result['changed']=true;
                }
                return $result;
            });
        } catch (DomainException $exception) {
            // A generic error masked the exact accounting guard rejecting
            // historical Booking edits (for example discounted SV history).
            // Never bypass source/leg verification to make an edit succeed.
            Log::warning('Booking amendment rejected by accounting validation.', [
                'booking_id' => (int) $id,
                'project_id' => $projectId,
                'reason' => $exception->getMessage(),
            ]);
            $errorMessage = match ($exception->getMessage()) {
                'SCHEDULE_PAYMENT_ACTIVITY' => 'Payment activity exists. Schedule rows are protected until installment-level allocation is verified.',
                'DEALER_AGREEMENT_REVISION_REQUIRED' => 'Existing dealer agreements require an authorized revision before price amendment.',
                'INTEGRATED_PRICE_AMENDMENT_REQUIRED' => 'Enable schedule amendment and reconcile the replacement plan before changing this price.',
                'SEPARATE_SCHEDULE_AMENDMENT_REQUIRED' => 'Save schedule changes separately from pricing amendments.',
                'PAYMENT_ATTRIBUTION_REQUIRED' => 'Some historical payments cannot be linked safely to this booking. Please review payment attribution before changing the sale price.',
                'STALE_BOOKING' => 'This booking was changed after you opened the page. Refresh and review the latest information before saving.',
                'BROKER_NOT_IN_PROJECT', 'BROKER_NOT_AVAILABLE_IN_PROJECT' => 'The selected broker is inactive or is not available for this project.',
                'AMENDMENT_REASON_REQUIRED' => 'A reason is required for a pricing amendment.',
                'BROKER_PERMISSION_REQUIRED', 'METADATA_PERMISSION_REQUIRED', 'PRICING_PERMISSION_REQUIRED' => 'You do not have permission to make one or more of these changes.',
                'BOOKING_SV_SOURCE_MISSING' => 'The original Sales Voucher for this booking is missing. This booking requires accounting reconciliation before changing its price or date.',
                'BOOKING_SV_SOURCE_AMBIGUOUS' => 'The original Sales Voucher does not have one uniquely matched, balanced Booking debit/credit pair. The edit was safely blocked.',
                'BOOKING_BO_SOURCE_AMBIGUOUS' => 'The original Booking ledger amount and Sales Voucher do not reconcile with the saved sale price. Review the original BO/SV postings.',
                'BOOKING_SV_DETAIL_MISMATCH' => 'The original Sales Voucher detail amounts differ from its ledger entries. Review the linked accounting before amending.',
                'BOOKING_SV_UNBALANCED' => 'The resulting Sales Voucher would be unbalanced. No Booking or ledger change was saved.',
                'BOOKING_NOT_ACTIVE' => 'Only an active booking can be amended.',
                default => 'Booking amendment could not be completed. Reference: '.preg_replace('/[^A-Z0-9_]/','',strtoupper($exception->getMessage())),
            };
            if ($request->expectsJson()) {
                return response()->json(['message' => $errorMessage, 'errors' => ['booking' => [$errorMessage]]], 422);
            }
            return back()->withErrors(['booking' => $errorMessage])->withInput();
        } catch (\InvalidArgumentException $exception) {
            // Calculator errors are user-correctable validation failures, not
            // unexpected HTTP 500s. Do not leak SQL or internal stack traces.
            $message = match ($exception->getMessage()) {
                'PLOT_RATE_MUST_BE_POSITIVE' => 'Plot rate must be greater than zero.',
                'DISCOUNT_EXCEEDS_GROSS' => 'Discount cannot exceed the total plot price and charges.',
                'TOTAL_MUST_BE_POSITIVE' => 'Final sale price must be greater than zero.',
                'PLOT_RATE_DB_OVERFLOW', 'BASE_AMOUNT_DB_OVERFLOW',
                'GROSS_AMOUNT_DB_OVERFLOW', 'TOTAL_PRICE_DB_OVERFLOW'
                    => 'The calculated amount exceeds the allowed sale-price limit.',
                default => 'The amended pricing contains an invalid amount. Review rate, charges and discount.',
            };
            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'errors' => ['pricing' => [$message]]], 422);
            }
            return back()->withErrors(['pricing' => $message])->withInput();
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            throw $exception;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('Booking amendment failed.', [
                'booking_id' => $id,
                'project_id' => $projectId,
                'user_id' => Auth::id(),
                'exception' => $exception,
            ]);

            if ($request->expectsJson()) {
                return response()->json(['message' => 'The booking could not be updated. Please try again.'], 422);
            }
            return back()->withErrors(['booking' => 'The booking could not be updated. Please try again.'])->withInput();
        }

        $message = !$result['changed'] ? 'No booking changes were needed.'
            : ($result['price_changed']
                ? 'Booking updated; the original BO and SV accounts were reconciled without changing voucher IDs.' . ($result['schedule_reset'] ? ' Payment schedule was reset.' : '')
                : 'Booking updated successfully.');
        $redirect = redirect()->route('booking.plot.index')->with('success', $message);
        if (bccomp($result['refund_due'], '0.00', 2) === 1) {
            $redirect->with('warning', 'Refund due: Rs ' . $result['refund_due'] . '. Accountant action is required.');
        }
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message, 'refund_due' => $result['refund_due']]);
        }
        return $redirect;
    }

    private function validateImmutableBookingFields(Request $request, Booking $booking): void
    {
        $fields = [
            'project_id', 'customer_id', 'plot_id', 'plot_type', 'plot_size',
        ];

        foreach ($fields as $field) {
            if (!$request->exists($field)) {
                continue;
            }

            $submitted = trim((string) $request->input($field));
            $persisted = trim((string) $booking->{$field});

            if ($submitted !== $persisted) {
                $message = $field === 'customer_id'
                    ? 'Customer changes must be completed through File Transfer.'
                    : 'The ' . str_replace('_', ' ', $field) . ' field is locked and cannot be changed here.';
                throw ValidationException::withMessages([$field => $message]);
            }
        }
    }

    public function fileTransfer($id)
    {
        $x['title'] = 'File Transfer';
        $x['data'] = Plot::where('project_id',getSelectedTown())->get();
        $x['role'] = Role::get();
        $x['installments'] = Installment::get();
        $projects = Project::where('id', getSelectedTown())->get();
        $x['projects'] = $projects;
        $x['booking'] = $booking = Booking::where('project_id', (int) getSelectedTown())->findOrFail($id);
        $x['customers'] = Lead::where('project_id', getSelectedTown())->whereKey($booking->customer_id)
            ->get(['id','first_name','last_name','relate','father_name','phone_number']);
        $x['plots'] = Plot::whereDoesntHave('holdPlots')
            ->where('type', $booking->plot_type)
            ->where('project_id', getSelectedTown())
            ->whereKey($booking->plot_id)
            ->get();
        // Retrieve the joined data from project_head_subheads and subhead_accountings
        $brokers = app(\App\Services\Booking\BookingBrokerOptions::class)->options((int)getSelectedTown(), $booking->broker_id === null ? null : (int)$booking->broker_id);

        $x['brokers'] = $brokers;
        $x['settlementEnabled'] = \App\Services\Booking\TransferSettlementStore::available();
        $x['transferReceiptTotal']=null;
        $x['transferChargePreview']=null;
        if($x['settlementEnabled']){
            try {
                $receipts=app(\App\Services\Booking\BookingTransferSettlement::class)->sourceReceipts($booking);
                $x['transferReceiptTotal']=collect($receipts)->reduce(fn($sum,$receipt)=>bcadd($sum,(string)$receipt['amount'],2),'0.00');
            } catch(\DomainException|\Illuminate\Validation\ValidationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                // Never guess an unreconciled customer balance.
            }
        }

        if($x['settlementEnabled']){
            try {
                $x['transferChargePreview']=app(\App\Services\Booking\BookingTransferSettlement::class)->chargePreview($booking);
            } catch (\DomainException|\Illuminate\Validation\ValidationException $e) {
                // Do not report zero when the old owner's charge evidence is invalid.
            }
        }

        return view('admin.booking.file_transfer', $x);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */

    public function fileTransferCustomerOptions(Request $request)
    {
        $projectId = (int) getSelectedTown();
        $actor = $request->user();
        abort_unless($actor && ($actor->hasRole('superadmin') || (int) $actor->project_id === $projectId), 403);
        $data = $request->validate(['q' => ['nullable','string','max:100']]);
        $term = trim($data['q'] ?? '');
        $query = Lead::query()->where('project_id', $projectId)->where('is_active',1)->bookingBuyers();
        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                foreach (['first_name','last_name','father_name','nic_number','phone_number','mobile_number'] as $field) {
                    $q->orWhere($field, 'like', '%'.$term.'%');
                }
                $q->orWhereRaw("CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,'')) LIKE ?", ['%'.$term.'%']);
                if (ctype_digit($term)) $q->orWhere('id', (int) $term);
            });
        }
        return response()->json(['items' => $query->orderBy('first_name')->orderBy('id')->limit(30)
            ->get(['id','first_name','last_name','relate','father_name','nic_number','phone_number','mobile_number','home_address','office_address','email','whatsapp_number'])
            ->map(fn ($lead) => [
                ...\App\Services\Booking\BookingAgreementFields::snapshot($lead),
                'whatsapp'=>$lead->whatsapp_number,
                'id' => (string) $lead->id,
                'text' => '#'.$lead->id.' — '.trim($lead->first_name.' '.$lead->last_name.' '.$lead->relate.' '.$lead->father_name).' — '.($lead->phone_number ?: $lead->mobile_number),
            ])->values()]);
    }

    public function store(Request $request)
    {
        $projectId = (int) getSelectedTown();
        // No discount is a valid zero-discount booking. Normalize once before
        // both request validation and precise BCMath pricing.
        if(trim((string)$request->input('discount_value',''))===''){
            $request->merge(['discount_value'=>'0']);
        }
        foreach (['plot_rate', 'total_price', 'park_facing', 'carner_price', 'discount_value'] as $moneyField) {
            if ($request->exists($moneyField)) {
                $request->merge([$moneyField => str_replace(',', '', (string) $request->input($moneyField))]);
            }
        }
        // Validate the incoming request data
        $validator = Validator::make($request->all(), [
            'id' => ['prohibited'],
            'project_id' => ['required', 'integer', Rule::in([$projectId])],
            'customer_id' => ['required', 'integer', Rule::exists('leads', 'id')->where(fn ($query) => $query->where('project_id', $projectId))],
            'plot_id' => ['required', 'integer', Rule::exists('plots', 'id')->where(fn ($query) => $query->where('project_id', $projectId)->where('sold', 0)->where('is_active', 1))],
            'plot_type' => ['required','integer','in:1,2'],
            'plot_size' => 'required',
            'plot_rate' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'total_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'is_corner' => ['nullable', 'boolean'],
            'is_park' => ['nullable', 'boolean'],
            'park_facing' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'carner_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'booking_date' => 'required|date',
            'status' => 'required|string|in:active,inactive',
            'broker_id' => ['nullable','integer','min:1'],
        ]);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please review the booking fields.', 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $plotType = $request->plot_type;
        if ($plotType == 1) {
            $plotType = 'R-';
        } elseif ($plotType == 2) {
            $plotType = 'C-';
        }
        DB::beginTransaction();

        try {
            DB::table('projects')->where('id',$projectId)->lockForUpdate()->firstOrFail();
            if ($request->filled('broker_id') && !app(\App\Services\Booking\BookingBrokerOptions::class)->valid($projectId,(int)$request->input('broker_id'))) {
                throw ValidationException::withMessages(['broker_id'=>'Select an active dealer from the current project.']);
            }
            $plot = Plot::query()->whereKey((int) $request->input('plot_id'))
                ->where('project_id', $projectId)->where('sold', 0)->where('is_active', 1)
                ->lockForUpdate()->firstOrFail();
            abort_unless(!$plot->holdPlots()->exists(), 409, 'This plot is on hold and cannot be booked.');
            abort_unless((int)$plot->type === (int)$request->input('plot_type'), 422, 'Selected plot type does not match inventory.');
            $customer = Lead::query()->whereKey((int) $request->input('customer_id'))
                ->where('project_id', $projectId)->where('is_active',1)->bookingBuyers()->lockForUpdate()->firstOrFail();
            $bookingDate = Carbon::parse($request->input('booking_date'))->toDateString();
            $configuredRate = $this->effectivePlotRate($projectId, $plot, $bookingDate);
            $inventory = \App\Services\Booking\InventoryBookingPricing::resolve(
                $plot, $request->all(), $configuredRate,
                $this->effectiveProjectChargeRates($projectId, $bookingDate), $request->user()
            );
            $effectivePlotRate = $inventory['plot_rate'];
            $extra=$request->validate(['other_charges'=>'nullable|numeric|min:0|decimal:0,2|max:99999999.99','other_charges_reason'=>'nullable|string|max:1000']);
            $other=bcadd((string)($extra['other_charges']??'0'),'0',2);
            if(bccomp($other,'0',2)>0){
                abort_unless($request->user()->can('update booking price'),403);
                if(trim($extra['other_charges_reason']??'')==='')throw ValidationException::withMessages(['other_charges_reason'=>'Specify the additional property charges.']);
            }
            try {
                $calculator=app(\App\Services\Booking\BookingPriceCalculator::class);
                $gross=$calculator->calculate((string)$plot->size,$effectivePlotRate,$inventory['is_park'],$inventory['park_facing'],$inventory['is_corner'],$inventory['carner_price'],'0',$other);
                $discount=\App\Services\Booking\BookingDiscount::resolve($request->all(),$gross->grossAmount,$request->user());
                $exact=$calculator->calculate((string)$plot->size,$effectivePlotRate,$inventory['is_park'],$inventory['park_facing'],$inventory['is_corner'],$inventory['carner_price'],$discount['amount'],$other);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['plot_rate'=>$e->getMessage()]);
            }
            $pricing=['park_facing'=>$exact->parkCharge,'carner_price'=>$exact->cornerCharge,
                'discount_value'=>$exact->discount,'total_price'=>$exact->totalPrice];

            // This route is create-only. Posted bookings are amended through
            // the dedicated guarded workflow, never overwritten here.
            $booking = Booking::create([
                    'project_id' => $projectId,
                    'customer_id' => $request->input('customer_id'),
                    'plot_id' => $request->input('plot_id'),
                    'plot_type' => $request->input('plot_type'),
                    'plot_size' => $plot->size,
                    // Persist the same effective, date-scoped rate used for
                    // the total so later reports and amendments agree.
                    'plot_rate' => $effectivePlotRate,
                    'is_corner' => (int) $inventory['is_corner'],
                    'is_park' => (int) $inventory['is_park'],
                    'park_facing' => $pricing['park_facing'],
                    'carner_price' => $pricing['carner_price'],
                    'dicount_value' => $pricing['discount_value'],
                    'total_price' => $pricing['total_price'],
                    'broker_id' => $request->input('broker_id'),
                    'booking_date' => $request->input('booking_date'),
                    'status' => $request->input('status'),
                    'user_id' => Auth::id(),
                ]);

            \App\Services\Booking\CustomFields::save($booking,(array)$request->input('custom_fields',[]),(int)Auth::id(),true);
            app(\App\Services\Booking\BookingAgreementFields::class)->capture($booking,$customer,$request->all(),$request->user(),true);

            if($request->has('payment_schedule')){
                $request->validate(['payment_schedule'=>'required|array']);
                app(\App\Services\Booking\IntegratedPaymentSchedule::class)->create($booking,$request->input('payment_schedule'));
            }

            $metadata=$booking->agreement_details??[];
            $metadata['other_charges']=['amount'=>$other,'reason'=>$extra['other_charges_reason']??null];
            $metadata['pricing_discount']=$discount;
            $metadata['sale_rate_source']=$inventory['rate_source'];
            $metadata['facing_charge_name']=$inventory['facing_name'];
            $metadata['sale_rate_unit']=(string)$plot->unit;
            $metadata['print_plot_location']=[
                'block'=>$plot->block_id && Schema::hasTable('blocks')?DB::table('blocks')->where('project_id',$projectId)->where('id',$plot->block_id)->value('name'):null,
                'sector'=>$plot->sector_id && Schema::hasTable('zones')?DB::table('zones')->where('id',$plot->sector_id)->value('zone_name'):null,
            ];
            $metadata['pricing_discount']['gross']=bcadd((string)$booking->total_price,(string)$booking->dicount_value,2);
            $metadata['pricing_discount']['effective_rate']=bcdiv(bcadd(bcdiv((string)$booking->total_price,(string)$plot->size,4),'0.005',4),'1',2);
            $booking->agreement_details=$metadata;
            $booking->save();

            if (config('booking.lifecycle_enabled', false)) {
                app(\App\Services\Booking\DraftLifecycle::class)->reserve($booking, $plot, (int) Auth::id());
                DB::commit();
                if ($request->expectsJson()) {
                    return response()->json(['success' => true, 'draft_number' => $booking->draft_number, 'message' => 'Draft booking saved.']);
                }
                return redirect()->route('booking.drafts');
            }

            $this->postBookingSale($booking, $plot, $customer);
            app(\App\Services\Booking\DealerCrmActivity::class)->booking((int)$booking->project_id,(int)$booking->id,0,'sale posted',(int)Auth::id());

            DB::commit();

            Alert::success('Notification', 'Data saved successfully')->toToast()->toHtml();
            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'message' => 'Booking created successfully.']);
            }
            return redirect()->route('booking.plot.index');
        } catch (\Throwable $th) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if($th instanceof ValidationException || $th instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface)throw $th;
            Log::error('Error storing booking', [
                'exception' => $th,
                'user_id' => Auth::id(),
                'project_id' => $request->input('project_id'),
                'customer_id' => $request->input('customer_id'),
                'plot_id' => $request->input('plot_id'),
            ]);

            $safeMessage = 'Booking could not be saved. Check the selected plot, active project accounts and sale price; review the server error log if it persists.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $safeMessage, 'errors' => ['booking' => [$safeMessage]]], 422);
            }
            return back()->withErrors(['booking' => $safeMessage])->withInput();
        }

        return back();
    }

    private function postBookingSale(Booking $booking, Plot $plot, Lead $customer): void
    {
        $projectId = (int) $booking->project_id;
        $plotType = $this->plotTypePrefix((int) $booking->plot_type, (string) $plot->name);
        $priorSale=null;
        {
            $priorSale=Booking::withTrashed()->where('project_id',$projectId)->where('plot_id',$plot->id)
                ->where('id','<>',$booking->id)->where('cancel_status','1')->orderByDesc('cancel_posted_at')->orderByDesc('id')->lockForUpdate()->first();
            if($priorSale){
                abort_unless($priorSale->cancel_posted_at && !$priorSale->trashed(),409,'Historical cancellation requires reconciliation.');
                if($priorSale->lifecycle_status==='approved'){
                    app(\App\Services\Booking\FinalBookingRefund::class)->state($priorSale);
                }else{
                    $historical=app(\App\Services\Booking\HistoricalCancellation::class);
                    if($historical->genuineUnposted($priorSale))$priorSale=null;
                    else $historical->assertReconciled($priorSale);
                }
            }
        }
            // Update the plot status
            Plot::whereKey($plot->id)->where('project_id', $projectId)->update(['sold' => 1]);

            // Fetch plot and customer details
            $plotName = $plot->name;

            // Historical non-lifecycle sales retain their legacy source; approved drafts use only SV.
            $customerLedger = $booking->lifecycle_status==='approved' ? null : DB::transaction(function () use ($booking, $plotType, $plotName, $customer): CustomerLedger {
                $source = CustomerLedger::create([
                    'customer_id' => $booking->customer_id,
                    'transaction_type' => 'Bo',
                    'type_id' => get_new_typeID('Bo'),
                    'project_id' => $booking->project_id,
                    'plot_id' => $booking->plot_id,
                    ...FinancialAmountColumns::customerAmounts('Bo',$booking->total_price,0),
                    'description' => 'Booking for plot ' . $plotType . $plotName . ' booked by ' . trim($customer->first_name.' '.$customer->last_name) . ', sale value ' . bcadd((string)$booking->total_price,'0',2),
                    'date' => $booking->booking_date,
                    'is_approve' => 1,
                    'is_active' => 1,
                ]);
                app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                    (int) $booking->project_id, 'customer_ledger', (int) $source->id, 'BO',
                    \Illuminate\Support\Carbon::parse($booking->booking_date)->format('Y-m-d')
                );
                return $source;
            });

            // Create subhead accounting
            $subheadAccounting = SubheadAccounting::create([
                'name' => '(' . $plotType . $plotName . ') ' . $customer->first_name . ' ' . $customer->last_name,
                'is_active' => 1,
                'cnic' => $customer->nic_number ?? '00000',
                'phone' => $customer->phone_number ?? '00000',
                'create_by' => Auth::user()->id,
            ]);

            $receivableHead = app(\App\Services\Finance\FinancialAccountMapping::class)->head((int)$booking->project_id,'booking.receivable');
            $pivot = ProjectHeadSubhead::create([
                'project_id' => $booking->project_id,
                'head_accounting_id' => $receivableHead,
                'subhead_accounting_id' => $subheadAccounting->id,
                'plot_id' => $booking->plot_id,
                'customer_id' => $booking->customer_id,
            ]);



            $description='New Booking: Plot '.$plotType.$plotName.' booked by '.trim($customer->first_name.' '.$customer->last_name).', sale value '.bcadd((string)$booking->total_price,'0',2);
            $creditAccountId=app(\App\Services\Finance\FinancialAccountMapping::class)->bookingSale($projectId,(int)$booking->plot_type);
            $split=null;
            if($priorSale){
                $priorName=trim(optional($priorSale->customer)->first_name.' '.optional($priorSale->customer)->last_name);
                $description='Resale Booking: Plot '.$plotType.$plotName.', previous customer '.$priorName.', new customer '.trim($customer->first_name.' '.$customer->last_name).', sale value '.$booking->total_price;
                $profit=$priorSale->cancel_effect==='give_profit'?(string)$priorSale->cancel_adjustment_amount:'0';
                $split=\App\Services\Booking\ResaleAmounts::allocation((string)$priorSale->cancel_sale_amount,(string)$booking->total_price,$profit);
            }

            if($customerLedger && $split)$customerLedger->update(['description'=>$description]);

            $salesVoucher = $this->createSalesVoucher([
                'project_id' => (int) $booking->project_id,
                'reference' => 'BOOKING-' . $booking->id,
                'date' => $booking->booking_date,
                'description' => $description,
                'total_amount' => $split['journal_total'] ?? $booking->total_price,
                'source_type' => 'BOOKING',
                'source_id' => $booking->id,
            ]);

            // Create ledger entry
            $this->recordSalesVoucherEntry($salesVoucher, [
                'account_id' => $pivot->id,
                'reference' => $booking->id,
                'customer_ledger_id' => $customerLedger?->id,
                'debit'=>$booking->total_price,'credit'=>0,'legacy_debit_first'=>$booking->lifecycle_status==='approved',
                'date' => $booking->booking_date,
                'description' => $description,
                'update_by' => Auth::user()->id,
                'create_by' => Auth::user()->id,
                'status' => 0,
            ]);

            $legs=[$creditAccountId=>['0.00',$split['principal']??(string)$booking->total_price]];
            $customerProfitAccount=null;$resaleProfitAccount=null;
            if($split){
                if($split['customer_profit']!=='0.00'){
                    // Reverse the exact prior cancellation profit account, including historic
                    // configured Party Profit identities; no historical leg is rewritten.
                    $account=$customerProfitAccount=$this->priorCancellationProfitAccount($priorSale,$split['customer_profit']);
                    abort_if(isset($legs[$account])||$account===(int)$pivot->id,409,'Customer Profit account must differ from sale and customer.');
                    $legs[$account]=['0.00',$split['customer_profit']];
                }
                if($split['margin']!=='0.00'){
                    $account=$resaleProfitAccount=$this->bookingSystemAccount($projectId,'booking.resale_profit');
                    abort_if(isset($legs[$account])||$account===(int)$pivot->id,409,'Resale Profit/Loss account must differ from sale and customer.');
                    $legs[$account]=bccomp($split['margin'],'0',2)<0?[bcsub('0',$split['margin'],2),'0.00']:['0.00',$split['margin']];
                }
            }
            foreach($legs as $account=>[$debit,$credit]){
                $this->recordSalesVoucherEntry($salesVoucher,[
                    'account_id'=>$account,'reference'=>$booking->id,'customer_ledger_id'=>$account===$creditAccountId?$customerLedger?->id:null,
                    'debit'=>$debit,'credit'=>$credit,'legacy_debit_first'=>$booking->lifecycle_status==='approved',
                    'date'=>$booking->booking_date,'description'=>$description,
                    'update_by'=>Auth::id(),'create_by'=>Auth::id(),'status'=>0,
                ]);
            }
            if($split){
                \App\Models\BookingEditAudit::create([
                    'booking_id'=>$booking->id,'project_id'=>$projectId,'user_id'=>Auth::id(),
                    'operation'=>'resale_sale_split','new_values'=>['prior_booking_id'=>$priorSale->id,
                        'journal_id'=>$salesVoucher->id,'customer_account_id'=>$pivot->id,
                        'sales_account_id'=>$creditAccountId,'customer_profit_account_id'=>$customerProfitAccount,'resale_profit_account_id'=>$resaleProfitAccount,
                        'legs'=>$legs,'sale'=>(string)$booking->total_price]+$split,
                    'old_total'=>'0.00','new_total'=>$booking->total_price,'delta'=>$booking->total_price,'journal_voucher_id'=>$salesVoucher->id,
                ]);
            }
            if($booking->lifecycle_status==='approved'){
                $salesVoucher->forceFill(['status'=>'approved'])->save();
                $batch=app(\App\Services\Finance\PostingGateway::class)->postSalesVoucher($projectId,(int)$salesVoucher->id,'booking-sale-'.hash('sha256',$projectId.':'.$booking->id),(int)Auth::id());
                $resolved=app(\App\Services\Booking\BookingSalesAccountingResolver::class)->resolve($booking);
                abort_unless($resolved->isStructurallyValid() && $resolved->amountsConsistent,409,'Approved sale failed accounting reconciliation.');
                \App\Models\BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$projectId,'user_id'=>Auth::id(),
                    'operation'=>'final_sale_posted','new_values'=>['journal_id'=>$salesVoucher->id,'batch_id'=>$batch,'customer_source_id'=>$customerLedger?->id,'customer_account_id'=>$pivot->id,'prior_booking_id'=>$priorSale?->id,'prior_sale_amount'=>$priorSale?->total_price],
                    'old_total'=>'0.00','new_total'=>$booking->total_price,'delta'=>$booking->total_price,'journal_voucher_id'=>$salesVoucher->id]);
            }

    }

    public function finalReceipt(Request $request,int $id)
    {
        abort_unless(config('booking.lifecycle_enabled',false),404);
        $this->authorizeLifecycleProject($request);
        abort_unless($request->user()->can('read booking') && $request->user()->can('finance plot-receipt create'),403);
        $data=$request->validate(['amount'=>'required|numeric|gt:0|decimal:0,2|max:99999999.99',
            'date'=>'required|date_format:Y-m-d|before_or_equal:today','reason'=>'required|string|max:300','request_key'=>'required|uuid',
            'method'=>'required|in:cash,online,cheque','instrument_id'=>'nullable|required_if:method,online,cheque|integer|min:1']);
        try {
            $result=DB::transaction(function()use($id,$data,$request){
                $project=(int)getSelectedTown();
                DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
                $booking=Booking::lifecycleQuery()->where('project_id',$project)->lockForUpdate()->findOrFail($id);
                return app(\App\Services\Booking\FinalBookingReceipt::class)->post($booking,$data,(int)$request->user()->id);
            },3);
        }catch(\DomainException $e){return response()->json(['success'=>false,'message'=>$e->getMessage()],422);}
        return response()->json(['success'=>true,'message'=>'Installment receipt posted.']+$result);
    }

    public function bookingHistory(Request $request,int $id)
    {
        $this->authorizeLifecycleProject($request);
        abort_unless($request->user()->can('view booking report'),403);
        $project=(int)getSelectedTown();
        $booking=Booking::lifecycleQuery()->where('project_id',$project)->findOrFail($id);
        return response()->json(app(\App\Services\Booking\BookingHistoryReport::class)->detail($booking))
            ->header('Cache-Control','private, no-store');
    }

    public function finalPaymentState(Request $request,int $id)
    {
        // The cancellation preview is read-only for both historical and
        // lifecycle bookings even when new draft-sale workflows are disabled.
        $this->authorizeLifecycleProject($request);
        abort_unless($request->user()->can('read booking'),403);
        $booking=Booking::lifecycleQuery()->where('project_id',(int)getSelectedTown())->when(Schema::hasColumn('bookings','lifecycle_status'),fn($q)=>$q->where(function($s){$s->where('lifecycle_status','approved')->orWhereNull('lifecycle_status');}))->findOrFail($id);
        try{
            if($booking->lifecycle_status==='approved'||JournalVoucher::withTrashed()->where('project_id',$booking->project_id)->where('type','SV')->where('reference','BOOKING-'.$booking->id)->exists()){
                $paid=\App\Services\Booking\BookingCurrentSale::state($booking,true)['paid'];
            }else{
                $paid=app(\App\Services\Booking\BookingPaidAmountResolver::class)->resolve($booking,true);
            }
        }catch(\DomainException $e){
            abort(409,'Received payments require reconciliation before cancellation.');
        }
        return response()->json(['sale'=>(string)$booking->total_price,'paid'=>$paid['paid_to_date'],
            'outstanding'=>bcsub((string)$booking->total_price,$paid['paid_to_date'],2),
            'pending'=>count($paid['excluded_pending_ids']),'cancelled'=>(int)$booking->cancel_status===1,
            'version'=>Schema::hasTable('booking_edit_audits')?\App\Services\Booking\DraftLifecycle::editVersion($booking):null])->header('Cache-Control','private, no-store');
    }

    public function finalRefund(Request $request,int $id)
    {
        abort_unless(config('booking.lifecycle_enabled',false),404);
        $this->authorizeLifecycleProject($request);
        abort_unless($request->user()->can('read booking') && $request->user()->can('finance dr create') && $request->user()->can('approve booking draft'),403);
        $data=$request->validate(['amount'=>'required|numeric|gt:0|decimal:0,2|max:99999999.99',
            'date'=>'required|date_format:Y-m-d|before_or_equal:today','reason'=>'required|string|max:300','request_key'=>'required|uuid',
            'method'=>'required|in:cash,online,cheque','instrument_id'=>'nullable|required_if:method,online,cheque|integer|min:1']);
        try{
            $result=DB::transaction(function()use($id,$data,$request){
                $project=(int)getSelectedTown();
                DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
                $booking=Booking::lifecycleQuery()->where('project_id',$project)->lockForUpdate()->findOrFail($id);
                return app(\App\Services\Booking\FinalBookingRefund::class)->refund($booking,$data,(int)$request->user()->id);
            },3);
        }catch(\DomainException $e){return response()->json(['success'=>false,'message'=>$e->getMessage()],422);}
        return response()->json(['success'=>true,'message'=>'Refund posted.']+$result);
    }

    public function draftBankAttribution(Request $request,int $id)
    {
        abort_unless(config('booking.lifecycle_enabled',false),404);
        $this->authorizeLifecycleProject($request);
        abort_unless($request->user()->can('update booking') && $request->user()->can('finance cr create'),403);
        $data=$request->validate(['action'=>'required|in:link,release','method'=>'required|in:online,cheque','instrument_id'=>'required|integer|min:1','reason'=>'required|string|max:300']);
        DB::transaction(function()use($id,$data,$request){
            $project=(int)getSelectedTown();
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $booking=Booking::lifecycleQuery()->where('project_id',$project)->lockForUpdate()->findOrFail($id);
            \App\Services\Booking\PendingDraftInstrument::change($booking,$data,(int)$request->user()->id);
        },3);
        return response()->json(['success'=>true,'message'=>'Bank attribution updated.']);
    }

    public function draftDirectory(Request $request)
    {
        abort_unless(config('booking.lifecycle_enabled', false), 404);
        $this->authorizeLifecycleProject($request);
        $drafts = Booking::lifecycleQuery()->where('project_id', (int) getSelectedTown())
            ->whereIn('lifecycle_status', ['draft', 'submitted', 'returned', 'rejected'])
            ->with(['customer', 'plot'])->orderByDesc('id')->get();
        $project=(int)getSelectedTown();
        $dealerOptions=DB::table('dealers')->where('project_id',$project)->where('is_active',1)->orderBy('name')->get(['id','name']);
        $employeeOptions=DB::table('users')->where('project_id',$project)->whereNull('deleted_at')->orderBy('name')->get(['id','name']);
        $draftDealers=DB::table('booking_dealer_agreements')->whereIn('booking_id',$drafts->pluck('id'))->orderBy('id')->get()->groupBy('booking_id');
        $draftSchedules=\App\Models\BookingDetail::whereIn('booking_id',$drafts->pluck('id'))->orderBy('id')->get()->groupBy('booking_id');
        $refundBookings=Booking::lifecycleQuery()->where('project_id',$project)->where('lifecycle_status','approved')->where('cancel_status','1')->orderByDesc('id')->get();
        $draftHistory=\App\Models\BookingEditAudit::where('project_id',$project)->whereIn('booking_id',$drafts->pluck('id'))
            ->where('operation','lifecycle_transition')->orderByDesc('id')->get()->groupBy('booking_id');
        $reviewActors=DB::table('users')->whereIn('id',$draftHistory->flatten(1)->pluck('user_id')->unique())->pluck('name','id');
        $pendingByDraft=collect(\App\Services\Booking\PendingDraftInstrument::describeOpen($project))->groupBy('booking_id');
        $pendingCandidates=['online'=>[],'cheque'=>[]];
        if(auth()->user()->can('update booking') && auth()->user()->can('finance cr create')
            && $drafts->contains(fn($draft)=>in_array($draft->lifecycle_status,['draft','returned'],true))){
            foreach(['online','cheque'] as $method)
                $pendingCandidates[$method]=\App\Services\Booking\PendingDraftInstrument::candidates($project,$method);
        }
        $draftAdvanceHistory=\App\Models\BookingEditAudit::where('project_id',$project)->whereIn('booking_id',$drafts->pluck('id'))
            ->whereIn('operation',['draft_receipt','draft_refund'])->orderByDesc('id')->get()->groupBy('booking_id');
        $draftReviewBalances=[];
        foreach($drafts as $draft){
            try {
                $draftReviewBalances[$draft->id]=['amount'=>app(\App\Services\Booking\DraftAdvance::class)->balance($draft),'error'=>null];
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException | \DomainException $e) {
                $draftReviewBalances[$draft->id]=['amount'=>null,'error'=>'Advance accounting requires reconciliation before approval or cancellation.'];
            }
        }
        $refundStates=[];$refundHistory=collect();
        if(auth()->user()->can('approve booking draft') && auth()->user()->can('finance dr create')){
            $refundHistory=\App\Models\BookingEditAudit::where('project_id',$project)->whereIn('booking_id',$refundBookings->pluck('id'))
                ->where('operation','final_refund')->orderByDesc('id')->get()->groupBy('booking_id');
            foreach($refundBookings as $refund){
                try {$refundStates[$refund->id]=app(\App\Services\Booking\FinalBookingRefund::class)->state($refund);}
                catch(\Symfony\Component\HttpKernel\Exception\HttpException | \DomainException | \Illuminate\Validation\ValidationException $e){
                    $refundStates[$refund->id]=null;
                }
            }
        }
        return view('admin.booking.drafts', compact('drafts','dealerOptions','employeeOptions','draftDealers','draftSchedules','refundBookings','draftHistory','reviewActors','pendingByDraft','draftReviewBalances','draftAdvanceHistory','pendingCandidates','refundStates','refundHistory'));
    }

    private function authorizeLifecycleProject(Request $request): void
    {
        $user=$request->user();
        $project=(int)getSelectedTown();
        abort_unless($user && $user->can('read booking') && $project>0
            && ($user->hasRole('superadmin') || (int)$user->project_id===$project),403);
        abort_unless(Project::whereKey($project)->where('is_active',1)->exists(),403);
    }

    public function draftTransition(Request $request, int $id)
    {
        abort_unless(config('booking.lifecycle_enabled', false), 404);
        $this->authorizeLifecycleProject($request);
        $data = $request->validate(['action' => 'required|in:submit,approve,return,reject,cancel', 'reason' => 'nullable|string|max:1000', 'expected_version' => 'required|string|size:64']);
        $review = in_array($data['action'], ['approve', 'return', 'reject'], true);
        abort_unless($request->user()->can($review ? 'approve booking draft' : ($data['action'] === 'cancel' ? 'delete booking' : 'create booking')), 403);
        try {
        $result = DB::transaction(function () use ($id, $data, $request): array {
            $project = (int) getSelectedTown();
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $candidate = Booking::lifecycleQuery()->where('project_id', $project)->whereNotNull('lifecycle_status')->findOrFail($id);
            $plot = Plot::query()->where('project_id', $project)->whereKey($candidate->plot_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::lifecycleQuery()->where('project_id', $project)->lockForUpdate()->findOrFail($id);
            abort_unless((int) $booking->plot_id === (int) $plot->id, 409);
            \App\Services\Booking\DraftLifecycle::assertReviewVersion($booking, $data['expected_version']);
            if(in_array($data['action'],['approve','cancel'],true)){
                abort_if(\App\Services\Booking\PendingDraftInstrument::open($project,$booking->id)!==[],409,'Resolve attributed pending bank instruments before approval or cancellation.');
                $advance=app(\App\Services\Booking\DraftAdvance::class)->balance($booking);
                abort_if($data['action']==='cancel' && bccomp($advance,'0',2)>0,409,'Refund remaining advance before cancellation.');
            }
            app(\App\Services\Booking\DraftLifecycle::class)->transition($booking, $plot, $data['action'], $data['reason'] ?? null, (int) $request->user()->id,
                function () use ($booking, $plot, $project): void {
                    $customer = Lead::query()->where('project_id', $project)->where('is_active', 1)->lockForUpdate()->findOrFail($booking->customer_id);
                    $this->postBookingSale($booking, $plot, $customer);
                    app(\App\Services\Booking\DraftAdvance::class)->settle($booking,(int)Auth::id());
                });
            return ['status'=>$booking->lifecycle_status,'final_booking_number'=>$booking->final_booking_number];
        });
        } catch (\DomainException $e) {
            return response()->json(['success'=>false,'message'=>$e->getMessage()],422);
        }
        if ($request->expectsJson()) return response()->json(['success'=>true,'message'=>$result['status']==='approved'?'Booking approved: '.$result['final_booking_number']:'Booking status updated.']+$result);
        return redirect()->route('booking.drafts');
    }

    public function draftAdvance(Request $request, int $id)
    {
        abort_unless(config('booking.lifecycle_enabled', false),404);
        $this->authorizeLifecycleProject($request);
        $data=$request->validate(['kind'=>'required|in:receipt,refund','amount'=>'required|numeric|gt:0|decimal:0,2|max:99999999.99',
            'date'=>'required|date_format:Y-m-d|before_or_equal:today','reason'=>'required|string|max:300','request_key'=>'required|uuid',
            'method'=>'nullable|in:cash,online,cheque','instrument_id'=>'nullable|required_if:method,online,cheque|integer|min:1']);
        abort_unless($request->user()->can('read booking') && $request->user()->can($data['kind']==='receipt'?'finance cr create':'finance dr create'),403);
        try {
        $result=DB::transaction(function()use($id,$data,$request){
            $project=(int)getSelectedTown();
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $candidate=Booking::lifecycleQuery()->where('project_id',$project)->findOrFail($id);
            $plot=Plot::where('project_id',$project)->whereKey($candidate->plot_id)->lockForUpdate()->firstOrFail();
            $booking=Booking::lifecycleQuery()->where('project_id',$project)->lockForUpdate()->findOrFail($id);
            abort_unless((int)$booking->plot_id===(int)$plot->id && !$plot->sold,409);
            $holds=$plot->holdPlots()->lockForUpdate()->get();
            abort_unless($holds->count()===1 && (int)$holds->first()->booking_id===(int)$booking->id,409);
            return app(\App\Services\Booking\DraftAdvance::class)->movement($booking,$data,(int)$request->user()->id);
        },3);
        } catch (\DomainException $e) {
            return response()->json(['success'=>false,'message'=>$e->getMessage()],422);
        }
        return response()->json(['success'=>true,'message'=>'Advance transaction recorded.']+$result);
    }

    public function updateDraft(Request $request, int $id)
    {
        abort_unless(config('booking.lifecycle_enabled', false), 404);
        $this->authorizeLifecycleProject($request);
        abort_unless($request->user()->can('update booking'), 403);
        $data = $request->validate([
            'expected_version' => 'required|string|size:64',
            'reason' => 'required|string|max:1000',
            'buyer_edit' => 'nullable|boolean',
            'buyer' => 'nullable|array',
            'agreement' => 'nullable|array',
            'project_id' => 'prohibited', 'plot_id' => 'prohibited', 'customer_id' => 'prohibited',
            'total_price' => 'prohibited', 'plot_rate' => 'nullable|numeric|gt:0|decimal:0,2|max:99999999.99',
            'replace_pricing'=>'nullable|boolean','discount_type'=>'nullable|in:fixed,percentage',
            'discount_value'=>'nullable|numeric|min:0|decimal:0,2|max:99999999.99',
            'discount_percentage'=>'nullable|numeric|min:0|max:100|decimal:0,4','discount_reason'=>'nullable|string|max:1000',
            'other_charges'=>'nullable|numeric|min:0|decimal:0,2|max:99999999.99','other_charges_reason'=>'nullable|string|max:1000',
            'replace_dealers'=>'nullable|boolean','dealers'=>'nullable|array|max:20',
            'replace_schedule'=>'nullable|boolean','schedule_version'=>'nullable|string|size:64',
            'payment_schedule' => 'nullable|array', 'crm_sync' => 'prohibited',
        ]);
        DB::transaction(function () use ($id, $data, $request): void {
            $project = (int) getSelectedTown();
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $candidate = Booking::lifecycleQuery()->where('project_id', $project)->findOrFail($id);
            $plot = Plot::query()->where('project_id', $project)->whereKey($candidate->plot_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::lifecycleQuery()->where('project_id', $project)->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($booking->lifecycle_status, ['draft','returned'], true), 409, 'Only editable drafts may be corrected.');
            abort_unless((int)$booking->plot_id === (int)$plot->id && !$plot->sold && $plot->is_active, 409);
            $holds = $plot->holdPlots()->lockForUpdate()->get();
            abort_unless($holds->count() === 1 && (int)$holds->first()->booking_id === (int)$booking->id, 409, 'Booking hold ownership changed.');
            abort_unless(hash_equals(\App\Services\Booking\DraftLifecycle::editVersion($booking), $data['expected_version']), 409, 'Draft changed. Refresh and review.');
            $lead = Lead::query()->where('project_id', $project)->where('is_active', 1)->lockForUpdate()->findOrFail($booking->customer_id);
            $oldTotal = (string)$booking->total_price;
            if(!empty($data['replace_schedule'])){
                abort_unless(hash_equals(\App\Services\Booking\IntegratedPaymentSchedule::version($booking),$data['schedule_version']??''),409,'Schedule changed. Refresh and review.');
            }
            if(empty($data['replace_dealers']))unset($data['dealers']);
            $snapshot=function()use($booking){
                return ['booking'=>$booking->getAttributes(),
                    'dealers'=>DB::table('booking_dealer_agreements')->where('booking_id',$booking->id)->orderBy('id')->get()->toArray(),
                    'schedule'=>\App\Models\BookingDetail::where('booking_id',$booking->id)->orderBy('id')->get()->toArray()];
            };
            $oldValues = $snapshot();
            app(\App\Services\Booking\DraftCorrection::class)->apply($booking, $data, $request->user());
            app(\App\Services\Booking\BookingAgreementFields::class)->capture($booking, $lead, $data, $request->user(), false);
            $crmAudit=\App\Models\BookingEditAudit::create([
                'booking_id'=>$booking->id,'project_id'=>$project,'user_id'=>$request->user()->id,
                'operation'=>'draft_correction','reason'=>$data['reason'],
                'old_values'=>$oldValues,
                'new_values'=>$snapshot(),
                'old_total'=>$oldTotal,'new_total'=>$booking->total_price,'delta'=>bcsub((string)$booking->total_price,$oldTotal,2),
            ]);
            app(\App\Services\Booking\DealerCrmActivity::class)->booking((int)$booking->project_id,(int)$booking->id,(int)$crmAudit->id,'draft corrected',(int)$request->user()->id);
        });
        return response()->json(['success'=>true,'message'=>'Draft corrected.']);
    }

    private function pvMoneyToDecimal2cancel($value): string
    {
        $raw = str_replace(',', '', (string) ($value ?? '0'));
        $raw = trim($raw);
        $raw = preg_replace('/[^0-9.]/', '', $raw);

        if ($raw === '' || $raw === '.')
            return '0.00';
        if (strpos($raw, '.') === false)
            return $raw . '.00';

        [$a, $b] = array_pad(explode('.', $raw, 2), 2, '0');
        $b = substr($b . '00', 0, 2);

        return ($a === '' ? '0' : $a) . '.' . $b;
    }

    private function nextTypeId(string $type): int
    {
        $last = (int) (getLastLedgerIdByType($type) ?? 0);
        return $last + 1;
    }
    /** Reverse existing historical reclassification postings only; new sales
     * post one already-balanced BOOKING voucher and never create this source. */
    private function reverseLifecycleResaleAllocation(Booking $booking): void
    {
        $project=(int)$booking->project_id;
        $audits=\App\Models\BookingEditAudit::where('project_id',$project)->where('booking_id',$booking->id)->where('operation','resale_allocation')->get();
        if($audits->isEmpty()){
            abort_if(JournalVoucher::where('project_id',$project)->where('reference','RESALE-ALLOCATION-'.$booking->id)->exists(),409,'Resale allocation audit missing.');
            return;
        }
        abort_unless($audits->count()===1,409,'Ambiguous resale allocation.');
        $v=$audits->first()->new_values;
        $batch=DB::table('finance_posting_batches')->where('project_id',$project)->where('id',$v['batch_id'])->first();
        abort_unless($batch && DB::table('finance_posting_journal_sources')->where('posting_batch_id',$batch->id)->where('journal_voucher_id',$v['journal_id'])->exists()
            && !DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batch->id)->exists(),409,'Resale posting custody changed.');
        \App\Services\Finance\PostedVoucherLedgerGate::assertLinked($project,(int)$batch->id);
        $lines=DB::table('finance_posting_lines')->where('posting_batch_id',$batch->id)->where('is_active',1)->get();
        abort_unless($lines->count()===count($v['legs']) && $lines->pluck('project_head_subhead_id')->unique()->count()===$lines->count(),409,'Resale legs changed.');
        $voucher=$this->createSalesVoucher(['project_id'=>$project,'reference'=>'RESALE-REVERSAL-'.$booking->id,'date'=>now()->toDateString(),
            'description'=>'Reverse resale profit reclassification','total_amount'=>$v['difference']]);
        abort_if($voucher->details()->exists(),409,'Resale reversal already exists.');
        foreach($lines as $line){
            $expected=$v['legs'][$line->project_head_subhead_id]??null;
            abort_unless($expected && bccomp((string)$line->debit,$expected[0],2)===0 && bccomp((string)$line->credit,$expected[1],2)===0,409,'Resale amounts changed.');
            $this->recordSalesVoucherEntry($voucher,['account_id'=>$line->project_head_subhead_id,'reference'=>$booking->id,
                'debit'=>$line->credit,'credit'=>$line->debit,'legacy_debit_first'=>true,'date'=>now()->toDateString(),'description'=>'Reverse resale allocation']);
        }
        $voucher->forceFill(['status'=>'approved'])->save();
        $reversal=app(\App\Services\Finance\PostingGateway::class)->postSalesVoucher($project,(int)$voucher->id,
            'booking-resale-reverse-'.hash('sha256',$project.':'.$booking->id),(int)Auth::id());
        \App\Models\BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$project,'user_id'=>Auth::id(),
            'operation'=>'resale_allocation_reversed','new_values'=>['original_batch_id'=>$batch->id,'batch_id'=>$reversal,'journal_id'=>$voucher->id],
            'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00','journal_voucher_id'=>$voucher->id]);
    }

    /** The prior cancellation itself owns the historical profit-account identity. */
    private function priorCancellationProfitAccount(Booking $prior,string $profit): int
    {
        if($prior->lifecycle_status==='approved'){
            $audit=\App\Models\BookingEditAudit::where('project_id',$prior->project_id)->where('booking_id',$prior->id)
                ->where('operation','final_cancellation')->sole();
            $v=$audit->new_values;
            abort_unless($v['effect']==='give_profit' && bccomp($v['adjustment'],$profit,2)===0 && !empty($v['adjustment_account_id']),409,'Prior cancellation profit evidence missing.');
            return (int)$v['adjustment_account_id'];
        }
        $journal=JournalVoucher::where('project_id',$prior->project_id)->where('type','SV')
            ->where('reference','like','CANCEL-'.$prior->id.'-%')->sole();
        $matches=$journal->details()->where('description','like','%Profit Debit%')->get();
        abort_unless($matches->count()===1,409,'Historical customer profit account requires reconciliation.');
        $detail=$matches->first();
        abort_unless(ProjectHeadSubhead::availableForPosting()->where('project_id',$prior->project_id)->whereKey($detail->account_id)->whereNull('customer_id')->whereNull('plot_id')->exists(),409,'Historical Customer Profit account unavailable.');
        return (int)$detail->account_id;
    }


    public function show(Request $request)
    {
        $data_list = Plot::where(['id' => $request->id])->first();


        return response()->json([
            'status' => Response::HTTP_OK,
            'message' => 'Data Project by id',
            'data' => $data_list
        ], Response::HTTP_OK);
    }


    public function edit(Plot $plot)
    {
        //
    }


    public function update(Request $request)
    {
        foreach (['party_fee','customer_profit_value','expected_received_amount','expected_customer_profit','shift_amount','refund_amount','plot_rate','total_price','park_facing','carner_price','discount_value','other_charges'] as $field) {
            if ($request->filled($field)) $request->merge([$field=>str_replace(',','',(string)$request->input($field))]);
        }
        $validator = Validator::make($request->all(), [
            'project_id' => 'required|exists:projects,id',
            'customer_id' => 'required|exists:leads,id',
            'plot_id' => 'required|string',
            'plot_type' => 'required',
            'plot_size' => 'required',
            'plot_rate' => ['required','regex:/^\d{1,10}(?:\.\d{1,2})?$/D','numeric','gt:0'],
            'total_price' => ['required','regex:/^\d{1,10}(?:\.\d{1,2})?$/D','numeric','gt:0'],
            'park_facing' => ['nullable','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'carner_price' => ['nullable','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'discount_value' => ['nullable','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'discount_type'=>'nullable|in:fixed,percentage',
            'discount_percentage'=>'nullable|numeric|decimal:0,4|min:0|max:100',
            'discount_reason'=>'nullable|string|max:1000',
            'other_charges'=>['nullable','regex:/^\d{1,8}(?:\.\d{1,2})?$/D'],
            'other_charges_reason'=>'nullable|string|max:1000',
            'is_corner'=>'nullable|boolean',
            'is_park'=>'nullable|boolean',
            'broker_id'=>'nullable|integer|min:1',
            'customer_profit_method'=>'nullable|in:none,fixed,percentage',
            'customer_profit_value'=>['nullable','required_if:customer_profit_method,fixed,percentage','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'expected_received_amount'=>['nullable','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'expected_customer_profit'=>['nullable','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'booking_date' => 'required|date',
            'status' => 'required|string',
            'expected_updated_at' => 'present|nullable|string',
            'expected_project_id' => 'required|integer',
            'expected_customer_id' => 'required|integer',
            'expected_plot_id' => 'required|integer',
            'expected_plot_type' => 'required|integer',
            'expected_plot_size' => 'required|string',
            'expected_plot_rate' => 'required',
            'expected_is_park' => 'required|integer',
            'expected_park_facing' => 'required',
            'expected_is_corner' => 'required|integer',
            'expected_carner_price' => 'required',
            'expected_dicount_value' => 'required',
            'expected_total_price' => 'required',
            'expected_booking_date' => 'required|date',
            'expected_status' => 'required|string',
            'expected_broker_id' => 'present|nullable|integer',
            'party' => 'nullable|in:old,new',
            'party_fee' => ['nullable','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'transfer_mode' => 'nullable|in:refund,shift,mixed',
            'shift_amount' => ['nullable','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'refund_amount' => ['nullable','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'refund_method' => 'nullable|required_if:transfer_mode,refund,mixed|in:cash,bank,cheque',
            'refund_due_date' => 'nullable|required_if:transfer_mode,refund,mixed|date|after_or_equal:booking_date',
            'fee_method' => 'nullable|in:cash,bank,cheque,on_account',
            'affidavit_number' => 'nullable|required_if:transfer_mode,shift,mixed|string|max:100',
            'affidavit_date' => 'nullable|required_if:transfer_mode,shift,mixed|date|before_or_equal:booking_date',
            'affidavit_scan' => 'nullable|required_if:transfer_mode,shift,mixed|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'original_slips_received' => 'accepted_if:transfer_mode,shift,mixed',
            'extra_charge_policy' => 'nullable|required_with:transfer_mode|in:clear,shift',
            'transfer_note' => 'nullable|string|max:3000',
            'reference' => 'nullable|string|max:255',
            'details' => 'nullable|string|max:3000',

        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please review file transfer details.', 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $userId = Auth::id();
        // Money (sanitize)
        $newTotalPrice = $this->sanitizeMoney($request->input('total_price'));
        $newPlotRate = $this->sanitizeMoney($request->input('plot_rate'));
        $affidavitPath = null;
        try {
            DB::transaction(function () use ($request, $userId, $newTotalPrice, $newPlotRate, &$affidavitPath) {
                if (empty($request->id)) {
                    throw new \RuntimeException('Transfer update requires an existing booking record.');
                }
                DB::table('projects')->where('id',(int)getSelectedTown())->lockForUpdate()->firstOrFail();
                $existingBooking = Booking::query()
                    ->where('id', $request->id)
                    ->where('project_id', getSelectedTown())
                    ->where('cancel_status', '0')
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->validateFileTransferSnapshot($request, $existingBooking);
                $this->validateFileTransferImmutableFields($request, $existingBooking);
                $oldProjectId = (int) $existingBooking->project_id;
                $oldCustomerId = (int) $existingBooking->customer_id;
                $oldPlotId = (int) $existingBooking->plot_id;
                $newCustomerId = (int) $request->input('customer_id');
                $newBrokerId = $request->filled('broker_id') ? (int)$request->input('broker_id') : null;
                $oldBrokerId = $existingBooking->broker_id === null ? null : (int)$existingBooking->broker_id;
                if ($newBrokerId !== null && $newBrokerId !== $oldBrokerId
                    && !app(\App\Services\Booking\BookingBrokerOptions::class)->valid($oldProjectId,$newBrokerId)) {
                    throw ValidationException::withMessages(['broker_id'=>'Select an active dealer from the current project; this field cannot be changed during File Transfer to a foreign or inactive dealer.']);
                }
                if ($newCustomerId === $oldCustomerId) {
                    throw ValidationException::withMessages(['customer_id'=>'Select a different new customer.']);
                }
                if (!Lead::where('project_id', $oldProjectId)->whereKey($newCustomerId)
                    ->when($oldCustomerId!==$newCustomerId && Schema::hasColumn('leads','type'),fn($q)=>$q->bookingBuyers())
                    ->when($oldCustomerId!==$newCustomerId && Schema::hasColumn('leads','is_active'),fn($q)=>$q->where('is_active',1))->exists()) {
                    throw ValidationException::withMessages(['customer_id' => 'Select a customer from the current project.']);
                }
                $isTransfer = $oldCustomerId !== $newCustomerId;
                $oldAccountId=$this->fileTransferOldAccountId($existingBooking);
                $settlementEnabled = \App\Services\Booking\TransferSettlementStore::available();
                $transferReceipts = [];
                if ($settlementEnabled) {
                    if (!$isTransfer || !$request->filled('transfer_mode')) {
                        throw ValidationException::withMessages(['transfer_mode'=>'Select a new customer and a transfer settlement method.']);
                    }
                    if ($request->filled('party_fee') && bccomp((string)$request->input('party_fee'),'0',2)>0 && !$request->filled('fee_method')) {
                        throw ValidationException::withMessages(['fee_method'=>'Select how the transfer fee will be paid.']);
                    }
                    $transferReceipts = app(\App\Services\Booking\BookingTransferSettlement::class)->sourceReceipts($existingBooking);
                    if ($request->hasFile('affidavit_scan')) {
                        $affidavitPath = $request->file('affidavit_scan')->store('private/booking-transfer/'.$oldProjectId, 'local');
                        if (!$affidavitPath) throw ValidationException::withMessages(['affidavit_scan'=>'Affidavit could not be stored.']);
                    }
                }
                if (bccomp((string)($request->input('party_fee') ?: '0'),'0',2)>0
                    && (!$isTransfer || !$request->filled('party'))) {
                    throw ValidationException::withMessages(['party_fee'=>'A transfer fee requires a new customer and an old/new party payer.']);
                }

                $transferDate = Carbon::parse($request->input('booking_date'))->format('Y-m-d');
                // The print preview may be stale or manipulated. Derive profit only
                // from the server's verified, immutable receipt evidence under the same lock.
                $profitMethod = $request->input('customer_profit_method') ?: 'none';
                $received = $settlementEnabled ? collect($transferReceipts)->reduce(
                    fn($total,$receipt) => bcadd($total,(string)$receipt['amount'],2),'0.00'
                ) : null;
                $profit = \App\Services\Booking\BookingTransferFinancialTerms::profit(
                    $profitMethod, (string)($request->input('customer_profit_value') ?: '0'), $received
                );
                if(($request->filled('expected_received_amount') && ($received===null || bccomp($received,(string)$request->input('expected_received_amount'),2)!==0))
                    || ($request->filled('expected_customer_profit') && bccomp($profit,(string)$request->input('expected_customer_profit'),2)!==0)){
                    throw ValidationException::withMessages(['customer_profit_value'=>'Verified receipts or customer profit changed after this quote. Reopen File Transfer and review the updated figures.']);
                }
                // Recompute from locked size + submitted sale terms and verify exact paisa.
                // Existing historical records with older pricing data fail closed on a mismatched new quote.
                $oldAgreement=$existingBooking->agreement_details??[];
                $oldBuyerSnapshot=$existingBooking->buyer_snapshot??null;
                $other=bcadd((string)($request->input('other_charges')?:'0'),'0',2);
                $oldOther=bcadd((string)($oldAgreement['other_charges']['amount']??'0'),'0',2);
                $otherReason=trim((string)$request->input('other_charges_reason',''));
                if(bccomp($other,$oldOther,2)!==0){
                    abort_unless(auth()->user()->can('update booking price'),403,'Additional property charges require booking price permission.');
                }
                if(bccomp($other,'0',2)>0 && $otherReason==='')throw ValidationException::withMessages(['other_charges_reason'=>'Specify additional property charges.']);
                try {
                    $calculator=app(\App\Services\Booking\BookingPriceCalculator::class);
                    $gross=$calculator->calculate((string)$existingBooking->plot_size,$newPlotRate,
                        $request->input('is_park',0),$request->input('park_facing')?:'0',
                        $request->input('is_corner',0),$request->input('carner_price')?:'0','0',$other);
                    $discountAmount=bcadd((string)($request->input('discount_value')?:'0'),'0',2);
                    $discountType=$request->input('discount_type')?:'fixed';
                    if($discountType==='percentage'){
                        $discountAmount=$calculator->roundMoneyHalfUp(bcdiv(bcmul($gross->grossAmount,(string)($request->input('discount_percentage')?:'0'),6),'100',6));
                    }
                    $discountReason=trim((string)$request->input('discount_reason',''));
                    $changedDiscount=bccomp($discountAmount,(string)$existingBooking->dicount_value,2)!==0
                        || $discountType!==($oldAgreement['pricing_discount']['type']??'fixed');
                    if($changedDiscount && (bccomp($discountAmount,'0',2)>0 || bccomp((string)$existingBooking->dicount_value,'0',2)>0)){
                        abort_unless(auth()->user()->can('update booking price'),403,'Discount changes require booking price permission.');
                    }
                    if(bccomp($discountAmount,'0',2)>0&&$discountReason==='')throw ValidationException::withMessages(['discount_reason'=>'Enter the approved discount reason.']);
                    $price=$calculator->calculate((string)$existingBooking->plot_size,$newPlotRate,
                        $request->input('is_park',0),$request->input('park_facing')?:'0',
                        $request->input('is_corner',0),$request->input('carner_price')?:'0',$discountAmount,$other);
                } catch (\InvalidArgumentException $exception) {
                    throw ValidationException::withMessages(['total_price'=>'Review the plot rate, charges and total sale value.']);
                }
                if (bccomp($price->totalPrice,$newTotalPrice,2)!==0) {
                    throw ValidationException::withMessages(['total_price'=>'The sale value does not match the plot rate, charges and discount. Refresh and review.']);
                }

                // 1) Upsert booking
                $booking = Booking::updateOrCreate(
                    ['id' => $request->id],
                    [
                        'project_id' => $existingBooking->project_id,
                        'customer_id' => $request->input('customer_id'),
                        'plot_id' => $existingBooking->plot_id,
                        'plot_type' => $existingBooking->plot_type,
                        'plot_size' => $existingBooking->plot_size,
                        'plot_rate' => $newPlotRate,
                        'is_corner' => $request->input('is_corner') ?? 0,
                        'is_park' => $request->input('is_park') ?? 0,
                        'park_facing' => $price->parkCharge,
                        'carner_price' => $price->cornerCharge,
                        'dicount_value' => $price->discount,
                        'total_price' => $price->totalPrice,
                        'broker_id' => $newBrokerId,
                        'booking_date' => $existingBooking->booking_date,
                        'status' => $existingBooking->status,
                        'user_id' => $userId,
                    ]
                );

                // 2) Mark plot sold
                Plot::where('project_id',$oldProjectId)->whereKey($booking->plot_id)->update(['sold' => 1]);

                // 3) Load plot name + customer
                $plotName = Plot::where('project_id',$oldProjectId)->whereKey($booking->plot_id)->value('name');
                if (!$plotName) {
                    throw new \Exception('Plot not found for booking.');
                }
                $plotType = $this->plotTypePrefix((int) $booking->plot_type, $plotName);

                $customer = Lead::where('project_id',$oldProjectId)->findOrFail($booking->customer_id);
                if(Schema::hasColumn('bookings','buyer_snapshot'))$booking->buyer_snapshot=\App\Services\Booking\BookingAgreementFields::snapshot($customer);
                if(Schema::hasColumn('bookings','agreement_details')){
                    $agreement=$oldAgreement;
                    $agreement['other_charges']=['amount'=>$other,'reason'=>$otherReason];
                    $agreement['pricing_discount']=['type'=>$discountType,'percentage'=>$request->input('discount_percentage'),
                        'amount'=>$price->discount,'reason'=>$discountReason,'approved_by'=>$changedDiscount?$userId:($oldAgreement['pricing_discount']['approved_by']??null),
                        'gross'=>$price->grossAmount,'effective_rate'=>bcadd(bcadd(bcdiv($price->totalPrice,$price->plotSize,4),'0.005',4),'0',2)];
                    $booking->agreement_details=$agreement;
                }
                if($booking->isDirty())$booking->save();

                // 4) Ensure NEW customer pivot exists (for ledger mapping)
                $this->ensureCustomerAccountPivot(
                    (int) $booking->project_id,
                    app(\App\Services\Finance\FinancialAccountMapping::class)->head((int)$booking->project_id,'booking.receivable'),
                    $booking->plot_id,
                    (int) $booking->customer_id,
                    '(' . $plotType . $plotName . ') ' . trim($customer->first_name . ' ' . $customer->last_name),
                    $customer->nic_number ?? '00000',
                    $customer->phone_number ?? '00000',
                    $userId
                );

                // 5) If it is transfer, do transfer postings (principal + profit + fee)
                if ($isTransfer) {
                    if (!$existingBooking) {
                        throw new \Exception('Transfer update requires an existing booking record (old amount not found).');
                    }

                    $oldAmount = $this->sanitizeMoney($existingBooking->total_price);
                    $newAmount = $this->sanitizeMoney($booking->total_price);
                    if (bccomp($oldAmount, '0.00', 2) !== 1) {
                        throw new \Exception('Old booking amount is invalid for transfer.');
                    }

                    $oldLead = Lead::find($oldCustomerId);
                    $oldCustomerName = trim((optional($oldLead)->first_name ?? '') . ' ' . (optional($oldLead)->last_name ?? ''));
                    $newCustomerName = trim($customer->first_name . ' ' . $customer->last_name);
                    // Preserve the first legacy reference, but never append a new transfer to an earlier voucher.
                    $transferReference = 'TRANSFER-' . $booking->id;
                    if (JournalVoucher::withTrashed()->where('project_id', $booking->project_id)
                        ->where('type', 'SV')->where('reference', $transferReference)->exists()) {
                        $transferReference .= '-' . (string) \Illuminate\Support\Str::uuid();
                    }
                    $salesVoucher = $this->createSalesVoucher([
                        'project_id' => (int) $booking->project_id,
                        'reference' => $transferReference,
                        'date' => $transferDate,
                        'description' => 'File Transfer: Plot ' . $plotType . $plotName . ' transferred from ' . ($oldCustomerName ?: 'Old Customer') . ' to ' . ($newCustomerName ?: 'New Customer')
                            . ' | Sale value Rs. '.$newAmount . ($settlementEnabled ? ' | '.($booking->final_booking_number ?? ('Booking #'.$booking->id)).' | '.strtoupper((string)$request->input('transfer_mode')) : ''),
                        'total_amount' => $newAmount,
                        'source_type' => 'TRANSFER',
                        'source_id' => $booking->id,
                    ]);

                    $this->postFileTransferEntries(
                        $booking,
                        $oldCustomerId,
                        $oldAmount,
                        $newAmount,
                        $plotType,
                        $plotName,
                        $request,
                        $userId,
                        $salesVoucher,
                        $transferDate,
                        $profit,
                        $profitMethod,
                        $received,
                        $oldAccountId
                    );
                    $this->attechCustomerToOldProjectSale($oldProjectId, $oldCustomerId, $oldPlotId, $salesVoucher);
                    if ($settlementEnabled) {
                        app(\App\Services\Booking\BookingTransferSettlement::class)->settle(
                            $booking, $oldCustomerId, $salesVoucher, $request, $transferReceipts, $userId, $affidavitPath,
                            ['previous_sale_value'=>$oldAmount,'new_sale_value'=>$newAmount,'customer_profit_method'=>$profitMethod,
                                'customer_profit_value'=>(string)($request->input('customer_profit_value')?:'0'),
                                'customer_profit_amount'=>$profit,'received_amount'=>$received,
                                'file_transfer_fee'=>(string)($request->input('party_fee')?:'0'),'fee_payer'=>$request->input('party'),
                                'old_broker_id'=>$oldBrokerId,'new_broker_id'=>$newBrokerId,'previous_buyer_snapshot'=>$oldBuyerSnapshot,
                                'reference'=>$request->input('reference'),'details'=>$request->input('details'),
                                'previous_pricing'=>array_intersect_key($oldAgreement,array_flip(['other_charges','pricing_discount'])),'new_pricing'=>$price->toArray()]
                        );
                    }
                }
            });
            session(['last_submit_date' => $request->booking_date]);
            Alert::success('Notification', 'Data updated successfully')->toToast()->toHtml();
        } catch (ValidationException $exception) {
            if ($affidavitPath) \Illuminate\Support\Facades\Storage::disk('local')->delete($affidavitPath);
            throw $exception;
        } catch (\Throwable $th) {
            if ($affidavitPath) \Illuminate\Support\Facades\Storage::disk('local')->delete($affidavitPath);
            if ($th instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) throw $th;
            Log::error('Booking update failed', [
                'booking_id' => $request->id ?? null,
                'project_id' => $request->project_id ?? null,
                'plot_id' => $request->plot_id ?? null,
                'customer_id' => $request->customer_id ?? null,
                'error' => $th->getMessage(),
            ]);
            if ($request->expectsJson()) {
                return response()->json(['message' => 'File transfer could not be completed. The changes were not saved.'], 422);
            }
            Alert::error('Notification', 'Something went wrong. Please try again.')->toToast()->toHtml();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'File transfer completed successfully.']);
        }
        return back();
    }

    public function transferSettlements()
    {
        $project=(int)getSelectedTown();
        $rows=\App\Services\Booking\TransferSettlementStore::forProject($project)->sortByDesc('id')->values();
        $leadIds=$rows->pluck('old_customer_id')->merge($rows->pluck('new_customer_id'))->unique();
        $leads=Lead::where('project_id',$project)->whereIn('id',$leadIds)->get(['id','first_name','last_name'])->keyBy('id');
        foreach($rows as $row){
            $old=$leads->get($row->old_customer_id);$new=$leads->get($row->new_customer_id);
            $row->old_first=$old?->first_name??'';$row->old_last=$old?->last_name??'';
            $row->new_first=$new?->first_name??'';$row->new_last=$new?->last_name??'';
        }
        $balances=app(\App\Services\Finance\CanonicalAccountBalances::class)->totals($project,$rows->pluck('old_account_id')->all(),now()->toDateString());
        foreach($rows as $row){
            $amount=$balances[$row->old_account_id] ?? ['debit'=>0,'credit'=>0];
            $row->refund_pending=\App\Services\Finance\CanonicalAccountBalances::money(min(
                \App\Services\Finance\CanonicalLedgerProjection::cents($row->refund_amount),max(0,$amount['credit']-$amount['debit'])));
        }
        return view('admin.booking.transfer_settlements',['title'=>'File Transfer Settlements','rows'=>$rows]);
    }

    public function transferSettlementPrint(int $id)
    {
        $project=(int)getSelectedTown();
        $row=\App\Services\Booking\TransferSettlementStore::find($project,$id);
        abort_unless($row,404);
        $booking=Booking::withTrashed()->where('project_id',$project)->whereKey($row->booking_id)->firstOrFail();
        $old=Lead::where('project_id',$project)->whereKey($row->old_customer_id)->firstOrFail();
        $new=Lead::where('project_id',$project)->whereKey($row->new_customer_id)->firstOrFail();
        return view('admin.booking.transfer_settlement_print',compact('row','booking','old','new'));
    }

    public function transferAffidavit(int $id)
    {
        $path=\App\Services\Booking\TransferSettlementStore::find((int)getSelectedTown(),$id)?->affidavit_path;
        abort_unless($path && \Illuminate\Support\Facades\Storage::disk('local')->exists($path),404);
        return \Illuminate\Support\Facades\Storage::disk('local')->download($path);
    }

    private function validateFileTransferSnapshot(Request $request, Booking $booking): void
    {
        $expectedVersion = $request->input('expected_updated_at');
        $expectedVersion = $expectedVersion === null || $expectedVersion === '' ? null : (string) $expectedVersion;
        $actualVersion = $booking->updated_at?->format('Y-m-d H:i:s.u');
        $matches = $actualVersion === null
            ? $expectedVersion === null
            : $expectedVersion !== null && hash_equals($actualVersion, $expectedVersion);

        foreach (['project_id', 'customer_id', 'plot_id', 'plot_type', 'is_park', 'is_corner'] as $field) {
            $matches = $matches && (int) $request->input('expected_' . $field) === (int) $booking->{$field};
        }

        foreach (['plot_rate', 'park_facing', 'carner_price', 'dicount_value', 'total_price'] as $field) {
            $matches = $matches && bccomp(
                $this->sanitizeMoney($request->input('expected_' . $field)),
                $this->sanitizeMoney($booking->{$field}),
                2
            ) === 0;
        }

        $expectedBrokerId = $request->filled('expected_broker_id') ? (int) $request->input('expected_broker_id') : null;
        $actualBrokerId = $booking->broker_id === null ? null : (int) $booking->broker_id;
        $matches = $matches
            && trim((string) $request->input('expected_plot_size')) === trim((string) $booking->plot_size)
            && Carbon::parse($request->input('expected_booking_date'))->format('Y-m-d H:i:s') === Carbon::parse($booking->booking_date)->format('Y-m-d H:i:s')
            && trim((string) $request->input('expected_status')) === trim((string) $booking->status)
            && $expectedBrokerId === $actualBrokerId;

        if (!$matches) {
            throw ValidationException::withMessages([
                'booking' => 'This booking was changed after you opened the File Transfer page. Refresh and review the latest booking before continuing.',
            ]);
        }
    }

    private function validateFileTransferImmutableFields(Request $request, Booking $booking): void
    {
        $submitted = [
            'project_id' => (int) $request->input('project_id'),
            'plot_id' => (int) $request->input('plot_id'),
            'plot_type' => (int) $request->input('plot_type'),
            'plot_size' => trim((string) $request->input('plot_size')),
            'is_park'=>(int)$request->input('is_park',0),
            'is_corner'=>(int)$request->input('is_corner',0),
            'status' => trim((string) $request->input('status')),
        ];
        $persisted = [
            'project_id' => (int) $booking->project_id,
            'plot_id' => (int) $booking->plot_id,
            'plot_type' => (int) $booking->plot_type,
            'plot_size' => trim((string) $booking->plot_size),
            'is_park'=>(int)$booking->is_park,
            'is_corner'=>(int)$booking->is_corner,
            'status' => trim((string) $booking->status),
        ];

        foreach ($persisted as $field => $value) {
            if ($submitted[$field] !== $value) {
                throw ValidationException::withMessages([
                    $field => 'This booking field cannot be changed during File Transfer.',
                ]);
            }
        }
    }

    private function sanitizeMoney($value): string
    {
        if ($value === null)
            return '0';
        return str_replace(',', '', (string) $value);
    }

    private function effectiveProjectChargeRates(int $projectId, string $date): ?array
    {
        return \App\Services\Booking\ProjectPropertyChargeRates::resolve($projectId,$date);
    }

    private function effectivePlotRate(int $projectId, Plot $plot, string $date): ?string
    {
        $project=Schema::hasColumn('projects','booking_sale_rates')?Project::find($projectId):null;
        return \App\Services\Booking\InventoryBookingPricing::defaultRate($plot,$project?->booking_sale_rates);
    }

    private function createSalesVoucher(array $payload): JournalVoucher
    {
        $projectId = (int) ($payload['project_id'] ?? getSelectedTown());
        $sourceType = strtoupper((string) ($payload['source_type'] ?? 'SOURCE'));
        $sourceId = (string) ($payload['source_id'] ?? '');
        $reference = trim((string) ($payload['reference'] ?? ($sourceType . '-' . $sourceId)));

        if ($projectId <= 0 || $reference === '') {
            throw new \InvalidArgumentException('Project ID and reference are required for sales voucher creation.');
        }

        $existingVoucher = JournalVoucher::where('project_id', $projectId)
            ->where('type', 'SV')
            ->where('reference', $reference)
            ->first();

        if ($existingVoucher) {
            return $existingVoucher;
        }

        $date = !empty($payload['date'])
            ? Carbon::parse($payload['date'])->format('Y-m-d')
            : now()->format('Y-m-d');
        $description = trim((string) ($payload['description'] ?? 'Sales Voucher'));

        return DB::transaction(function () use ($projectId, $reference, $date, $description, $payload): JournalVoucher {
            $voucher = JournalVoucher::create([
                'voucher_number' => app(\App\Services\Finance\ProjectVoucherAllocator::class)
                    ->nextSalesVoucher($projectId),
                'type' => 'SV',
                'reference' => $reference,
                'date' => $date,
                'description' => $description,
                'total_debit' => $this->pvMoneyToDecimal2($payload['total_amount'] ?? 0),
                'total_credit' => $this->pvMoneyToDecimal2($payload['total_amount'] ?? 0),
                'project_id' => $projectId,
                'created_by' => Auth::id(),
                'status' => 'pending',
            ]);

            app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                $projectId, 'journal_voucher', (int) $voucher->id, 'SV', $date
            );

            return $voucher;
        });
    }

    private function addSalesVoucherDetail(JournalVoucher $voucher, array $payload): JournalVoucherDetail
    {
        $detail = JournalVoucherDetail::firstOrCreate([
            'journal_voucher_id' => $voucher->id,
            'account_id' => $payload['account_id'],
            'debit' => $this->pvMoneyToDecimal2($payload['detail_debit']),
            'credit' => $this->pvMoneyToDecimal2($payload['detail_credit']),
            'description' => trim((string) ($payload['description'] ?? 'Sales Voucher')),
        ]);

        $this->syncSalesVoucherTotals($voucher);

        return $detail;
    }

    private function createSalesVoucherLedger(JournalVoucher $voucher, JournalVoucherDetail $detail, array $payload): Ledger
    {
        return Ledger::firstOrCreate([
            'journal_voucher_detail_id' => $detail->id,
        ], [
            'type' => 'SV',
            'type_id' => $voucher->id,
            'voucher_number' => $voucher->voucher_number,
            'project_head_subheads_id' => $payload['account_id'],
            'reference' => $payload['reference'],
            ...FinancialAmountColumns::amounts('ledgers',$payload['legacy_debit_first'],$this->pvMoneyToDecimal2($payload['debit']),$this->pvMoneyToDecimal2($payload['credit'])),
            'detail' => trim((string) ($payload['description'] ?? 'Sales Voucher')),
            'date' => $payload['date'],
            'customer_ledger_id' => $payload['customer_ledger_id'] ?? null,
            'is_active' => $payload['is_active'] ?? 1,
            'create_by' => $payload['create_by'] ?? Auth::id(),
            'update_by' => $payload['update_by'] ?? Auth::id(),
            'status' => $payload['status'] ?? 0,
        ]);
    }

    private function recordSalesVoucherEntry(JournalVoucher $voucher, array $payload): void
    {
        // Preserve historic untyped journal detail layout until physical conversion.
        $canonical=FinancialAmountColumns::columns('ledgers',true)['debit']==='debit';
        $detailDebitFirst=$canonical||$payload['legacy_debit_first'];
        $payload['detail_debit']=$detailDebitFirst?$payload['debit']:$payload['credit'];
        $payload['detail_credit']=$detailDebitFirst?$payload['credit']:$payload['debit'];
        $detail = $this->addSalesVoucherDetail($voucher, $payload);
        $this->createSalesVoucherLedger($voucher, $detail, $payload);
    }

    private function syncSalesVoucherTotals(JournalVoucher $voucher): void
    {
        $voucher->forceFill([
            'total_debit' => $this->pvMoneyToDecimal2($voucher->details()->sum('debit')),
            'total_credit' => $this->pvMoneyToDecimal2($voucher->details()->sum('credit')),
        ])->save();
    }

    private function plotTypePrefix(int $plotType, string $plotName = ''): string
    {
        return \App\Support\PlotLabel::prefix($plotType, $plotName);
    }

    /**
     * Concurrency-safe incremental type_id per ledger type (CP/CR)
     */
    private function nextLedgerTypeId(string $type): int
    {
        $max = Ledger::where('type', $type)->lockForUpdate()->max('type_id');
        return ((int) $max) + 1;
    }

    /**
     * Finds/creates a system subhead (by name) and returns ProjectHeadSubhead->id for that project+head.
     * For File Transfer Fee we allow auto-create.
     * For Party Profit we do NOT auto-create (since you said it was added already).
     */
    private function attechCustomerToOldProjectSale(int $projectId, int $customerId, int $plotId, JournalVoucher $transfer): int
    {
        $headId = \App\Services\Booking\BookingSalesAccounts::oldBuyerHead($projectId);

        $receivableHead = app(\App\Services\Finance\FinancialAccountMapping::class)->head($projectId,'booking.receivable');
        $ids=$transfer->details()->where('description','like','Old Party Credit  - %')->pluck('account_id');
        $matches = ProjectHeadSubhead::whereIn('id',$ids)->where('project_id',$projectId)->where('plot_id',$plotId)
            ->where('customer_id',$customerId)->where('head_accounting_id',$receivableHead)->lockForUpdate()->get();
        if ($matches->count() !== 1) throw new \DomainException('TRANSFER_CUSTOMER_ACCOUNT_AMBIGUOUS');
        $phs = $matches->first();
        $phs->update(['head_accounting_id'=>$headId]);

        return (int) $phs->id;
    }
    private function bookingSystemAccount(int $projectId, string $key): int
    {
        return app(\App\Services\Finance\FinancialAccountMapping::class)->resolve($projectId,$key);
    }

    /**
     * Keep settlement/reversal tied to the original sale's account, even after
     * a project separates residential and commercial mappings. Old records
     * without an identifiable sale voucher retain the historical mapping only.
     */
    private function totalSaleAccountId(Booking $booking): int
    {
        $project = (int) $booking->project_id;
        $vouchers = JournalVoucher::query()->where('project_id',$project)
            ->where('type','SV')->where('reference','BOOKING-'.$booking->id)->get();
        if ($vouchers->isNotEmpty()) {
            abort_unless($vouchers->count() === 1,409,'Original sales voucher is ambiguous; reconciliation required.');
            $split=Schema::hasTable('booking_edit_audits')?\App\Models\BookingEditAudit::where('project_id',$project)->where('booking_id',$booking->id)
                ->where('operation','resale_sale_split')->get():collect();
            if($split->isNotEmpty()){
                abort_unless($split->count()===1 && (int)$split->first()->new_values['journal_id']===(int)$vouchers->first()->id,409,'Original resale sale evidence is ambiguous.');
                $id=(int)$split->first()->new_values['sales_account_id'];
                abort_unless(ProjectHeadSubhead::where('project_id',$project)->whereKey($id)->whereNull('plot_id')->whereNull('customer_id')->exists()
                    && $vouchers->first()->details()->where('account_id',$id)->exists(),409,'Original sales account requires reconciliation.');
                return $id;
            }
            $ids = $vouchers->first()->details()->pluck('account_id');
            $accounts = ProjectHeadSubhead::query()->where('project_id',$project)
                ->whereIn('id',$ids)->whereNull('plot_id')->whereNull('customer_id')->get();
            abort_unless($accounts->count() === 1,409,'Original sales account is ambiguous; reconciliation required.');
            return (int) $accounts->first()->id;
        }
        // Compatibility with historical non-lifecycle sales only.
        abort_if($booking->lifecycle_status === 'approved',409,'Original sales voucher was not found; reconciliation required.');
        return app(\App\Services\Finance\FinancialAccountMapping::class)->bookingSale($project,(int)$booking->plot_type);
    }

    /**
     * Ensures customer subhead + pivot exists (same as before).
     */
    private function ensureCustomerAccountPivot(
        int $projectId,
        int $headAccountingId,
        $plotId,
        int $customerId,
        string $subheadName,
        string $cnic,
        string $phone,
        int $userId
    ): ProjectHeadSubhead {
        $extraMapping=app(\App\Services\Finance\FinancialAccountMapping::class)->values($projectId)['extra_charge.receivable'] ?? null;
        $extraAnchor=$extraMapping ? ProjectHeadSubhead::where('project_id',$projectId)->find($extraMapping) : null;
        $existing = ProjectHeadSubhead::where('project_id', $projectId)
            ->when($extraAnchor && (int)$extraAnchor->head_accounting_id===$headAccountingId,
                fn($q)=>$q->where('subhead_accounting_id','!=',$extraAnchor->subhead_accounting_id))
            ->where('head_accounting_id', $headAccountingId)
            ->where('plot_id', $plotId)
            ->where('customer_id', $customerId)
            ->first();

        if ($existing && !ProjectHeadSubhead::availableForPosting()->whereKey($existing->id)->exists()) {
            throw new \DomainException('BOOKING_CUSTOMER_ACCOUNT_INACTIVE');
        }
        if ($existing)
            return $existing;

        if (!HeadAccounting::whereKey($headAccountingId)->where('is_active', 1)->exists()) {
            throw new \DomainException('BOOKING_HEAD_ACCOUNT_INACTIVE');
        }

        $subheadAccounting = SubheadAccounting::create([
            'name' => $subheadName,
            'is_active' => 1,
            'cnic' => $cnic,
            'phone' => $phone,
            'create_by' => $userId,
        ]);

        return ProjectHeadSubhead::create([
            'project_id' => $projectId,
            'head_accounting_id' => $headAccountingId,
            'subhead_accounting_id' => $subheadAccounting->id,
            'plot_id' => $plotId,
            'customer_id' => $customerId,
        ]);
    }
    /** Resolve the actual prior owner's posting pivot while the original
     * booking still identifies them; never create a new account for transfer
     * credit if the old ledger is missing or ambiguous. */
    private function fileTransferOldAccountId(Booking $booking): int
    {
        $project=(int)$booking->project_id;
        $head=app(\App\Services\Finance\FinancialAccountMapping::class)->head($project,'booking.receivable');
        $history=\App\Services\Booking\BookingTransferRecoveryHistory::forCurrentOwner($booking);
        $id=null;
        if($history){
            $periods=$history['periods'];$last=end($periods);
            $id=(int)$last['new_account_id'];
        }elseif($booking->lifecycle_status==='approved'){
            $sale=app(\App\Services\Booking\BookingSalesAccountingResolver::class)->resolve($booking);
            if(!$sale->isStructurallyValid()||!$sale->amountsConsistent)
                throw ValidationException::withMessages(['customer_id'=>'Original sales posting requires reconciliation before transfer.']);
            $id=(int)$sale->data['customer_pivot_id'];
        }
        $extra=app(\App\Services\Finance\FinancialAccountMapping::class)->values($project)['extra_charge.receivable']??null;
        $extraAnchor=$extra?ProjectHeadSubhead::where('project_id',$project)->find($extra):null;
        $rows=ProjectHeadSubhead::availableForPosting()->where('project_id',$project)->where('head_accounting_id',$head)
            ->where('plot_id',$booking->plot_id)->where('customer_id',$booking->customer_id)
            ->when($extraAnchor && (int)$extraAnchor->head_accounting_id===$head,fn($q)=>$q->where('subhead_accounting_id','!=',$extraAnchor->subhead_accounting_id))
            ->when($id!==null,fn($q)=>$q->whereKey($id))->lockForUpdate()->get();
        if($rows->count()!==1) throw ValidationException::withMessages(['customer_id'=>'The previous customer ledger is missing or ambiguous; reconcile the existing account before transfer.']);
        return (int)$rows->first()->id;
    }

    private function fileTransferIncomeAccount(int $project,string $key): int
    {
        $id=app(\App\Services\Finance\FinancialAccountMapping::class)->resolve($project,$key);
        // The mapping is the authoritative role. Where the project has the
        // standard income category, ensure the configured subhead actually
        // belongs to that category rather than an asset/payable head.
        if(Schema::hasTable('account_types')&&Schema::hasTable('project_head_account_types')){
            $category=\App\Services\Finance\DefaultChartOfAccountsService::defaultCode('category','SALES & OTHER INCOME');
            $incomeTypes=DB::table('account_types')->where(function($q)use($category){
                $q->where('name','SALES & OTHER INCOME');
                if(Schema::hasColumn('account_types','default_code'))$q->orWhere('default_code',$category);
            })->pluck('id');
            if($incomeTypes->isNotEmpty()){
                $head=ProjectHeadSubhead::where('project_id',$project)->whereKey($id)->value('head_accounting_id');
                $type=DB::table('project_head_account_types')->where('project_id',$project)->where('head_accounting_id',$head)->value('account_type_id')
                    ?? DB::table('head_accountings')->where('id',$head)->value('acct_type');
                abort_unless($incomeTypes->contains((int)$type),409,'File Transfer Fee and Resale Profit/Loss mappings must belong to Sales & Other Income. Review Financial Account Mapping.');
            }
        }
        return $id;
    }

    /**
     * Exactly one SV for the transfer. The old/new principal keeps its source
     * identity for recovery history; fee and owner profit are explicit legs on
     * the same voucher, never separate cash/refund documents.
     */
    private function postFileTransferEntries(
        Booking $booking,
        int $oldCustomerId,
        string $oldAmount,
        string $newAmount,
        string $plotType,
        string $plotName,
        Request $request,
        int $userId,
        JournalVoucher $salesVoucher,
        string $transferDate,
        string $profit,
        string $profitMethod,
        ?string $received,
        int $oldAccountId
    ): void {
        $project=(int)$booking->project_id;
        $mapping=app(\App\Services\Finance\FinancialAccountMapping::class);
        $sales=$this->totalSaleAccountId($booking);
        $margin=bcsub(bcsub($newAmount,$oldAmount,2),$profit,2);
        $profitAccount=bccomp($profit,'0',2)>0
            ? \App\Services\Booking\BookingSalesAccounts::customerProfit($project,(int)$booking->plot_type) : null;
        $marginAccount=bccomp($margin,'0',2)!==0 ? $this->fileTransferIncomeAccount($project,'booking.resale_profit') : null;
        $oldLead=Lead::where('project_id',$project)->findOrFail($oldCustomerId);
        $newLead=Lead::where('project_id',$project)->findOrFail((int)$booking->customer_id);
        $oldName=trim($oldLead->first_name.' '.$oldLead->last_name);
        $newName=trim($newLead->first_name.' '.$newLead->last_name);
        $context="File Transfer: Plot {$plotType}{$plotName}, {$oldName} → {$newName}, sale value Rs. {$newAmount}";
        $receiptHead=$mapping->head($project,'booking.receivable');
        $oldCustomerPivot=ProjectHeadSubhead::availableForPosting()->where('project_id',$project)->whereKey($oldAccountId)->lockForUpdate()->firstOrFail();
        $newCustomerPivot=$this->ensureCustomerAccountPivot(
            $project,$receiptHead,$booking->plot_id,(int)$booking->customer_id,
            "({$plotType}{$plotName}) {$newName}",$newLead->nic_number??'00000',$newLead->phone_number??'00000',$userId
        );
        $leg=function(int $account,string $description,string $debit,string $credit,?int $source=null)use($booking,$salesVoucher,$transferDate,$userId):void{
            if((bccomp($debit,'0',2)>0)===(bccomp($credit,'0',2)>0))throw new \DomainException('INVALID_TRANSFER_LEG');
            $this->recordSalesVoucherEntry($salesVoucher,[
                'account_id'=>$account,'reference'=>$booking->id,'customer_ledger_id'=>$source,
                'debit'=>$debit,'credit'=>$credit,'legacy_debit_first'=>false,'date'=>$transferDate,
                'description'=>$description,'update_by'=>$userId,'create_by'=>$userId,'status'=>0,
            ]);
        };
        $partySource=function(int $customer,string $debit,string $credit,string $description,string $type='Bo')use($booking,$project,$transferDate,$request):int{
            $data=[
                'customer_id'=>$customer,'transaction_type'=>$type,'type_id'=>get_new_typeID($type),
                'project_id'=>$project,'plot_id'=>$booking->plot_id,
                ...FinancialAmountColumns::amounts('customer_ledger',false,$debit,$credit),
                'description'=>$description,'date'=>$transferDate,'is_approve'=>$type==='Bo'?1:0,'is_active'=>1,
            ];
            if($type==='CP') $data+=['reference'=>$request->input('reference'),'payment_type'=>$request->input('payment_type')??'1',
                't_number'=>null,'bank_id'=>null,'passing_date'=>$request->input('passing_date')];
            $source=CustomerLedger::create($data);
            app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                $project,'customer_ledger',(int)$source->id,$type==='Bo'?'BO':'CP',$transferDate
            );
            return (int)$source->id;
        };

        // Sales reverses and rebooks the same previous sale value. Profit
        // granted to the customer is separately debited/credited and clears.
        $leg($sales,"{$context} | Sales debit",$oldAmount,'0');
        if($profitAccount){
            $method=$profitMethod==='percentage'
                ? " ({$request->input('customer_profit_value')}% of Rs. {$received})" : ' (fixed amount)';
            $leg($profitAccount,"{$context} | Customer Profit debit{$method}",$profit,'0');
        }
        $source=$partySource($oldCustomerId,'0',$oldAmount,"Plot Transfer Principal Credit | {$context}");
        // Existing immutable source-recovery readers rely on these prefixes.
        $leg((int)$oldCustomerPivot->id,"Old Party Credit  - {$context}",'0',$oldAmount,$source);
        if($profitAccount){
            $source=$partySource($oldCustomerId,'0',$profit,"Plot Transfer Profit Credit | {$context}");
            $leg((int)$oldCustomerPivot->id,"Old Party Credit (Profit) - {$context}{$method}",'0',$profit,$source);
        }
        $source=$partySource((int)$booking->customer_id,$newAmount,'0',"Plot Transfer Payment | {$context}");
        $leg((int)$newCustomerPivot->id,"New Party Payment OUT - {$context}",$newAmount,'0',$source);
        $leg($sales,"{$context} | Sales credit",'0',$oldAmount);
        if($profitAccount) $leg($profitAccount,"{$context} | Customer Profit credit{$method}",'0',$profit);
        if($marginAccount){
            if(bccomp($margin,'0',2)>0) $leg($marginAccount,"{$context} | Resale Profit",'0',$margin);
            else $leg($marginAccount,"{$context} | Resale Loss",bcsub('0',$margin,2),'0');
        }
        $partyFee=$this->sanitizeMoney($request->input('party_fee'));
        if(bccomp($partyFee,'0',2)>0){
            $old=$request->input('party')==='old';
            $payer=$old?$oldCustomerId:(int)$booking->customer_id;
            $account=$old?(int)$oldCustomerPivot->id:(int)$newCustomerPivot->id;
            $source=$partySource($payer,$partyFee,'0',"File Transfer Fee | {$context}",'CP');
            $leg($account,"File Transfer Fee OUT - {$context} | Debit (".($old?'previous':'new')." customer)",$partyFee,'0',$source);
            $feeAccount=$this->fileTransferIncomeAccount($project,'booking.transfer_fee');
            $leg($feeAccount,"{$context} | File Transfer Fee Income",'0',$partyFee);
        }

        // Guard account aliasing (a misconfigured mapping can otherwise make
        // the voucher look balanced while corrupting the account classification).
        $systemAccounts=array_filter([$sales,$profitAccount,$marginAccount,$feeAccount??null]);
        if(count($systemAccounts)!==count(array_unique($systemAccounts))
           || in_array((int)$oldCustomerPivot->id,$systemAccounts,true)
           || in_array((int)$newCustomerPivot->id,$systemAccounts,true)) {
            throw new \DomainException('TRANSFER_SYSTEM_ACCOUNT_MAPPING_CONFLICT');
        }
        $salesVoucher->refresh();
        if(bccomp((string)$salesVoucher->total_debit,(string)$salesVoucher->total_credit,2)!==0
            || bccomp((string)$salesVoucher->total_debit,'0',2)<=0)throw new \DomainException('TRANSFER_VOUCHER_UNBALANCED');
    }

    //         }
    //         DB::commit();

    //         Alert::success('Notification', 'Data updated successfully')->toToast()->toHtml();
    //     } catch (\Throwable $th) {
    //         DB::rollback();
    //         Log::error('Error storing booking: ' . $th->getMessage());
    //         Alert::error('Notification', 'An error occurred: ' . $th->getMessage())->toToast()->toHtml();
    //     }

    //     return back();
    // }


    public function destroy(Request $request)
    {
        $data = [
            'is_active' => "0",
            'delete_reason' => $request->delete_reason,
        ];
        DB::beginTransaction();
        try {
            $selectedProjectId = getSelectedTown();
            $expectsJson = $request->expectsJson() || $request->ajax();

            $ledger = CustomerLedger::where('id', $request->id)
                ->where('project_id', $selectedProjectId)
                ->where('transaction_type', 'PPR')
                ->lockForUpdate()
                ->firstOrFail();

            $bookingVoucher = BookingVoucher::where('customer_ledger_id', $ledger->id)
                ->where('project_id', $selectedProjectId)
                ->lockForUpdate()
                ->first();

            $postedToLedger = (!is_null(optional($bookingVoucher)->ledger_id))
                || Ledger::where('customer_ledger_id', $ledger->id)
                    ->where('type', 'PPR')
                    ->lockForUpdate()
                    ->exists();

            if ($postedToLedger) {
                // Cash PPR has an exact triple relation. Authorized Delete
                // archives that one source/ledger/BookingVoucher set without
                // a customer-facing reversal transaction.
                if ((int)$ledger->payment_type===1
                    && (Auth::user()->hasRole('super-admin')
                        || Auth::user()->hasRole('superadmin')
                        || Auth::user()->can('direct-update')
                        || Auth::user()->can('finance ppr delete'))) {
                    try {
                        app(\App\Services\Finance\BookingReceiptCashEditor::class)
                            ->delete((int)$selectedProjectId,(int)$ledger->id);
                        DB::commit();
                        if ($expectsJson) {
                            return response()->json([
                                'status'=>'success',
                                'message'=>'Receipt removed from active balances; original IDs and evidence retained.',
                                'id'=>(int)$ledger->id,
                            ]);
                        }
                        return back()->with('success',
                            'Receipt removed from active balances; source, booking and ledger history retained.');
                    } catch (\DomainException $e) {
                        DB::rollBack();
                        return $expectsJson
                            ? response()->json(['status'=>'error','message'=>$e->getMessage()],409)
                            : back()->withErrors(['voucher'=>$e->getMessage()]);
                    }
                }
                DB::rollBack();

                if ($expectsJson) {
                    return response()->json([
                        'status' => 'error',
                        'error_key' => 'voucher_posted_to_ledger',
                        'message' => 'Cannot delete this received-payment voucher because it has already been posted to the ledger.'
                    ], 422);
                }

                Alert::warning(
                    'Cannot Delete',
                    'Cannot delete this received-payment voucher because it has already been posted to the ledger.'
                )->toToast()->toHtml();

                return back();
            }

            if (Auth::user()->hasRole('super-admin') || Auth::user()->can('direct-update')) {
                $ledger->forceFill($data)->save();
                if ($bookingVoucher) {
                    $bookingVoucher->forceFill($data)->save();
                }
                DB::commit();

                if ($expectsJson) {
                    return response()->json([
                        'status' => 'success',
                        'message' => 'Voucher deleted successfully.',
                        'id' => $ledger->id,
                    ]);
                }

                Alert::success('Notification', 'Voucher <b>' . $ledger->detail . '</b> deleted successfully.')
                    ->toToast()->toHtml();
                return back();
            }

            PendingUpdate::create([
                'table_name' => 'customer_ledger',
                'record_id' => $ledger->id,
                'old_values' => json_encode($ledger->toArray()),
                'new_values' => json_encode($data),
                'status' => 'pending',
                'submitted_by' => Auth::id(),
            ]);
            DB::commit();

            if ($expectsJson) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Delete request submitted for approval.',
                    'id' => $ledger->id,
                ]);
            }

            Alert::info('Notification', 'Delete request for <b>' . $ledger->detail . '</b> is pending admin approval.')
                ->toToast()->toHtml();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $th) {
            DB::rollBack();

            if (($request->expectsJson() || $request->ajax())) {
                return response()->json([
                    'status' => 'error',
                    'error_key' => 'not_found',
                    'message' => 'Received-payment voucher not found for the selected project.'
                ], 404);
            }

            Alert::error('Notification', 'Received-payment voucher not found for the selected project.')
                ->toToast()->toHtml();
        } catch (\Throwable $th) {
            DB::rollback();

            if (($request->expectsJson() || $request->ajax())) {
                return response()->json([
                    'status' => 'error',
                    'error_key' => 'delete_failed',
                    'message' => 'Failed to delete voucher: ' . $th->getMessage(),
                ], 500);
            }

            Alert::error('Notification', 'Data <b>' . $ledger->name . '</b> failed to delete: ' . $th->getMessage())->toToast()->toHtml();
        }
        return back();
    }

    public function approve(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'is_approve' => ['required', 'integer', 'in:0,1'],
        ]);
        $projectId = (int) getSelectedTown();
        abort_if($projectId < 1, 403, 'Select a project.');
        if (\App\Services\Finance\FinanceWorkflowAccess::selected()) {
            \App\Services\Finance\FinanceWorkflowAccess::authorize($projectId);
            abort_unless((int) $data['is_approve'] === 1, 409, 'Posted vouchers require reversal.');
            $posting = $request->validate([
                'request_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/D'],
                'posting_lines' => ['required', 'array', 'min:2', 'max:100'],
                'posting_lines.*.account_id' => ['required', 'integer', 'min:1'],
                'posting_lines.*.debit' => ['required', 'regex:/^\d{1,9}(?:\.[0-9]{1,2})?$/D'],
                'posting_lines.*.credit' => ['required', 'regex:/^\d{1,9}(?:\.[0-9]{1,2})?$/D'],
            ]);
            // Existing posted EC/PPR/CR sources are immutable: make the
            // reason explicit before invoking the authoritative V2 writer.
            abort_if(Ledger::query()->where('customer_ledger_id',(int)$data['id'])->exists(),
                409,'This voucher already has ledger entries. Approval cannot be repeated; use the authorized reversal workflow.');
            try {
                (new \App\Services\Finance\CustomerApprovalWorkflow())->approveAndPost(
                    $projectId, (int) $data['id'], $posting['request_key'], $posting['posting_lines'], (int) Auth::id()
                );
            } catch (\DomainException $e) {
                abort(409, 'Voucher approval rejected to protect accounting history.');
            }
            return $request->expectsJson()
                ? response()->json(['status' => 'success', 'message' => 'Voucher approved and posted.'])
                : back()->with('success', 'Voucher approved and posted.');
        }
        // A typed/claim-backed source may already be posted without any
        // legacy ledgers. Never turn it into an unposted voucher merely by
        // changing is_approve in the standard ERP approval dialog.
        if (\App\Services\Finance\FinanceWorkflowAccess::normalErpMode()
            && \Illuminate\Support\Facades\Schema::hasTable('finance_posting_cash_sources')
            && DB::table('finance_posting_cash_sources as typed')
                ->join('customer_ledger as source', 'source.id', '=', 'typed.customer_ledger_id')
                ->where('typed.customer_ledger_id', (int) $data['id'])
                ->where('source.project_id', $projectId)->exists()) {
            abort_unless((int) $data['is_approve'] === 1, 409,
                'This voucher has already been posted. Use its reversal workflow instead of unapproving.');
            return $request->expectsJson()
                ? response()->json(['status' => 'success', 'message' => 'Voucher already approved and posted.'])
                : back()->with('success', 'Voucher already approved and posted.');
        }
        try {
            DB::transaction(function () use ($data, $projectId): void {
                $source = CustomerLedger::query()->whereKey($data['id'])
                    ->where('project_id', $projectId)->lockForUpdate()->firstOrFail();
                if ((int) $data['is_approve'] === 0 && Ledger::query()
                    ->where('customer_ledger_id', $source->id)->exists()) {
                    throw new DomainException('POSTED_APPROVAL_IMMUTABLE');
                }
                $source->update(['is_approve' => (int) $data['is_approve']]);
            });
        } catch (DomainException $e) {
            abort(409, 'Posted vouchers require reversal.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            abort(404);
        } catch (\Throwable $th) {
            report($th);
            return back()->withErrors(['voucher' => 'Voucher approval could not be saved.']);
        }
        return $request->expectsJson()
            ? response()->json(['status' => 'success', 'message' => 'Voucher approval saved.'])
            : back()->with('success', 'Voucher approval saved.');
    }

    public function getCustomers(Request $request)
    {
        // Retrieve project ID from the AJAX request
        $projectId = $request->input('project_id');

        // Query the database to get customers associated with the project
        $customers = Lead::where('project_id', $projectId)->bookingBuyers()->get();

        // Return customers as JSON response
        return response()->json($customers);
    }
    public function getCustomersbyPlot_old(Request $request)
    {
        // Retrieve project ID from the AJAX request
        $projectId = $request->input('project_id');

        // Query the database to get customers associated with the project
        $customers = Lead::join('bookings', 'leads.id', '=', 'bookings.customer_id')->when(\Illuminate\Support\Facades\Schema::hasColumn('bookings','lifecycle_status'), fn ($q) => $q->where(fn ($s) => $s->whereNull('bookings.lifecycle_status')->orWhere('bookings.lifecycle_status','approved')))->where('leads.project_id', $projectId)
            ->select('leads.*') // Select all columns from the leads table
            ->get();


        // Return customers as JSON response
        return response()->json($customers);
    }

    public function getCustomersbyPlot(Request $request)
    {
        $projectId = (int) getSelectedTown();

        // Query the database to get unique customers associated with the project
        $customers = Lead::join('bookings', 'leads.id', '=', 'bookings.customer_id')->when(\Illuminate\Support\Facades\Schema::hasColumn('bookings','lifecycle_status'), fn ($q) => $q->where(fn ($s) => $s->whereNull('bookings.lifecycle_status')->orWhere('bookings.lifecycle_status','approved')))
            ->where('leads.project_id', $projectId)
            ->whereNull('bookings.deleted_at') // Exclude soft-deleted bookings
            ->select('leads.*') // Select all columns from the leads table
            ->distinct() // Ensure uniqueness by lead id
            ->get();

        // An empty eligible project is a valid empty dropdown, not a missing route.
        // Return unique customers as JSON response
        return response()->json($customers);
    }


    public function getPlots(Request $request)
    {
        $projectId = (int) getSelectedTown();
        $data = $request->validate(['plot_type' => ['required', 'integer', 'in:1,2'], 'booking_date' => ['nullable', 'date']]);
        $effectiveDate = isset($data['booking_date'])
            ? Carbon::parse($data['booking_date'])->toDateString()
            : Carbon::today()->toDateString();
        $chargeRates = $this->effectiveProjectChargeRates($projectId, $effectiveDate);

        // Plot definition masters were retired on 2026-11-26.
        // Use the current inventory fields, without recreating retired relations.
        $plots = Plot::query()->whereDoesntHave('holdPlots')->where('type', $data['plot_type'])
            ->where('project_id', $projectId)->where('sold', 0)->where('is_active', 1)
            ->orderBy('name')->get();

        $facingNames = \App\Services\Booking\InventoryBookingPricing::facingNames($plots);
        return response()->json($plots->map(fn (Plot $plot) => [
            'id' => $plot->id, 'name' => $plot->name, 'size' => $plot->size, 'unit' => $plot->unit,
            'is_corner' => (bool)$plot->is_corner, 'road_id' => $plot->road_id, 'facing_id' => $plot->facing_id,
            'is_park' => \App\Services\Booking\InventoryBookingPricing::facingChargeName($plot,$facingNames)!==null,
            'facing_name' => \App\Services\Booking\InventoryBookingPricing::facingChargeName($plot,$facingNames),
            'suggested_rate' => $this->effectivePlotRate($projectId,$plot,$effectiveDate),
            'corner_charge_percent' => $chargeRates['corner'] ?? null,
            'facing_charge_percent' => $chargeRates['facing'] ?? null,
        ])->values());
    }

    public function getCustomerPlots(Request $request)
    {
        $projectId = (int) getSelectedTown();
        $customerId = $request->input('customer_id');

        $customers = Plot::join('bookings', 'plots.id', '=', 'bookings.plot_id')->when(\Illuminate\Support\Facades\Schema::hasColumn('bookings','lifecycle_status'), fn ($q) => $q->where(fn ($s) => $s->whereNull('bookings.lifecycle_status')->orWhere('bookings.lifecycle_status','approved')))
            ->where('plots.project_id', $projectId)
            ->where('bookings.customer_id', $customerId)
            ->get();

        // Return customers as JSON response
        return response()->json($customers);
    }
    public function getPlotCustomer(Request $request)
    {
        $plotId = $request->validate(['plot_id' => ['required', 'integer', 'min:1']])['plot_id'];
        $projectId = (int) getSelectedTown();
        abort_unless($projectId > 0, 403, 'Select a project before looking up a plot customer.');

        $customer = Plot::join('bookings', 'plots.id', '=', 'bookings.plot_id')->when(\Illuminate\Support\Facades\Schema::hasColumn('bookings','lifecycle_status'), fn ($q) => $q->where(fn ($s) => $s->whereNull('bookings.lifecycle_status')->orWhere('bookings.lifecycle_status','approved')))
            ->join('leads', 'bookings.customer_id', '=', 'leads.id') // if you want customer data
            ->where('plots.project_id', $projectId)
            ->where('plots.id', $plotId)
            ->select('leads.*') // select customer info only
            ->first(); // use `first()` for a single record

        return response()->json($customer);
    }

    public function scheduleForm(Request $request, $id)
    {
        $booking_id = $id;
        $x['title'] = 'Plots Sale List';
        $x['data'] = Booking::with('customer', 'plot', 'project')->where('project_id',getSelectedTown())->where('cancel_status', '0')->findOrFail($booking_id);
        $x['role'] = Role::get();

        return view('admin.booking.schedule_form', $x);
    }

    public function storePaymentSchedule(Request $request)
    {
        // Validate the incoming request data
        $validatedData = $request->validate([
            'booking_id' => 'required|exists:bookings,id',
            'total_price' => 'required|numeric',
            'instalment' => 'required|numeric|digits_between:1,2', // Set maximum 2 digits
            'payment_plan' => 'required|in:1,3,6,12',
            'start_date' => 'required|date',
            'installment_number.*' => 'required',
            'amount.*' => 'required|numeric',
            'due_date.*' => 'required|date',
        ]);

        DB::transaction(function () use ($request) {
            DB::table('projects')->where('id',(int)getSelectedTown())->lockForUpdate()->firstOrFail();
            $booking = Booking::query()
                ->where('id', $request->input('booking_id'))
                ->where('project_id', getSelectedTown())
                ->where('status', 'active')
                ->where('cancel_status', '0')
                ->lockForUpdate()
                ->firstOrFail();

            $submittedTotal = $this->sanitizeMoney($request->input('total_price'));
            $lockedTotal = $this->sanitizeMoney($booking->total_price);
            if (bccomp($submittedTotal, $lockedTotal, 2) !== 0) {
                throw ValidationException::withMessages([
                    'total_price' => 'The booking amount changed after this payment schedule was opened. Refresh the booking and recreate the schedule using the latest sale amount.',
                ]);
            }

        if(isset(($booking->agreement_details??[])['payment_plan']))throw ValidationException::withMessages(['payment_schedule'=>'Use Edit Booking > Payment Schedule for integrated agreements.']);
        try{\App\Services\Booking\IntegratedPaymentSchedule::assertNoPaymentActivity($booking);}
        catch(\DomainException $e){throw ValidationException::withMessages(['payment_schedule'=>'Existing payment activity protects this schedule.']);}
        // Delete existing booking details only after serializing on Booking.
        BookingDetail::where('booking_id', $booking->id)->delete();

        // Store booking details data
        $bookingId = $booking->id;
        $totalPrice = $lockedTotal;
        $instalment = $request->input('instalment');
        $paymentPlan = $request->input('payment_plan');
        $startDate = $request->input('start_date');
        $installmentNumbers = $request->input('installment_number');
        $amounts = $request->input('amount');
        $dueDates = $request->input('due_date');

        // Store initial booking details
        foreach ($installmentNumbers as $key => $installmentNumber) {
            BookingDetail::create([
                'booking_id' => $bookingId,
                'installment_details' => $installmentNumber,
                'amount' => $amounts[$key],
                'due_date' => $dueDates[$key],
            ]);
        }

        // Calculate remaining amount after deducting initial installments
        $installmentAmount = array_sum($amounts);
        if($installmentAmount<0 || $installmentAmount>=(float)$lockedTotal || collect($amounts)->contains(fn($amount)=>(float)$amount<0))throw ValidationException::withMessages(['amount'=>'Initial payments must be non-negative and leave a positive installment balance.']);
        $remaining = $totalPrice - $installmentAmount;

        // Calculate installment amount excluding decimals
        $installmentNewAmount = floor($remaining / $instalment);

        // Calculate total amount distributed among installments including decimals
        $totalDistributedAmount = $installmentNewAmount * $instalment;

        // Calculate the remaining decimal amount
        $remainingDecimals = $remaining - $totalDistributedAmount;
        // dd( $remainingDecimals);

        // Calculate next installment due date
        $nextDueDate = $startDate;

        // Store booking details data for new installments
        for ($i = 1; $i <= $instalment; $i++) {
            // dd($instalment);
            // Calculate due date for this installment
            $dueDate = $nextDueDate;

            // If it's not the last installment, calculate next due date
            if ($i < $instalment) {
                $nextDueDate = date('Y-m-d', strtotime("+" . $paymentPlan . " months", strtotime($nextDueDate)));
            }

            // Determine the amount for this installment
            $amount = $installmentNewAmount;

            // If it's the last installment, add the remaining amount including decimals
            if ($i == $instalment) {
                $amount += $remainingDecimals;
            }

            // Create booking detail
            BookingDetail::create([
                'booking_id' => $bookingId,
                'installment_details' => 'Installment ' . $i,
                'amount' => $amount,
                'due_date' => $dueDate,
            ]);
        }
        });

        // Redirect back with success message
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Payment schedule saved successfully.']);
        }
        return redirect()->route('booking.plot.index')->with('success', 'Booking details created successfully.');

        // return back()->with('success', 'Booking details created successfully.');
    }




    public function cash_in(Request $request)
    {
        $selectedProjectId = getSelectedTown();
        $power = Auth::user()->roles[0]->name;
        $x['title'] = 'Receive Plot Payment';
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        $x['type'] = 'PPR';
        $x['class'] = 'cash-in';
        $x['bg_voucher'] = 'info-cash-in';

        $baseQuery = BookingVoucher::with([
            'customerLedger',
            'customerLedger.customer_list',
            'customerLedger.plot_list',
            'customerLedger.project_list',
            'ledger.projectHeadSubhead.subheadAccounting',
            'ledger.projectHeadSubhead.plot',
            'customer',
            'plot',
            'project',
        ])
            ->where('voucher_series', 'PPR')
            ->where('is_active', '1')
            ->where('project_id', $selectedProjectId);
        $query = clone $baseQuery;

        if ($request->filled('customer_id')) {
            $customerFilter = (string) $request->input('customer_id');

            if (str_starts_with($customerFilter, 'subhead:')) {
                $subheadId = (int) substr($customerFilter, 8);
                $query->whereHas('ledger.projectHeadSubhead', function ($relationQuery) use ($subheadId) {
                    $relationQuery->where('subhead_accounting_id', $subheadId);
                });
            } elseif (str_starts_with($customerFilter, 'lead:')) {
                $leadId = (int) substr($customerFilter, 5);
                $query->where('customer_id', $leadId);
            } else {
                $query->where('customer_id', $customerFilter);
            }
        }

        if ($request->filled('plot_id')) {
            $plotId = (int) $request->input('plot_id');
            $query->where(function ($plotQuery) use ($plotId) {
                $plotQuery->where('plot_id', $plotId)
                    ->orWhereHas('ledger.projectHeadSubhead', function ($relationQuery) use ($plotId) {
                        $relationQuery->where('plot_id', $plotId);
                    });
            });
        }

        if ($request->filled('reference')) {
            $reference = trim($request->input('reference'));
            $query->where(function ($referenceQuery) use ($reference) {
                $referenceQuery->where('slip_reference', 'like', '%' . $reference . '%')
                    ->orWhereHas('customerLedger', function ($customerLedgerQuery) use ($reference) {
                        $customerLedgerQuery->where('reference', 'like', '%' . $reference . '%');
                    });
            });
        }

        if ($request->filled('fdate')) {
            $query->whereDate('receipt_date', '>=', $request->input('fdate'));
        }

        if ($request->filled('tdate')) {
            $query->whereDate('receipt_date', '<=', $request->input('tdate'));
        }

        if ($request->filled('status') && in_array((string) $request->input('status'), ['0', '1', '2'], true)) {
            $query->where('is_approve', $request->input('status'));
        }

        $data = $query->orderByDesc('id')->get();
        $displayNumbers = Schema::hasTable('project_voucher_display_numbers')
            ? DB::table('project_voucher_display_numbers')->where('project_id', (int) $selectedProjectId)
                ->where('source_kind', 'customer_ledger')->whereIn('source_id', $data->pluck('customer_ledger_id'))
                ->pluck('display_number', 'source_id')
            : collect();
        $data = $data->map(function ($item) use ($displayNumbers) {
            $pending = PendingUpdate::where('table_name', 'customer_ledger') // 👈 dynamic table name
                ->where('record_id', $item->customer_ledger_id)
                ->latest()
                ->first();
            $item['submitted_by'] = $pending ? $pending->submittedBy?->name : '';
            $item['new_values'] = $pending ? json_decode($pending->new_values, true) : '';
            $item['old_values'] = $pending ? json_decode($pending->old_values, true) : '';
            $item['status'] = $pending ? ucfirst($pending->status) : 'Approved';
            $item['display_voucher_number'] = $displayNumbers[$item->customer_ledger_id] ?? null;
            return $item;
        });
        $x['data'] = $data;

        $baseRows = (clone $baseQuery)->get();
        $plotIds = $baseRows->pluck('plot_id')
            ->merge($baseRows->map(function ($item) {
                return optional(optional($item->ledger)->projectHeadSubhead)->plot_id;
            }))
            ->filter()
            ->unique()
            ->values();

        $plotLookup = Plot::whereIn('id', $plotIds)->get()->keyBy('id');
        $plotLabels = $plotLookup->mapWithKeys(function ($plot) {
            $label = trim($this->plotTypePrefix((int) ($plot->type ?? 0), (string) ($plot->name ?? '')) . ($plot->name ?? ''));
            return [$plot->id => $label !== '' ? $label : '—'];
        })->toArray();

        $x['projects'] = Project::where('id', $selectedProjectId)->get();
        $x['customers'] = $baseRows->map(function ($item) {
            $customer = $item->customer ?: optional($item->customerLedger)->customer_list;
            if ($customer) {
                $name = trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''));
                if ($name !== '') {
                    return [
                        'value' => 'lead:' . $customer->id,
                        'label' => $name,
                    ];
                }
            }

            $subhead = optional(optional($item->ledger)->projectHeadSubhead)->subheadAccounting;
            if ($subhead && !empty($subhead->name)) {
                return [
                    'value' => 'subhead:' . $subhead->id,
                    'label' => $subhead->name,
                ];
            }

            return null;
        })->filter()->unique('value')->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $x['plotLabels'] = $plotLabels;
        $x['plots'] = $plotIds->map(function ($plotId) use ($plotLabels) {
            $label = $plotLabels[$plotId] ?? '—';

            if ($label === '—') {
                return null;
            }

            return [
                'value' => $plotId,
                'label' => $label,
            ];
        })->filter()->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $x['filters'] = [
            'customer_id' => $request->input('customer_id'),
            'plot_id' => $request->input('plot_id'),
            'reference' => $request->input('reference'),
            'fdate' => $request->input('fdate'),
            'tdate' => $request->input('tdate'),
            'status' => $request->input('status'),
        ];
        $x['nextVoucherNumber'] = $this->getNextBookingVoucherNumberForProject((int) $selectedProjectId, 'PPR');

        return view('admin.booking.receive', $x);
    }
    public function updateCashIn(Request $request, $id)
    {
        FinancialAmountColumns::normalizeReceiptRequest($request);
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:200'], 'date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'regex:/^\d[\d,]*(?:\.\d{1,2})?$/D'],
            'description' => ['nullable', 'string', 'max:255'], 'payment_type' => ['required', 'in:1,2,3'],
            't_number' => ['required_if:payment_type,2,3', 'nullable', 'string', 'max:255'],
            'bank_id' => ['required_if:payment_type,2,3', 'nullable', 'integer'],
            'passing_date' => ['required_if:payment_type,2,3', 'nullable', 'date_format:Y-m-d'],
            'cheque_purpose' => ['required_if:payment_type,3', 'nullable', 'string', 'max:500'],
        ]);
        $projectId = (int) getSelectedTown();
        abort_if($projectId < 1, 403, 'Select a project.');
        try {
            $source = CustomerLedger::query()->whereKey((int) $id)->where('project_id', $projectId)
                ->whereIn('transaction_type', ['CR', 'PPR'])->first();
            if (!$source) {
                return back()->withErrors(['msg' => 'Receipt was not found in the selected project.'])->withInput();
            }
            // This legacy correction endpoint edits either CR or PPR.
            // Authorization is based on the persisted voucher series, not the submitted form.
            $module = \App\Support\Finance\FinanceActionPermission::sourceModule((int)$source->id);
            abort_unless(Auth::user()?->can('finance '.$module.' edit'),403);
            $oldLedger = Ledger::query()->where('customer_ledger_id', $source->id)
                ->where('type', $source->transaction_type)->where('is_active', 1)->first();
            if (!$oldLedger) {
                return back()->withErrors(['msg' => 'Receipt posting is unavailable for correction.'])->withInput();
            }
            $cash = (string) $validated['payment_type'] === '1';
            // Cash PPR source, ledger and BookingVoucher are corrected as
            // one retained identity. No reversal voucher or new booking FK.
            if((string)$source->transaction_type==='PPR'
                && (int)$source->payment_type===1 && $cash){
                app(\App\Services\Finance\BookingReceiptCashEditor::class)->edit(
                    $projectId,(int)$source->id,[
                        'date'=>$validated['date'],
                        'reference'=>$validated['reference'],
                        'amount'=>str_replace(',','',$validated['amount']),
                        'description'=>$validated['description']??'',
                    ],(int)Auth::id()
                );
                return $request->expectsJson() || $request->ajax()
                    ? response()->json(['status'=>'success',
                        'message'=>'Received payment corrected. Same voucher and ledger IDs retained.',
                        'source_id'=>(int)$source->id])
                    : back()->with('success','Received payment corrected without new voucher or reversal.');
            }
            DB::transaction(function () use ($projectId, $source, $oldLedger, $validated, $cash): void {
            $result = app(\App\Services\Finance\LegacyCashVoucherCorrection::class)->correct(
                $projectId, (int) $source->id, (int) $oldLedger->project_head_subheads_id,
                [
                    'reference' => $validated['reference'].'-CORR-'.now()->format('YmdHisu'),
                    'date' => $validated['date'], 'description' => $validated['description'] ?? '',
                    ...FinancialAmountColumns::customerAmounts((string)$source->transaction_type,'0.00',str_replace(',', '', $validated['amount'])),
                    'payment_type' => $validated['payment_type'], 't_number' => $cash ? null : $validated['t_number'],
                    'bank_id' => $cash ? null : $validated['bank_id'], 'passing_date' => $cash ? null : $validated['passing_date'],
                    'cheque_purpose' => $cash ? null : ($validated['cheque_purpose'] ?? null),
                    'passing_status' => 0,
                ], (int) Auth::id()
            );
            if ($source->bookingVoucher) {
                $source->bookingVoucher->update([
                    'customer_ledger_id' => $result['source']->id, 'ledger_id' => $result['ledger']->id,
                    'voucher_number' => $result['source']->type_id, 'slip_reference' => $result['source']->reference,
                    'amount' => FinancialAmountColumns::credit($result['source'],FinancialAmountColumns::sourceDebitFirst((string)$result['source']->transaction_type)),
                    'receipt_date' => $result['source']->date,
                    'description' => $result['source']->description, 'payment_type' => $result['source']->payment_type,
                    'bank_id' => $result['source']->bank_id, 't_number' => $result['source']->t_number,
                    'passing_date' => $result['source']->passing_date, 'update_by' => Auth::id(),
                ]);
            }
            },3);
        } catch (\DomainException $e) {
            $message=$e->getMessage();
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['status'=>'error','message'=>$message],409);
            }
            return back()->withErrors(['msg'=>$message])->withInput();
        }
        return back()->with('success', 'Receipt corrected; original posting and reversal preserved.');


    }


    public function extraChargeCashDetails(int $source)
    {
        abort_unless(auth()->user()?->can('finance extra-charge view'),403);
        $projectId=(int)getSelectedTown();
        abort_unless($projectId>0,403);
        $row=DB::table('customer_ledger')->where('id',$source)
            ->where('project_id',$projectId)->whereIn('transaction_type',['EC','ECP'])
            ->first(['id','transaction_type','payment_type','customer_id','plot_id','date','reference',
                ...array_values(FinancialAmountColumns::columns('customer_ledger',true)),'description','is_active']);
        abort_unless($row,404);
        $isTyped=(\Illuminate\Support\Facades\Schema::hasTable('finance_posting_cash_sources')
            &&DB::table('finance_posting_cash_sources')->where('customer_ledger_id',$source)->exists())
            ||(\Illuminate\Support\Facades\Schema::hasTable(
                $row->transaction_type==='EC'?'finance_extra_charge_sources':'finance_extra_charge_payment_sources')
                &&DB::table($row->transaction_type==='EC'
                    ?'finance_extra_charge_sources':'finance_extra_charge_payment_sources')
                    ->where('customer_ledger_id',$source)->exists());
        $postingAccounts=DB::table('ledgers as leg')
            ->join('project_head_subheads as mapping','mapping.id','=','leg.project_head_subheads_id')
            ->leftJoin('head_accountings as head','head.id','=','mapping.head_accounting_id')
            ->leftJoin('subhead_accountings as sub','sub.id','=','mapping.subhead_accounting_id')
            ->where('leg.customer_ledger_id',$source)
            ->where('mapping.project_id',$projectId)
            ->orderBy('leg.id')
            ->get([...FinancialAmountColumns::select('ledgers','leg',true),'leg.detail','head.name as head_name','sub.name as sub_name'])
            ->map(fn($leg)=>[
                'side'=>(float)FinancialAmountColumns::debit($leg,$isTyped||$row->transaction_type==='ECP')>0?'Debit':'Credit',
                'account'=>trim(implode(' / ',array_filter([(string)$leg->head_name,(string)$leg->sub_name]))),
            ])->all();
        $originalDetail=DB::table('ledgers')->where('customer_ledger_id',$source)
            ->where('type',$row->transaction_type)->orderBy('id')->value('detail');
        $chargeTypeId=null;
        if($row->transaction_type==='EC'
            &&preg_match('/ChargeType:([1-9][0-9]*)/',(string)$originalDetail,$matches)){
            $chargeTypeId=(int)$matches[1];
        }
        return response()->json(['status'=>'success','data'=>[
            'customer_id'=>(int)$row->customer_id,
            'plot_id'=>(int)$row->plot_id,
            'charge_type_id'=>$chargeTypeId,
            'posting_accounts'=>$postingAccounts,
            'id'=>(int)$row->id,'type'=>(string)$row->transaction_type,
            'date'=>(string)$row->date,'reference'=>(string)$row->reference,
            'amount'=>FinancialAmountColumns::sourceMagnitude($row),
            'description'=>(string)$row->description,
            'editable'=>(int)$row->is_active===1&&!$isTyped
                &&($row->transaction_type==='EC'||(int)$row->payment_type===1),
        ]]);
    }

    public function updateExtraChargeCash(Request $request,int $source)
    {
        abort_unless(auth()->user()?->can('finance extra-charge edit'),403);
        $projectId=(int)getSelectedTown();
        abort_unless($projectId>0,403);
        $data=$request->validate([
            'date'=>['required','date_format:Y-m-d'],
            'amount'=>['required','regex:/^(0|[1-9][0-9]{0,12})(?:\\.[0-9]{1,2})?$/D'],
            'description'=>['nullable','string','max:1000'],
            'customer_id'=>['nullable','integer','min:1'],
            'plot_id'=>['nullable','integer','min:1'],
            'charge_type_id'=>['nullable','integer','min:1'],
            'reference'=>['nullable','string','max:100'],
        ]);
        try {
            app(\App\Services\Finance\ExtraChargeCashEditor::class)->update(
                $projectId,$source,$data['date'],$data['amount'],$data['description']??'',
                $data['customer_id']??null,$data['plot_id']??null,
                $data['charge_type_id']??null,$data['reference']??null);
        }catch(\DomainException $e){
            return response()->json(['status'=>'error','message'=>$e->getMessage()],409);
        }
        return response()->json(['status'=>'success',
            'message'=>'Extra Charge updated under the original voucher and ledger IDs.',
            'source_id'=>$source]);
    }

    public function deleteExtraChargeCash(int $source)
    {
        abort_unless(auth()->user()?->can('finance extra-charge delete'),403);
        $projectId=(int)getSelectedTown();
        abort_unless($projectId>0,403);
        try {
            app(\App\Services\Finance\ExtraChargeCashEditor::class)
                ->delete($projectId,$source);
        }catch(\DomainException $e){
            return response()->json(['status'=>'error','message'=>$e->getMessage()],409);
        }
        return response()->json(['status'=>'success',
            'message'=>'Extra Charge archived; original source and ledger history retained.',
            'source_id'=>$source]);
    }

    public function extraCharge()
    {
        $power = Auth::user()->roles[0]->name;
        $x['title'] = 'Extra Charges';
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        $x['type'] = 'EC';
        $x['class'] = 'cash-in';
        $x['bg_voucher'] = 'info-cash-in';
        $projectId = getSelectedTown();
        $data = CustomerLedger::with('customer_list', 'plot_list')->whereIn('transaction_type', ['null', 'EC'])->where('is_active', '1')->where('project_id', getSelectedTown())->get();
        $displayRows = Schema::hasTable('project_voucher_display_numbers')
            ? DB::table('project_voucher_display_numbers')
            ->where('project_id', $projectId)->where('source_kind', 'customer_ledger')
            ->whereIn('source_id', $data->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->get(['source_id', 'display_number'])->keyBy('source_id') : collect();
        $postedIds = Ledger::query()->whereIn('customer_ledger_id',$data->pluck('id'))
            ->where('is_active',1)->whereHas('projectHeadSubhead',fn($q)=>$q->where('project_id',$projectId))
            ->distinct()->pluck('customer_ledger_id')->flip();
        $data->each(function ($item) use ($displayRows,$postedIds) {
            $item->display_voucher_number = $displayRows->get($item->id)?->display_number
                ?? ($item->transaction_type==='EC' && (int)$item->type_id>0 ? 'EC-'.(int)$item->type_id : null);
            $item->posting_status = $postedIds->has($item->id) ? 'Posted'
                : ((int)$item->is_approve===2 ? 'Rejected' : ((int)$item->is_approve===1 ? 'Approved' : 'Pending Approval'));
        });
        // Query the database to get unique customers associated with the project
        $x['customers'] = Lead::join('bookings', 'leads.id', '=', 'bookings.customer_id')->when(\Illuminate\Support\Facades\Schema::hasColumn('bookings','lifecycle_status'), fn ($q) => $q->where(fn ($s) => $s->whereNull('bookings.lifecycle_status')->orWhere('bookings.lifecycle_status','approved')))
            ->where('leads.project_id', $projectId)
            ->whereNull('bookings.deleted_at') // Exclude soft-deleted bookings
            ->select('leads.*') // Select all columns from the leads table
            ->distinct() // Ensure uniqueness by lead id
            ->get();
        $data = $data->map(function ($item) {
            $pending = PendingUpdate::where('table_name', 'customer_ledger') // 👈 dynamic table name
                ->where('record_id', $item->id)
                ->latest()
                ->first();
            $item['submitted_by'] = $pending ? $pending->submittedBy?->name : '';
            $item['new_values'] = $pending ? json_decode($pending->new_values, true) : '';
            $item['old_values'] = $pending ? json_decode($pending->old_values, true) : '';
            $item['status'] = $pending ? ucfirst($pending->status) : 'Approved';
            return $item;
        });
        // A payment source remains separate and immutable; outstanding is
        // derived from the typed charge and all active linked cash payments.
        $payments = CustomerLedger::query()
            ->where('project_id', $projectId)
            ->where('transaction_type', 'ECP')
            ->where('is_active', 1)
            ->get(['id', 'reference', 'date', 'description', ...array_values(FinancialAmountColumns::columns('customer_ledger',false)), 'payment_type', 'passing_status', 'is_approve']);
        $paymentDisplayRows = Schema::hasTable('project_voucher_display_numbers')
            ? DB::table('project_voucher_display_numbers')
            ->where('project_id', $projectId)->where('source_kind', 'customer_ledger')
            ->whereIn('source_id', $payments->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->get(['source_id', 'display_number'])->keyBy('source_id') : collect();
        $payments->each(function ($payment) use ($paymentDisplayRows) {
            $payment->display_voucher_number = $paymentDisplayRows->get($payment->id)?->display_number;
        });
        $x['ecPaymentsByCharge']=$payments->groupBy(function($payment){
            if(preg_match('/^EC_PAYMENT#([1-9][0-9]*)#[^#]+$/D',(string)$payment->reference,$match)){
                return (int)$match[1];
            }
            return 0; // Unattributable histories are not silently assigned to an EC.
        });
        $settlement = app(\App\Services\Finance\ExtraChargeBankSettlement::class);
        $data = $data->map(function ($item) use ($settlement) {
            if ($item->transaction_type === 'EC') {
                $balance = $settlement->balances($item);
                $item->received_amount = $balance['paid_cents'] / 100;
                $item->transferred_amount = ($balance['transferred_cents'] ?? 0) / 100;
                $item->pending_amount = $balance['pending_cents'] / 100;
                $item->outstanding_amount = $balance['outstanding_cents'] / 100;
                $item->available_amount = $balance['available_cents'] / 100;
            } else {
                $item->received_amount = null;
                $item->pending_amount = null;
                $item->outstanding_amount = null;
                $item->available_amount = null;
            }
            return $item;
        });
        $x['data'] = $data;
        $x['ecEditableBookings']=Booking::with('plot')->where('project_id',$projectId)
            ->where('status','active')->where('cancel_status','0')
            ->whereNull('deleted_at')->get(['id','customer_id','plot_id']);
        $x['ecPendingPayments'] = $payments->filter(function ($payment) {
            return in_array((int) $payment->payment_type, [2, 3], true) &&
                (int) $payment->passing_status === 0;
        });
        // Dedicated Extra Charge settlement accounts are created atomically
        // when posting, rather than configured with guessed chart IDs.
        $x['ecBankReady'] = true;
        $x['ecCashReady'] = true;
        // The canonical customer_ledger.bank_id FK references banks.id, not a
        // project_bank_accounts identifier or a free-form numeric value.
        $x['receiptBanks'] = Schema::hasTable('banks')
            ? DB::table('banks')->where('is_active',1)
                ->when(Schema::hasColumn('banks','project_id'), function ($query) use ($projectId) {
                    $query->where('project_id',$projectId);
                })->orderBy('id')->get()
            : collect();
        $x['bankSettlementAccounts'] = \Illuminate\Support\Facades\Schema::hasTable('project_bank_accounts')
            ? \App\Models\ProjectBankAccount::query()->where('project_id', $projectId)->where('is_active', 1)->orderBy('bank_name')->orderBy('account_title')->get()
            : collect();

        $chargeTypes = ChargeType::forProject((int)$projectId)->orderBy('name')->get();
        $x['chargeTypes'] = $chargeTypes;

        return view('admin.booking.extra_charge', $x);
    }

    public function customer_report_form(Request $request)
    {
        $x['title'] = 'Customer Report';
        // $x['data']      = Booking::with('customer', 'plot', 'project')->findOrFail(1);
        $x['role'] = Role::get();
        // dd("asda");
        $selectedProjectId = getSelectedTown();
        $x['customers'] = Lead::join('bookings', 'leads.id', '=', 'bookings.customer_id')->when(\Illuminate\Support\Facades\Schema::hasColumn('bookings','lifecycle_status'), fn ($q) => $q->where(fn ($s) => $s->whereNull('bookings.lifecycle_status')->orWhere('bookings.lifecycle_status','approved')))
            ->where('leads.project_id', $selectedProjectId)
            ->whereNull('bookings.deleted_at') // Exclude soft-deleted bookings
            ->select('leads.*') // Select all columns from the leads table
            ->distinct() // Ensure uniqueness by lead id
            ->get();
        $x['plots'] = Plot::join('bookings', 'plots.id', '=', 'bookings.plot_id')->when(\Illuminate\Support\Facades\Schema::hasColumn('bookings','lifecycle_status'), fn ($q) => $q->where(fn ($s) => $s->whereNull('bookings.lifecycle_status')->orWhere('bookings.lifecycle_status','approved')))
            ->where('plots.project_id', $selectedProjectId)
            ->get();

        return view('admin.reports.bookings.customer_report', $x);
    }


    /**
     * Reuse the exact receivable debit account from the original typed EC.
     * Never guess from today's chart defaults: the original EC may have been
     * posted to a manually selected project account.
     */
    private function typedExtraChargeReceivableAccount(int $projectId, int $chargeId): int
    {
        $source = CustomerLedger::query()->whereKey($chargeId)->where('project_id', $projectId)
            ->where('transaction_type', 'EC')->firstOrFail(['id', ...array_values(FinancialAmountColumns::columns('customer_ledger',true))]);
        $lines = DB::table('finance_posting_cash_sources as claim')
            ->join('finance_posting_batches as batch', 'batch.id', '=', 'claim.posting_batch_id')
            ->join('finance_posting_lines as line', 'line.posting_batch_id', '=', 'batch.id')
            ->join('project_head_subheads as account', 'account.id', '=', 'line.project_head_subhead_id')
            ->where('claim.customer_ledger_id', $chargeId)
            ->where('batch.project_id', $projectId)->where('account.project_id', $projectId)
            ->where('line.debit', '>', 0)->where('line.credit', 0)
            ->get(['line.project_head_subhead_id', 'line.debit']);
        if ($lines->count() !== 1 ||
            \App\Services\Finance\OriginalCustomerWorkflow::money($lines->first()->debit)
                !== \App\Services\Finance\OriginalCustomerWorkflow::money(FinancialAmountColumns::debit($source,true))) {
            throw new \DomainException('EC_ORIGINAL_RECEIVABLE_ACCOUNT_AMBIGUOUS');
        }
        return (int) $lines->first()->project_head_subhead_id;
    }

    public function deposit(Request $request)
    {
        if ($request->input('action')==='extra_charge_payment'
            && in_array((int)$request->input('payment_type'),[2,3],true)
            && ($request->exists('passed_source_method') || $request->exists('passed_source_id'))) {
            try {
                $result=app(\App\Services\Finance\VerifiedExtraChargeReceipt::class)
                    ->post($request,(int)getSelectedTown(),(int)Auth::id());
            } catch (\DomainException $e) {
                return $request->expectsJson()
                    ? response()->json(['message'=>$e->getMessage()],422)
                    : back()->withErrors(['msg'=>$e->getMessage()])->withInput();
            }
            return $request->expectsJson()
                ? response()->json(['status'=>'success','message'=>'Extra Charge payment saved.','data'=>$result])
                : back()->with('success','Extra Charge payment saved.');
        }
        // Normal ERP mode is a shared UI, NOT a licence to overwrite V2
        // posting history. A previously V2-created EC/ECP retains its
        // claim-backed financial writer, while fresh ECs use the standard
        // legacy controller below. Never re-post the same source in ledgers.
        if (\App\Services\Finance\FinanceWorkflowAccess::normalErpMode()
            && \Illuminate\Support\Facades\Schema::hasTable('finance_extra_charge_sources')
            && \Illuminate\Support\Facades\Schema::hasTable('finance_extra_charge_payment_sources')) {
            $project = (int) getSelectedTown();
            $action = (string) $request->input('action');
            $typedCharge = (int) $request->input('extra_charge_id');
            $typedPayment = (int) $request->input('extra_charge_payment_id');
            $hasTypedCharge = $action === 'extra_charge_payment' && $typedCharge > 0
                && DB::table('finance_extra_charge_sources as ec')
                    ->join('customer_ledger as source', 'source.id', '=', 'ec.customer_ledger_id')
                    ->where('ec.customer_ledger_id', $typedCharge)
                    ->where('source.project_id', $project)->exists();
            $hasTypedPayment = $action === 'extra_charge_clearance' && $typedPayment > 0
                && DB::table('finance_extra_charge_payment_sources as ecp')
                    ->join('customer_ledger as source', 'source.id', '=', 'ecp.customer_ledger_id')
                    ->where('ecp.customer_ledger_id', $typedPayment)
                    ->where('source.project_id', $project)->exists();
            if ($hasTypedCharge || $hasTypedPayment) {
                abort_unless($project > 0, 403);
                try {
                    if ($hasTypedCharge) {
                        $context = $request->validate([
                            'extra_charge_id' => ['required', 'integer', 'min:1'],
                            'customer_id' => ['required', 'integer', 'min:1'],
                            'plot_id' => ['required', 'integer', 'min:1'],
                            'reference' => ['required', 'string', 'max:100'],
                            'date' => ['required', 'date_format:Y-m-d'],
                            'amount' => ['required', 'regex:/^[0-9,]{1,14}(?:\\.[0-9]{1,2})?$/D'],
                            'payment_type' => ['required', 'integer', 'in:1,2,3'],
                        ]);
                        // Stable retry identity, even though the ordinary
                        // voucher form does not render pilot-only fields.
                        $key = 'NORMAL-EC-'.substr(hash('sha256',
                            $project.'|'.$typedCharge.'|'.$context['reference']), 0, 40);
                        $request->merge(['request_key' => $key]);
                        if ((int) $context['payment_type'] === 1) {
                            DB::transaction(function () use ($request, $project, $context): void {
                                $receivable = $this->typedExtraChargeReceivableAccount(
                                    $project, (int) $context['extra_charge_id']);
                                $cash = app(\App\Services\Finance\ExtraChargeAccounts::class)
                                    ->settlementAccount($project, 'Cash');
                                $amount = \App\Services\Finance\OriginalCustomerWorkflow::money(
                                    str_replace(',', '', (string) $context['amount'])
                                );
                                $request->merge(['posting_lines' => [
                                    ['account_id' => $cash, 'debit' => $amount, 'credit' => '0.00'],
                                    ['account_id' => $receivable, 'debit' => '0.00', 'credit' => $amount],
                                ]]);
                            });
                        }
                        $data = \App\Services\Finance\OriginalVoucherInput::read($request);
                        $data['charge_id'] = $typedCharge;
                        $result = (new \App\Services\Finance\OriginalBookingDepositWorkflow())->create(
                            $project, 'ECP', (int) $context['customer_id'], (int) $context['plot_id'],
                            $data, (int) Auth::id()
                        );
                    } else {
                        abort_unless(Auth::user()->can('can approve'), 403);
                        $decision = $request->validate([
                            'passing_status' => ['required', 'integer', 'in:1,2'],
                            'bank_post_at' => ['required_if:passing_status,1', 'nullable', 'date_format:Y-m-d'],
                            'bank_account_id' => ['required_if:passing_status,1', 'nullable', 'integer', 'min:1'],
                            'note' => ['nullable', 'string', 'max:255'],
                        ]);
                        $payment = CustomerLedger::query()->whereKey($typedPayment)
                            ->where('project_id', $project)->where('transaction_type', 'ECP')
                            ->firstOrFail();
                        $chargeId = (int) DB::table('finance_extra_charge_payment_sources')
                            ->where('customer_ledger_id', $typedPayment)->value('charge_customer_ledger_id');
                        $charge = CustomerLedger::query()->whereKey($chargeId)
                            ->where('project_id', $project)->where('transaction_type', 'EC')->firstOrFail();
                        $legs = [];
                        $bank = isset($decision['bank_account_id'])
                            ? DB::table('project_bank_accounts')->where('project_id', $project)
                                ->where('id', (int) $decision['bank_account_id'])->where('is_active', 1)->first()
                            : null;
                        if ((int) $decision['passing_status'] === 1) {
                            abort_unless($bank, 422, 'Select an active project bank account.');
                            $receivable = $this->typedExtraChargeReceivableAccount(
                                $project, (int) $charge->id);
                            $amount = \App\Services\Finance\OriginalCustomerWorkflow::money(FinancialAmountColumns::credit($payment,false));
                            $legs = [
                                ['account_id' => (int) $bank->account_mapping_id, 'debit' => $amount, 'credit' => '0.00'],
                                ['account_id' => $receivable, 'debit' => '0.00', 'credit' => $amount],
                            ];
                        }
                        $note = trim((string) ($decision['note'] ?? '')) ?: 'Extra Charge bank decision';
                        $key = 'NORMAL-EC-BANK-'.substr(hash('sha256',
                            $project.'|'.$typedPayment.'|'.$decision['passing_status']), 0, 40);
                        $result = (new \App\Services\Finance\OriginalBankWorkflow())->settle(
                            $project, $typedPayment, (int) $decision['passing_status'], $key,
                            $decision['bank_post_at'] ?? '', $note, $legs, (int) Auth::id(),
                            $bank ? (int) $bank->id : null
                        );
                    }
                } catch (\DomainException $exception) {
                    $messages = [
                        'V2_PAYMENT_EXCEEDS_CHARGE' => 'The amount exceeds this Extra Charge outstanding balance.',
                        'V2_SOURCE_REFERENCE_ALREADY_USED' => 'This payment reference is already used.',
                        'V2_SOURCE_REQUEST_CONFLICT' => 'This reference was already submitted with different payment details.',
                        'V2_BANK_SETTLEMENT_IMMUTABLE' => 'This bank payment was already processed.',
                        'V2_BANK_ACCOUNT_PROJECT_MISMATCH' => 'Choose a valid project bank account.',
                    ];
                    abort(409, $messages[$exception->getMessage()]
                        ?? 'This voucher has existing typed accounting history and could not be updated safely.');
                }
                return $request->expectsJson()
                    ? response()->json(['status' => 'success', 'message' => 'Extra Charge payment saved.', 'data' => $result])
                    : back()->with('success', 'Extra Charge payment saved.');
            }
        }
        if (\App\Services\Finance\FinanceWorkflowAccess::selected()) {
            $project = (int) getSelectedTown();
            \App\Services\Finance\FinanceWorkflowAccess::authorize($project);
            if ($request->input('action') === 'extra_charge_clearance') {
                abort_unless(Auth::user()->can('can approve'), 403);
                $request->validate(['extra_charge_payment_id' => ['required', 'integer', 'min:1']]);
                $id = (int) $request->input('extra_charge_payment_id');
                abort_unless(CustomerLedger::query()->whereKey($id)->where('project_id', $project)->where('transaction_type', 'ECP')->exists(), 404);
                $decision = \App\Services\Finance\OriginalVoucherInput::settlement($request);
                try {
                    $result = (new \App\Services\Finance\OriginalBankWorkflow())->settle(
                        $project, $id, (int) $decision['passing_status'], $decision['request_key'],
                        $decision['bank_post_at'] ?? '', $decision['note'], $decision['posting_lines'] ?? [], (int) Auth::id(),
                        isset($decision['bank_account_id']) ? (int) $decision['bank_account_id'] : null
                    );
                } catch (\DomainException $e) { abort(409, 'Extra charge bank settlement could not be posted.'); }
                return $request->expectsJson() ? response()->json(['status' => 'success', 'data' => $result]) : back()->with('success', 'Bank decision saved.');
            }
            if ($request->filled('extra_charge_id')) {
                $request->validate(['extra_charge_id' => ['integer', 'min:1']]);
                abort_if($request->filled('charge_id') && (int) $request->input('charge_id') !== (int) $request->input('extra_charge_id'), 422, 'Charge identities must match.');
                $request->merge(['charge_id' => $request->input('extra_charge_id')]);
            }
            $data = \App\Services\Finance\OriginalVoucherInput::read($request);
            $context = $request->validate([
                'action' => ['required', 'in:deposit,extra_charge,extra_charge_payment'],
                'customer_id' => ['required', 'integer', 'min:1'], 'plot_id' => ['required', 'integer', 'min:1'],
                'reference' => ['required', 'string', 'max:128'],
                'charge_type_id' => ['required_if:action,extra_charge', 'nullable', 'integer', 'min:1'],
                'charge_id' => ['required_if:action,extra_charge_payment', 'nullable', 'integer', 'min:1'],
            ]);
            $series = match ($context['action']) { 'deposit' => 'PPR', 'extra_charge' => 'EC', 'extra_charge_payment' => 'ECP' };
            try {
                $result = (new \App\Services\Finance\OriginalBookingDepositWorkflow())->create(
                    $project, $series, (int) $context['customer_id'], (int) $context['plot_id'], $data + $context, (int) Auth::id()
                );
            } catch (\DomainException $e) {
                // Only known safe business errors may be shown to users.
                // Keep SQL, schema and internal exceptions out of the response.
                $message = match ($e->getMessage()) {
                    'V2_PAYMENT_CHARGE_NOT_VERIFIED' =>
                        'This Extra Charge was created through an older workflow and is not linked to the active collection writer. Use the approved compatibility/reconciliation workflow.',
                    'V2_PAYMENT_EXCEEDS_CHARGE' =>
                        'The payment exceeds the outstanding Extra Charge balance.',
                    'V2_BOOKING_DEPOSIT_CONTEXT_INVALID' =>
                        'The selected customer/plot does not have one eligible active booking.',
                    'V2_SOURCE_REFERENCE_ALREADY_USED' =>
                        'This payment reference is already used. Enter a unique reference.',
                    'V2_SOURCE_REQUEST_CONFLICT', 'V2_SOURCE_KEY_ALREADY_USED' =>
                        'This payment was changed after submission. Close and reopen the form before retrying.',
                    'V2_SOURCE_BANK_DETAILS_REQUIRED' =>
                        'Bank, transaction number and passing date are required.',
                    'V2_SOURCE_DATE_OR_AMOUNT_INVALID', 'V2_SOURCE_INVALID_MONEY' =>
                        'Enter a valid payment date and amount.',
                    default => 'The payment could not be recorded under the current accounting safeguards.',
                };
                abort(409, $message);
            }
            return $request->expectsJson() ? response()->json(['status' => 'success', 'data' => $result]) : back()->with('success', 'Booking voucher saved.');
        }
        // dd($request->input());
        // Validate the incoming request data
        $validatedData = $request->validate([
            'customer_id' => 'required',
            'plot_id' => 'required',
            'amount' => 'required',
            'detail' => 'required',
            'payment_type' => $request->input('action') === 'extra_charge'
                ? 'nullable|in:0,1' : 'required|in:1,2,3',
            'cheque_purpose' => 'required_if:payment_type,3|nullable|string|max:500',
            'reference' => 'required',

        ]);;

        $action = $request->input('action');
        // dd($request->input());
        $customer_id = $request->input('customer_id');
        $x['today'] = date("d-m-Y");

        try {
            switch ($action) {

                case 'deposit':
                    DB::transaction(function () use ($request, $customer_id) {
                        $payment_type = $request->input('payment_type');
                        $isPendingBankPayment = in_array((int) $payment_type, [2, 3], true);
                        $projectId = (int) getSelectedTown();
                        $plotId = (int) $request->input('plot_id');
                        $reference = trim((string) $request->input('reference'));
                        // The PPR amount/date are financial identity fields.
                        // Reject malformed values before a source or ledger is created;
                        // normalization must never silently turn a bad amount into zero.
                        $rawAmount = str_replace(',', '', trim((string) $request->input('amount')));
                        $receiptDate = (string) $request->input('date', '');
                        $parsedReceiptDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $receiptDate);
                        if (!preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D', $rawAmount) ||
                            (float) $rawAmount <= 0 ||
                            !$parsedReceiptDate ||
                            $parsedReceiptDate->format('Y-m-d') !== $receiptDate ||
                            $reference === '') {
                            throw new \DomainException('PPR_FINANCIAL_INPUT_INVALID');
                        }
                        // Serialize first-time PPR allocations within the project.
                        // Locks on missing PPR source rows alone do not prevent a race.
                        if (!Project::query()->whereKey($projectId)->lockForUpdate()->exists()) {
                            throw new \DomainException('PPR_PROJECT_NOT_FOUND');
                        }
                        $sourceKey = implode('|', [$projectId, 'PPR', $reference, (int) $customer_id, $plotId]);
                        // A bank-funded PPR must claim an actual management
                        // instrument. Never silently post a cheque/online PPR
                        // from user-entered reference text alone.
                        $passedMethod = (string)$request->input('passed_source_method','');
                        $passedId = (int)$request->input('passed_source_id',0);
                        if ($isPendingBankPayment &&
                            (!in_array($passedMethod,['online','cheque'],true) || $passedId<1
                                || ($passedMethod==='online'?2:3)!==(int)$payment_type)) {
                            throw new \DomainException('PPR_VERIFIED_BANK_SOURCE_REQUIRED');
                        }
                        if (!$isPendingBankPayment && ($passedMethod!=='' || $passedId>0)) {
                            throw new \DomainException('PPR_CASH_SOURCE_CONFLICT');
                        }

                        if ($payment_type == 1) {
                            $t_number = $bank_id = null;
                        } else {
                            $t_number = $request->input('t_number');
                            $bank_id = $request->input('bank_id');
                        }

                        $bookings = Booking::where('project_id', $projectId)
                            ->where('customer_id', $customer_id)
                            ->where('plot_id', $plotId)
                            ->where('status', 'active')
                            ->where('cancel_status', '0')
                            ->lockForUpdate()
                            ->get();

                        if ($bookings->count() !== 1) {
                            throw new \RuntimeException('Selected booking was not found for this project.');
                        }
                        if($bookings->first()->lifecycle_status==='approved'){
                            $method=$payment_type==1?'cash':($payment_type==2?'online':'cheque');
                            app(\App\Services\Booking\FinalBookingReceipt::class)->post($bookings->first(),[
                                'amount'=>$rawAmount,'date'=>$receiptDate,'reason'=>(string)$request->input('detail'),
                                'request_key'=>hash('sha256',$reference),'method'=>$method,'instrument_id'=>$passedId,
                            ],(int)Auth::id());
                            return;
                        }
                        $bookingId = $bookings->first()->id;

                        $plotExistsInProject = Plot::where('id', $plotId)
                            ->where('project_id', $projectId)
                            ->exists();

                        if (!$plotExistsInProject) {
                            throw new \RuntimeException('Selected plot was not found for this project.');
                        }

                        $duplicateLedger = CustomerLedger::where('project_id', $projectId)
                            ->where('transaction_type', 'PPR')
                            ->where('reference', $reference)
                            ->where('customer_id', $customer_id)
                            ->where('plot_id', $plotId)
                            ->lockForUpdate()
                            ->first();

                        if ($duplicateLedger) {
                            $samePayload = $this->normalizeDecimalString(\App\Services\Finance\FinancialAmountColumns::credit($duplicateLedger,true)) === $this->normalizeDecimalString($request->input('amount'))
                                && trim((string) $duplicateLedger->date) === trim((string) $request->input('date'))
                                && (int) $duplicateLedger->payment_type === (int) $request->input('payment_type')
                                && trim((string) $duplicateLedger->description) === trim((string) $request->input('detail'));

                            if (in_array((int) $request->input('payment_type'), [2, 3], true)) {
                                $samePayload = $samePayload
                                    && trim((string) $duplicateLedger->t_number) === trim((string) $t_number)
                                    && (string) ($duplicateLedger->bank_id ?? '') === (string) ($bank_id ?? '')
                                    && trim((string) $duplicateLedger->passing_date) === trim((string) $request->input('passing_date'));
                            }

                            if ($isPendingBankPayment) {
                                // A replay must reference the SAME allocated
                                // verified instrument. Never accept a new
                                // source identity against an old PPR ledger.
                                $existingAllocation = DB::table('finance_bank_voucher_allocations')
                                    ->where('project_id',$projectId)
                                    ->where('voucher_type','PPR')
                                    ->where('voucher_id',(int)$duplicateLedger->id)
                                    ->first(['source_method','source_id']);
                                $samePayload=$samePayload && $existingAllocation
                                    && (string)$existingAllocation->source_method===$passedMethod
                                    && (int)$existingAllocation->source_id===$passedId;
                            }
                            if (!$samePayload) {
                                throw new \RuntimeException('A received payment with the same source key already exists.');
                            }
                        }

                        // Reserve the same PPR serial for the original customer
                        // source, booking voucher and its linked ledger.
                        $pprFundingBank=null;
                        if (!$duplicateLedger && $isPendingBankPayment) {
                            app(\App\Services\Finance\PassedBankVoucherClaim::class)->verify(
                                $projectId,$passedMethod,$passedId,'receipt',
                                (int)$payment_type,(float)$rawAmount,(string)$t_number,
                                0,(string)$request->input('passing_date',''),(int)$bank_id
                            );
                            app(\App\Services\Finance\VerifiedReceiptParty::class)
                                ->assertSource($projectId,(int)$customer_id,$passedMethod,$passedId);
                            $pprFundingBank=app(\App\Services\Finance\PprBankProfile::class)->resolve($projectId,$passedMethod,$passedId,true);
                            if ((int)$pprFundingBank->account_mapping_id!==(int)$request->input('counter_account_id')) {
                                throw new \DomainException('Selected posting account does not match the verified source bank. Reselect the source.');
                            }
                        }
                        $newPprNumber = $duplicateLedger ? null
                            : $this->allocateNextBookingVoucherNumber($projectId, 'PPR');
                        $customerLedger = $duplicateLedger ?: CustomerLedger::create([
                            'customer_id' => $customer_id,
                            'transaction_type' => 'PPR',
                            'type_id' => $newPprNumber,
                            'reference' => $reference,
                            'project_id' => $projectId,
                            'plot_id' => $plotId,
                            ...\App\Services\Finance\FinancialAmountColumns::amounts('customer_ledger',true,'0.00',str_replace(',', '', $request->input('amount'))),
                            'description' => $request->input('detail'),
                            'date' => $request->input('date'),
                            'payment_type' => $request->input('payment_type'),
                            't_number' => $t_number,
                            'bank_id' => $bank_id,
                            'is_active' => 1,
                            'is_approve' => 0,
                            'passing_date' => $request->input('passing_date'),
                            // Online/Cheque PPR now requires a cleared/confirmed
                            // management instrument verified under this lock.
                            // Bank clearing has already happened; voucher
                            // approval is a separate inactive/active decision.
                            'passing_status' => $isPendingBankPayment ? 1 : null,
                        'cheque_purpose' => (int) $payment_type === 3 ? trim((string) $request->input('cheque_purpose')) : null,
                        ]);
                        if (!$duplicateLedger) {
                            app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                                $projectId, 'customer_ledger', (int) $customerLedger->id, 'PPR',
                                Carbon::parse($request->input('date'))->format('Y-m-d')
                            );
                        }
                        if ($duplicateLedger && (int) $duplicateLedger->is_active !== 1) {
                            throw new \RuntimeException('Inactive PPR payment cannot be reused.');
                        }

                        $existingBookingVoucher = BookingVoucher::where('customer_ledger_id', $customerLedger->id)
                            ->lockForUpdate()
                            ->first();
                        // An existing voucher is financial evidence, not a mutable
                        // display cache. Refuse to silently repair mismatched links.
                        if ($existingBookingVoucher && (
                            (int) $existingBookingVoucher->project_id !== $projectId ||
                            (int) $existingBookingVoucher->customer_id !== (int) $customer_id ||
                            (int) $existingBookingVoucher->plot_id !== $plotId ||
                            (string) $existingBookingVoucher->voucher_series !== 'PPR' ||
                            (int) $existingBookingVoucher->is_active !== 1 ||
                            (int) $existingBookingVoucher->booking_id !== (int) $bookingId ||
                            (int) $existingBookingVoucher->payment_type !== (int) $request->input('payment_type') ||
                            (string) $existingBookingVoucher->slip_reference !== $reference ||
                            (string) $existingBookingVoucher->receipt_date !== $receiptDate ||
                            round((float) $existingBookingVoucher->amount, 2) !== round((float) $rawAmount, 2) ||
                            (string) ($existingBookingVoucher->t_number ?? '') !== (string) ($t_number ?? '') ||
                            (string) ($existingBookingVoucher->bank_id ?? '') !== (string) ($bank_id ?? '') ||
                            (string) ($existingBookingVoucher->passing_date ?? '') !== (string) ($request->input('passing_date') ?? '')
                        )) {
                            throw new \DomainException('PPR_BOOKING_VOUCHER_SOURCE_CONFLICT');
                        }
                        $displayVoucherNumber = (int) ($existingBookingVoucher?->voucher_number ?: 0);
                        if ($displayVoucherNumber <= 0) {
                            if ($duplicateLedger) {
                                throw new \DomainException('PPR_EXISTING_SOURCE_HAS_NO_BOOKING_VOUCHER');
                            }
                            $displayVoucherNumber = (int)$newPprNumber;
                        }

                        $creditAccountId = ProjectHeadSubhead::availableForPosting()->where('head_accounting_id', app(\App\Services\Finance\FinancialAccountMapping::class)->head((int)$projectId,'booking.receivable'))
                            ->where('project_id', $projectId)
                            ->where('plot_id', $plotId)
                            ->where('customer_id', $customer_id)
                            ->value('id');

                        if (!$creditAccountId) {
                            Log::warning('ppr_credit_account_missing', [
                                'source_key' => $sourceKey,
                                'project_id' => $projectId,
                                'customer_id' => $customer_id,
                                'plot_id' => $plotId,
                            ]);
                            throw new \RuntimeException('Credit account ID not found.');
                        }

                        // Keep the existing receivable ledger/booking FK unchanged.
                        // The new bank/cash counterpart is a second real GL row.
                        $counterAccountId=(int)$request->input('counter_account_id',0);
                        $counterAccount=ProjectHeadSubhead::availableForPosting()
                            ->where('project_id',$projectId)
                            ->whereKey($counterAccountId)->lockForUpdate()->first();
                        if(!$counterAccount || $counterAccountId===(int)$creditAccountId){
                            throw new \DomainException('PPR_COUNTER_ACCOUNT_PROJECT_OR_COLLISION_INVALID');
                        }
                        if($isPendingBankPayment){
                            if(!DB::table('project_bank_accounts')
                                ->where('project_id',$projectId)
                                ->where('account_mapping_id',$counterAccountId)
                                ->where('is_active',1)->lockForUpdate()->exists()){
                                throw new \DomainException('PPR_VERIFIED_PROJECT_BANK_COUNTER_REQUIRED');
                            }
                        }else{
                            $cashAccount=DB::table('project_cash_accounts')->where('project_id',$projectId)->where('account_mapping_id',$counterAccountId)->where('is_active',1)->exists();
                            if(!$cashAccount){
                                throw new \DomainException('PPR_CASH_COUNTER_ACCOUNT_REQUIRED');
                            }
                        }

                        $ledgerType = 'PPR';
                        $voucherNumber = $displayVoucherNumber;

                        // All ledger rows for the same PPR reference must be
                        // considered: a foreign or duplicated row cannot be
                        // hidden by looking up only the selected customer ledger.
                        $matchingPprLedgers = Ledger::query()
                            ->where('type', 'PPR')
                            ->where('reference', $reference)
                            ->lockForUpdate()
                            ->get();
                        $receivableCandidates=$matchingPprLedgers->filter(
                            fn($row)=>(int)$row->project_head_subheads_id===(int)$creditAccountId);
                        if($matchingPprLedgers->count()>2
                            || $receivableCandidates->count()>1
                            || ($matchingPprLedgers->isNotEmpty()
                                && $receivableCandidates->count()!==1)){
                            throw new \RuntimeException('Duplicate PPR ledger postings require reconciliation.');
                        }
                        $ledger = $receivableCandidates->first();
                        if($matchingPprLedgers->count()===2){
                            $other=$matchingPprLedgers->first(
                                fn($row)=>(int)$row->id!==(int)$ledger?->id);
                            if(!$duplicateLedger
                                || !$other
                                || (int)$other->project_head_subheads_id!==$counterAccountId){
                                throw new \DomainException('Existing PPR counter posting identity mismatch.');
                            }
                            \App\Services\Finance\BalancedOriginalPprIntegrity::assert(
                                $customerLedger,$matchingPprLedgers,(int)$ledger->id);
                        }
                        if ($ledger && ((int) $ledger->customer_ledger_id !== (int) $customerLedger->id ||
                            (int) $ledger->project_head_subheads_id !== (int) $creditAccountId ||
                            (int) $ledger->is_active !== 1 ||
                            substr((string) $ledger->date, 0, 10) !== substr((string) $request->input('date'), 0, 10) ||
                            round((float) \App\Services\Finance\FinancialAmountColumns::credit($ledger,false), 2) !== round((float) str_replace(',', '', $request->input('amount')), 2) ||
                            round((float) \App\Services\Finance\FinancialAmountColumns::debit($ledger,false), 2) !== 0.0)) {
                            throw new \RuntimeException('Existing PPR ledger does not match its source voucher.');
                        }

                        if ($existingBookingVoucher && (
                            (int) $existingBookingVoucher->ledger_id !== (int) ($ledger?->id ?? 0) ||
                            (int) $existingBookingVoucher->voucher_number !== (int) ($ledger?->voucher_number ?? 0)
                        )) {
                            throw new \DomainException('PPR_BOOKING_VOUCHER_LEDGER_CONFLICT');
                        }

                        $customer = Lead::find($customer_id);
                        $plot = Plot::find($plotId);
                        $pprLedgerDetail = $this->buildPprLedgerDetail(
                            $plot,
                            $customer,
                            (int) $request->input('payment_type'),
                            $reference,
                            $request->input('date'),
                            $request->input('passing_date'),
                            $request->input('detail'),
                            $bank_id,
                            $t_number
                        );

                        if (!$ledger) {
                            $ledger = Ledger::create([
                                'customer_ledger_id' => $customerLedger->id,
                                'type' => $ledgerType,
                                'voucher_number' => $voucherNumber,
                                'type_id' => app(\App\Services\Finance\ProjectVoucherAllocator::class)
                                    ->nextLedgerId((int) $projectId, $ledgerType),
                                'project_head_subheads_id' => $creditAccountId,
                                'reference' => $reference,
                                ...\App\Services\Finance\FinancialAmountColumns::amounts('ledgers',false,'0.00',str_replace(',', '', $request->input('amount'))),
                                'is_active' => 1,
                                'date' => $request->input('date'),
                                'detail' => $pprLedgerDetail,
                                'update_by' => Auth::id(),
                                'create_by' => Auth::id(),
                                'status' => 0,
                            ]);
                        } else {
                            $ledger->update([
                                'detail' => $pprLedgerDetail,
                                'reference' => $reference,
                                'date' => $request->input('date'),
                            ]);
                        }

                        if(!$duplicateLedger){
                            Ledger::create([
                                'customer_ledger_id'=>$customerLedger->id,
                                'type'=>'PPR',
                                'voucher_number'=>$voucherNumber,
                                'type_id'=>app(\App\Services\Finance\ProjectVoucherAllocator::class)
                                    ->nextLedgerId((int)$projectId,'PPR'),
                                'project_head_subheads_id'=>$counterAccountId,
                                'reference'=>$reference,
                                ...\App\Services\Finance\FinancialAmountColumns::amounts('ledgers',false,$rawAmount,'0.00'),
                                'is_active'=>1,'date'=>$receiptDate,
                                'detail'=>$pprLedgerDetail,
                                'update_by'=>Auth::id(),
                                'create_by'=>Auth::id(),'status'=>0,
                            ]);
                        }
                        $this->syncBookingVoucherRecord($customerLedger, $ledger, $displayVoucherNumber > 0 ? $displayVoucherNumber : null);
                        // The original single-booking PPR flow must honor the
                        // same per-project approval policy as the modern writer.
                        // Keep the source and linked ledger inactive until the
                        // assigned approver decides; the booking voucher itself
                        // remains visible in the approval/history register.
                        if (!$duplicateLedger && $isPendingBankPayment) {
                            // Same project-locked database transaction as PPR
                            // source, booking-voucher and ledger creation.
                            app(\App\Services\Finance\PassedBankVoucherClaim::class)->claim(
                                $projectId,$passedMethod,$passedId,'PPR',
                                (int)$customerLedger->id,(int)Auth::id(),(float)$rawAmount,
                                \Illuminate\Support\Facades\Schema::hasColumn('finance_bank_voucher_allocations','bank_account_id')?(int)$pprFundingBank->id:null
                            );
                        }
                        if (!$duplicateLedger) {
                            $approvalPending = app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)
                                ->submitIfRequired($projectId, 'PPR', 'customer_ledger',
                                    (int)$customerLedger->id, (int)Auth::id());
                            if ($approvalPending) {
                                $customerLedger->forceFill(['is_active' => 0, 'is_approve' => 0])->save();
                                DB::table('ledgers')->where('customer_ledger_id',$customerLedger->id)
                                    ->where('type','PPR')->update(['is_active'=>0]);
                            }
                        }
                    });


                    Alert::success('Notification', 'Data <b></b> Save successfully ')->toToast()->toHtml();


                    break;

                case 'extra_charge_clearance':
                    DB::transaction(function () use ($request) {
                        app(\App\Services\Finance\ExtraChargeBankSettlement::class)
                            ->resolve($request, (int) getSelectedTown());
                    });
                    break;

                case 'extra_charge_payment':
                    DB::transaction(function () use ($request, $customer_id) {
                        $projectId = (int) getSelectedTown();
                        $chargeId = (int) $request->input('extra_charge_id');
                        $plotId = (int) $request->input('plot_id');
                        $reference = trim((string) $request->input('reference'));
                        $amount = str_replace(',', '', trim((string) $request->input('amount')));
                        $date = (string) $request->input('date', '');
                        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                        if ($projectId <= 0 || $chargeId <= 0 || $reference === '' ||
                            strlen($reference) > 100 || str_contains($reference, '#') ||
                            !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $amount) ||
                            (float) $amount <= 0 || !$parsedDate ||
                            $parsedDate->format('Y-m-d') !== $date ||
                            !in_array((int) $request->input('payment_type'), [1, 2, 3], true)) {
                            throw new \DomainException('EC_PAYMENT_INVALID_OR_UNSUPPORTED');
                        }

                        // Serialize charge creation and all cooperating settlements
                        // for this project, including concurrent first-time payments.
                        if (!Project::query()->whereKey($projectId)->lockForUpdate()->exists()) {
                            throw new \DomainException('EC_PAYMENT_PROJECT_NOT_FOUND');
                        }
                        $charge = CustomerLedger::query()
                            ->where('project_id', $projectId)
                            ->where('customer_id', $customer_id)
                            ->where('plot_id', $plotId)
                            ->where('transaction_type', 'EC')
                            ->where('is_active', 1)
                            ->whereKey($chargeId)->lockForUpdate()->first();
                        if (!$charge || \App\Services\Finance\FinancialAmountColumns::credit($charge,true) > 0) {
                            throw new \DomainException('EC_PAYMENT_CHARGE_NOT_FOUND');
                        }
                        $mapping = app(\App\Services\Finance\ExtraChargeAccounts::class)
                            ->forProject($projectId, (int) $customer_id, $plotId);
                        if (in_array((int) $request->input('payment_type'), [2, 3], true)) {
                            app(\App\Services\Finance\ExtraChargeBankSettlement::class)
                                ->recordPending($request, $charge, $projectId, $mapping, $amount, $reference, $date);
                            return;
                        }
                        $cashId = app(\App\Services\Finance\ExtraChargeAccounts::class)
                            ->settlementAccount($projectId, 'Cash');
                        if (in_array($cashId, array_values($mapping), true)) {
                            throw new \DomainException('EC_PAYMENT_CASH_ACCOUNT_CONFLICT');
                        }

                        // Each payment keeps a stable source identity. Never
                        // mutate the original charge or overwrite its ledger legs.
                        $sourceReference = 'EC_PAYMENT#' . $charge->id . '#' . $reference;
                        if (CustomerLedger::query()->where('project_id', $projectId)
                            ->where('transaction_type', 'ECP')
                            ->where('reference', $sourceReference)
                            ->lockForUpdate()->exists()) {
                            throw new \DomainException('EC_PAYMENT_ALREADY_POSTED');
                        }
                        $balance = app(\App\Services\Finance\ExtraChargeBankSettlement::class)
                            ->balances($charge);
                        if ((int) round((float) $amount * 100) > $balance['available_cents']) {
                            throw new \DomainException('EC_PAYMENT_EXCEEDS_AVAILABLE');
                        }
                        $number = app(\App\Services\Finance\ProjectVoucherAllocator::class)
                            ->next($projectId, 'ECP');
                        $payment = CustomerLedger::create([
                            'project_id' => $projectId, 'customer_id' => $customer_id,
                            'plot_id' => $plotId, 'transaction_type' => 'ECP',
                            'type_id' => $number, 'reference' => $sourceReference,
                            'date' => $date, 'payment_type' => 1,
                            ...\App\Services\Finance\FinancialAmountColumns::customerAmounts('ECP','0.00',$amount),
                            'description' => 'Extra Charge payment for EC source #' . $charge->id,
                            'is_active' => 1, 'is_approve' => 0,
                        ]);
                        app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                            $projectId, 'customer_ledger', (int) $payment->id, 'ECP', $date
                        );
                        foreach ([
                            [$cashId, $amount, '0.00'],
                            [(int) $mapping['debit_account_id'], '0.00', $amount],
                        ] as [$accountId, $in, $out]) {
                            Ledger::create([
                                'customer_ledger_id' => $payment->id,
                                'type' => 'ECP', 'type_id' => $number,
                                'voucher_number' => $number,
                                'project_head_subheads_id' => $accountId,
                                'reference' => $sourceReference,
                                ...\App\Services\Finance\TypedLedgerStorage::amounts($in,$out),
                                'date' => $date, 'detail' => 'EC payment #' . $charge->id,
                                'is_active' => 1, 'status' => 0,
                                'create_by' => Auth::id(), 'update_by' => Auth::id(),
                            ]);
                        }
                    });
                    break;

                case 'extra_charge':
                    // Only explicitly approved project + charge type mappings may
                    // post. Legacy "null" sources are not reused or mutated.
                    DB::transaction(function () use ($request, $customer_id) {
                        $projectId = (int) getSelectedTown();
                        $chargeTypeId = (int) $request->input('charge_type_id');
                        $plotId = (int) $request->input('plot_id');
                        $reference = trim((string) $request->input('reference'));
                        $amount = str_replace(',', '', trim((string) $request->input('amount')));
                        $date = (string) $request->input('date', '');
                        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $amount) ||
                            (float) $amount <= 0 || !$parsedDate ||
                            $parsedDate->format('Y-m-d') !== $date ||
                            $reference === '' || !in_array((int) $request->input('payment_type'), [0, 1], true) ||
                            trim((string) $request->input('detail')) === '' ||
                            !ChargeType::forProject($projectId)->whereKey($chargeTypeId)->exists()) {
                            throw new \DomainException('EXTRA_CHARGE_INPUT_OR_PAYMENT_UNSUPPORTED');
                        }

                        if (!Project::query()->whereKey($projectId)->lockForUpdate()->exists()) {
                            throw new \DomainException('EXTRA_CHARGE_PROJECT_NOT_FOUND');
                        }
                        $booking = Booking::query()->where('project_id', $projectId)
                            ->where('customer_id', $customer_id)->where('plot_id', $plotId)
                            ->where('status', 'active')->where('cancel_status', '0')
                            ->lockForUpdate()->get();
                        if ($booking->count() !== 1) {
                            throw new \DomainException('EXTRA_CHARGE_BOOKING_NOT_UNIQUE');
                        }
                        // Reference uniquely identifies the typed source in this
                        // project; no replay may create additional ledger legs.
                        if (CustomerLedger::query()->where('project_id', $projectId)
                            ->where('transaction_type', 'EC')->where('reference', $reference)
                            ->lockForUpdate()->exists()) {
                            throw new \DomainException('EXTRA_CHARGE_SOURCE_ALREADY_POSTED');
                        }
                        // Account creation is atomic with the typed charge.
                        // A new charge creates an outstanding receivable, not
                        // an unverified cash or bank receipt.
                        $mapping = app(\App\Services\Finance\ExtraChargeAccounts::class)
                            ->forProject($projectId, (int) $customer_id, $plotId);
                        $voucherNumber = app(\App\Services\Finance\ProjectVoucherAllocator::class)
                            ->next($projectId, 'EC');
                        $source = CustomerLedger::create([
                            'project_id' => $projectId, 'customer_id' => $customer_id,
                            'plot_id' => $plotId, 'transaction_type' => 'EC',
                            'type_id' => $voucherNumber, 'reference' => $reference,
                            'date' => $date, 'payment_type' => null,
                            ...\App\Services\Finance\FinancialAmountColumns::customerAmounts('EC',$amount,'0.00'),
                            'description' => $request->input('detail'),
                            'is_active' => 1, 'is_approve' => 0,
                        ]);
                        app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                            $projectId, 'customer_ledger', (int) $source->id, 'EC', $date
                        );
                        $detail = 'EC | ChargeType:' . $chargeTypeId .
                            ' | Booking:' . $booking->first()->id .
                            ' | ' . trim((string) $request->input('detail'));
                        foreach ([
                            [(int) $mapping['debit_account_id'], '0.00', $amount],
                            [(int) $mapping['credit_account_id'], $amount, '0.00'],
                        ] as [$accountId, $in, $out]) {
                            Ledger::create([
                                'customer_ledger_id' => $source->id,
                                'type' => 'EC', 'type_id' => $voucherNumber,
                                'voucher_number' => $voucherNumber,
                                'project_head_subheads_id' => $accountId,
                                'reference' => $reference,
                                ...\App\Services\Finance\FinancialAmountColumns::amounts('ledgers',false,$out,$in),
                                'date' => $date, 'detail' => $detail,
                                'is_active' => 1, 'status' => 0,
                                'create_by' => Auth::id(), 'update_by' => Auth::id(),
                            ]);
                        }
                    });
                    break;
            }
        } catch (\Throwable $e) {
            Log::error('Receive plot payment save failed', [
                'action' => $action,
                'user_id' => Auth::id(),
                'message' => $e->getMessage(),
            ]);

            // Keep finance error details private in production; expose the
            // exact failure during automated tests so settlement regressions
            // cannot be hidden behind the generic UI error message.
            if (app()->environment('testing')) {
                return back()->withErrors(['msg' => get_class($e) . ': ' . $e->getMessage()])->withInput();
            }

            $safeMessage = 'Unable to save the voucher right now. Please try again.';
            if ($action === 'deposit' && $e instanceof \DomainException) {
                $safeMessage = match ($e->getMessage()) {
                    'Verified source has no unambiguous active project bank posting account. Check its bank mapping in Settings.',
                    'Selected posting account does not match the verified source bank. Reselect the source.',
                    'Verified source does not belong to the selected customer.' => $e->getMessage(),
                    'PPR_VERIFIED_PROJECT_BANK_COUNTER_REQUIRED' => 'Select an active bank account configured for this project.',
                    'PPR_CASH_COUNTER_ACCOUNT_REQUIRED' => 'Select an active cash account configured for this project.',
                    default => $safeMessage,
                };
            }
            if ($action === 'extra_charge' && $e instanceof \DomainException) {
                $safeMessage = match ($e->getMessage()) {
                    'EXTRA_CHARGE_SOURCE_ALREADY_POSTED', 'FINANCE_SOURCE_DUPLICATE' =>
                        'This slip reference has already been used for an Extra Charge in the selected project. Enter a different Slip No.',
                    'EXTRA_CHARGE_BOOKING_NOT_UNIQUE' =>
                        'The selected customer and plot must have exactly one active booking in this project.',
                    'EXTRA_CHARGE_INPUT_OR_PAYMENT_UNSUPPORTED' =>
                        'Check the Extra Charge date, positive amount, charge type, slip number and description.',
                    'EC_ACCOUNT_MAPPING_INACTIVE', 'EC_ACCOUNT_SIDES_NOT_DISTINCT' =>
                        'Extra Charge accounting mappings are inactive or incomplete for this project.',
                    'VOUCHER_SOURCE_NUMBER_INVALID', 'VOUCHER_ALLOCATION_REQUIRES_TRANSACTION' =>
                        'Extra Charge number could not be reserved. Refresh the form before retrying.',
                    default => $safeMessage,
                };
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => $safeMessage], 422);
            }
            return back()->withErrors(['msg' => $safeMessage])->withInput();
        }
        $successMessage = $action === 'extra_charge_payment' ? 'Extra charge payment saved successfully.'
            : ($action === 'extra_charge' ? 'Extra charge saved successfully.' : 'Voucher saved.');
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $successMessage]);
        }
        return back()->with('success', $successMessage);
    }

    public function customer_report_display(Request $request)
    {
        // Validate the incoming request data
        $validatedData = $request->validate([
            'customer_id' => 'required',
            'action' => 'required',

        ]);

        $action = $request->input('action');
        $customer_id = $request->input('customer_id');
        $x['today'] = date("d-m-Y");

        try {
            switch ($action) {
                case 'customer_report':
                    $x['title'] = 'Customer Report';
                    $x['data'] = CustomerLedger::with('customer_list', 'plot_list', 'project_list', 'ledger')
                        ->where('project_id', getSelectedTown())
                        ->where('customer_id', $customer_id)
                        ->where('is_active', 1)
                        ->where(function ($query) {
                            $query->where('is_approve', 1)
                                ->orWhereIn('transaction_type', ['CR', 'PPR']);
                        })
                        ->when($request->input('plot_id'), function ($query) use ($request) {
                            return $query->where('plot_id', $request->input('plot_id'));
                        })
                        ->orderBy('plot_id')
                        ->orderBy('date')
                        ->orderBy('id')
                        ->get()
                        ->unique('id')
                        ->values()
                        ->map(function ($row) {
                            $ledger = $row->ledger;
                            $transactionType = strtoupper(trim((string) $row->transaction_type));
                            $typeId = trim((string) ($row->type_id ?? ''));
                            $reference = trim((string) ($row->reference ?? ''));
                            $ledgerType = trim((string) optional($ledger)->type);
                            $ledgerVoucherNumber = trim((string) (optional($ledger)->voucher_number ?? optional($ledger)->voucher));
                            $displayAmount = (float)FinancialAmountColumns::sourceMagnitude($row);
                            $paymentTypeDetails = getPaymentTypeDetails($row->payment_type);
                            $statusMeta = collect(check_status())->firstWhere('id', $row->passing_status);

                            if ($ledgerType !== '' && $ledgerVoucherNumber !== '') {
                                $voucherNumberDisplay = $ledgerType . '-' . $ledgerVoucherNumber;
                            } elseif ($transactionType === 'PPR' && $typeId !== '') {
                                $voucherNumberDisplay = 'PPR-' . $typeId;
                            } elseif ($transactionType === 'CR' && $typeId !== '') {
                                $voucherNumberDisplay = 'CR-' . $typeId;
                            } elseif ($reference !== '' && preg_match('/[A-Za-z]/', $reference)) {
                                $voucherNumberDisplay = $reference;
                            } else {
                                $voucherNumberDisplay = 'Pending #' . $row->id;
                            }

                            if ($transactionType === 'PPR') {
                                $sourceLabel = 'Received Payment';
                            } elseif ($transactionType === 'CR') {
                                $sourceLabel = 'Cash In';
                            } else {
                                $sourceLabel = $transactionType !== '' ? $transactionType : 'Entry';
                            }

                            $row->setAttribute('voucher_number_display', $voucherNumberDisplay);
                            $row->setAttribute('source_label', $sourceLabel);
                            $row->setAttribute('display_amount', $displayAmount);
                            $row->setAttribute('balance_delta', (float)FinancialAmountColumns::bookingBalanceDelta($row));
                            $row->setAttribute('payment_type_label', $paymentTypeDetails['name'] ?? '-');
                            $row->setAttribute(
                                'passing_status_label',
                                in_array((int) $row->payment_type, [2, 3], true) && $statusMeta
                                    ? ($statusMeta['name'] ?? '-')
                                    : '-'
                            );
                            $row->setAttribute(
                                'report_description',
                                trim(collect([
                                    $voucherNumberDisplay,
                                    $sourceLabel,
                                    $reference !== '' ? 'Slip: ' . $reference : null,
                                    $row->description,
                                ])->filter()->implode(' | '))
                            );

                            return $row;
                        });

                    // dd( $x['data']);
                    return view('admin.reports.bookings.customer', $x);

                    break;

                case 'booking_file':

                    $validatedData = $request->validate([
                        'plot_id' => 'required',

                    ]);

                    $plot_id = $request->input('plot_id');
                    $x['title'] = 'Payment Plan';
                    $x['data'] = $booking = Booking::with('customer', 'plot', 'project', 'bookingDetails')
                        ->where('project_id',getSelectedTown())
                        ->where('cancel_status', '0')
                        ->where('customer_id', $customer_id)
                        ->where('plot_id', $plot_id)
                        ->first();

                    // dd($x['data']);
                    return view('admin.reports.bookings.booking', $x);


                    break;

                case 'recovery_report':

                    $validatedData = $request->validate([
                        'plot_id' => 'required',

                    ]);

                    $today = Carbon::today()->toDateString();


                    $plot_id = $request->input('plot_id');
                    $x['title'] = 'Customer Recovery Report';
                    $x['data'] = Booking::with([
                        'customer',
                        'plot',
                        'project',
                        'bookingDetails' => function ($query) use ($today) {
                            $query->whereDate('due_date', '<=', $today);
                        }
                    ])
                        ->where('project_id',getSelectedTown())
                        ->where('customer_id', $customer_id)
                        ->where('cancel_status', '0')
                        ->where('plot_id', $plot_id)
                        ->first();

                    // dd($x['data']);
                    abort_unless($x['data'],404);
                    $report=app(\App\Services\Booking\BookingRecoveryReport::class);
                    $x['actual_recovery']=$report->currentReceipts($x['data'])->reduce(fn($sum,$receipt)=>bcadd($sum,(string)FinancialAmountColumns::credit($receipt,true),2),'0.00');
                    $x['transferred_credit']=$report->transferredCredit($x['data']);
                    $sumAmountOut=bcadd($x['actual_recovery'],$x['transferred_credit'],2);
                    // dd($sumAmountOut);

                    $x['recovery'] = $sumAmountOut;
                    $x['total_recovery'] = $sumAmountOut;

                    return view('admin.reports.bookings.customer_recovery', $x);


                    break;

                case 'recovery_report_details':

                    $validatedData = $request->validate([
                        'plot_id' => 'required',
                    ]);

                    $today = Carbon::today()->toDateString();
                    $plot_id = $request->input('plot_id');

                    $x['title'] = 'Customer Payment Report';
                    $booking = Booking::with([
                        'customer',
                        'plot',
                        'project',
                        'bookingDetails' => function ($query) use ($today) {
                            $query->whereDate('due_date', '<=', $today);
                        }
                    ])
                        ->where('project_id',getSelectedTown())
                        ->where('customer_id', $customer_id)
                        ->where('cancel_status', '0')
                        ->where('plot_id', $plot_id)
                        ->first();
                    $x['data'] = $booking;

                    abort_unless($booking,404);
                    $customerLedgers=app(\App\Services\Booking\BookingRecoveryReport::class)->currentReceipts($booking);
                    $bookingDetails = BookingDetail::where('booking_id', $booking->id)->whereDate('due_date', '<=', $today)->get();

                    $customer_ledger_record = [];
                    $shift=app(\App\Services\Booking\BookingRecoveryReport::class)->transferredCredit($booking);
                    if(bccomp($shift,'0',2)>0){
                        $transfer=\App\Services\Booking\TransferSettlementStore::forBooking((int)$booking->project_id,(int)$booking->id)->last();
                        $customer_ledger_record[]=['date'=>$transfer->transfer_date,'details'=>'TR-'.$transfer->transfer_number.' Transferred credit','debit'=>0,'credit'=>$shift];
                    }

                    // Combine data from $customerLedgers and $bookingDetails


                    foreach ($bookingDetails as $detail) {
                        $customer_ledger_record[] = [
                            'date' => $detail->due_date, // Assuming `due_date` is the date field in the `BookingDetail` model
                            'details' => $detail->installment_details, // Provide a description for booking details
                            'debit' => $detail->amount,
                            'credit' => 0,
                        ];
                    }

                    foreach ($customerLedgers as $ledger) {
                        $customer_ledger_record[] = [
                            'date' => $ledger->date, // Assuming `date` is a column in the `CustomerLedger` model
                            'details' => 'Slip:' . $ledger->reference . ' ' . $ledger->description, // Assuming `details` is a column in the `CustomerLedger` model
                            'debit' => FinancialAmountColumns::debit($ledger,true),
                            'credit' => FinancialAmountColumns::credit($ledger,true),
                        ];
                    }

                    // Sort the combined array by date
                    usort($customer_ledger_record, function ($a, $b) {
                        return strtotime($a['date']) - strtotime($b['date']);
                    });


                    return view('admin.reports.bookings.customer_recovery_by_details', array_merge($x, ['customer_ledger_record' => $customer_ledger_record]));

                    break;

                case 'customer_ledger':

                    $validatedData = $request->validate([
                        'plot_id' => 'required',
                    ]);

                    $today = Carbon::today()->toDateString();
                    $plot_id = $request->input('plot_id');

                    $x['title'] = 'Customer Payment Report';
                    $booking = Booking::with([
                        'customer',
                        'plot',
                        'project',
                        'bookingDetails' => function ($query) use ($today) {
                            $query->whereDate('due_date', '<=', $today);
                        }
                    ])
                        ->where('project_id',getSelectedTown())
                        ->where('customer_id', $customer_id)
                        ->where('cancel_status', '0')
                        ->where('plot_id', $plot_id)
                        ->first();
                    $x['data'] = $booking;

                    abort_unless($booking,404);
                    $customerLedgers=app(\App\Services\Booking\BookingRecoveryReport::class)->currentReceipts($booking);
                    $bookingDetails = BookingDetail::where('booking_id', $booking->id)->get();

                    $customer_ledger_record = [];
                    $shift=app(\App\Services\Booking\BookingRecoveryReport::class)->transferredCredit($booking);
                    if(bccomp($shift,'0',2)>0){
                        $transfer=\App\Services\Booking\TransferSettlementStore::forBooking((int)$booking->project_id,(int)$booking->id)->last();
                        $customer_ledger_record[]=['date'=>$transfer->transfer_date,'details'=>'TR-'.$transfer->transfer_number.' Transferred credit','debit'=>0,'credit'=>$shift];
                    }

                    // Combine data from $customerLedgers and $bookingDetails


                    foreach ($bookingDetails as $detail) {
                        $customer_ledger_record[] = [
                            'date' => $detail->due_date, // Assuming `due_date` is the date field in the `BookingDetail` model
                            'details' => $detail->installment_details, // Provide a description for booking details
                            'debit' => $detail->amount,
                            'credit' => 0,
                        ];
                    }

                    foreach ($customerLedgers as $ledger) {
                        $customer_ledger_record[] = [
                            'date' => $ledger->date, // Assuming `date` is a column in the `CustomerLedger` model
                            'details' => 'Slip:' . $ledger->reference . ' ' . $ledger->description, // Assuming `details` is a column in the `CustomerLedger` model
                            'debit' => FinancialAmountColumns::debit($ledger,true),
                            'credit' => FinancialAmountColumns::credit($ledger,true),
                        ];
                    }

                    // Sort the combined array by date
                    usort($customer_ledger_record, function ($a, $b) {
                        return strtotime($a['date']) - strtotime($b['date']);
                    });


                    return view('admin.reports.bookings.customer_recovery_by_details', array_merge($x, ['customer_ledger_record' => $customer_ledger_record]));

                    break;
            }
        } catch (\Exception $e) {
            return back()->withErrors(['msg' => $e->getMessage()]);
        }
    }

    public function fatch_voucher(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
        ]);

        $dataList = CustomerLedger::with(['customer_list', 'plot_list', 'project_list', 'ledger'])
            ->where('id', $request->id)
            ->where('project_id', getSelectedTown())
            ->first();

        if (!$dataList) {
            return response()->json([
                'status' => Response::HTTP_NOT_FOUND,
                'message' => 'Voucher not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        $customer = $dataList->customer_list;
        $plot = $dataList->plot_list;
        $project = $dataList->project_list;
        $ledger = $dataList->ledger;
        $approvalStatusLabel = $this->approvalStatusLabel((int) $dataList->is_approve);
        $clearanceStatusLabel = $this->clearanceStatusLabel((int) $dataList->payment_type, $dataList->passing_status);
        if ($dataList->transaction_type==='EC' && Ledger::query()->where('customer_ledger_id',$dataList->id)
            ->where('is_active',1)->whereHas('projectHeadSubhead',fn($q)=>$q->where('project_id',(int)getSelectedTown()))->exists()) {
            $approvalStatusLabel='Posted';
        }
        $displayVoucherNumber=app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)
            ->lookup((int)getSelectedTown(),'customer_ledger',(int)$dataList->id)
            ?? ((int)$dataList->type_id>0 ? $dataList->transaction_type.'-'.(int)$dataList->type_id : null);

        return response()->json([
            'status' => Response::HTTP_OK,
            'message' => 'Voucher loaded successfully.',
            'data' => [
                'id' => $dataList->id,
                'date' => $dataList->date,
                'reference' => $dataList->reference,
                'display_voucher_number' => $displayVoucherNumber,
                ...FinancialAmountColumns::read($dataList,FinancialAmountColumns::sourceDebitFirst((string)$dataList->transaction_type)),
                'amount'=>FinancialAmountColumns::sourceMagnitude($dataList),
                'transaction_type' => $dataList->transaction_type,
                'description' => $dataList->description,
                'payment_type' => $dataList->payment_type,
                'payment_type_label' => $dataList->transaction_type === 'EC'
                    ? 'Outstanding Charge'
                    : getPaymentTypeDetails($dataList->payment_type)['name'],
                't_number' => $dataList->t_number,
                'bank_id' => $dataList->bank_id,
                'bank_name' => $dataList->bank_id ? getBankNameById($dataList->bank_id) : null,
                'passing_date' => $dataList->passing_date,
                'status' => $dataList->is_approve,
                'status_label' => approveStatus($dataList->is_approve),
                'approval_status_label' => $approvalStatusLabel,
                'clearance_status_label' => $clearanceStatusLabel,
                'combined_status_label' => $approvalStatusLabel . ' / ' . $clearanceStatusLabel,
                'created_at' => optional($dataList->created_at)->format('Y-m-d H:i:s'),
                'customer' => [
                    'id' => $customer?->id,
                    'name' => trim(($customer?->first_name ?? '') . ' ' . ($customer?->last_name ?? '')),
                    'relate' => $customer?->relate,
                    'father_name' => $customer?->father_name,
                    'phone_number' => $customer?->phone_number,
                    'mobile_number' => $customer?->mobile_number,
                    'nic_number' => $customer?->nic_number,
                    'home_address' => $customer?->home_address,
                ],
                'plot' => [
                    'id' => $plot?->id,
                    'name' => $plot?->name,
                    'type' => $plot?->type,
                    'size' => $plot?->size,
                    'unit' => $plot?->unit,
                ],
                'project' => [
                    'id' => $project?->id,
                    'name' => $project?->project,
                ],
                'ledger' => [
                    'id' => $ledger?->id,
                    'type' => $ledger?->type,
                    'voucher_number' => $ledger?->voucher_number ?? $ledger?->voucher ?? null,
                    'reference' => $ledger?->reference,
                    ...($ledger?\App\Services\Finance\CanonicalLedgerProjection::readById((int)$ledger->id):['debit'=>null,'credit'=>null]),
                    'detail' => $ledger?->detail,
                    'date' => $ledger?->date,
                ],
            ]
        ], Response::HTTP_OK);
    }

    public function printCashIn($id)
    {
        $x['voucher'] = $customerLedger = CustomerLedger::with([
            'bookingVoucher',
            'customer_list',
            'plot_list',
            'project_list',
            'ledger.projectHeadSubhead.project',
            'ledger.projectHeadSubhead.subheadAccounting',
            'ledger.projectHeadSubhead.plot',
        ])
            ->where('id', $id)
            ->where('project_id', getSelectedTown())
            ->firstOrFail();
        $projectId = (int) getSelectedTown();
        $x['displayNumber'] = app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)
            ->lookup($projectId, 'customer_ledger', (int) $customerLedger->id)
            ?: (($customerLedger->transaction_type ?: 'PPR') . '-' . ($customerLedger->type_id ?: $id));

        $x['transferMarks'] = [];
        if (\App\Services\Booking\TransferSettlementStore::available()) {
            foreach(\App\Services\Booking\TransferSettlementStore::forReceipt($projectId,(int)$customerLedger->id)->where('old_customer_id',$customerLedger->customer_id) as $settlement) {
                foreach(json_decode($settlement->source_receipts,true,512,JSON_THROW_ON_ERROR) as $receipt){
                    if((int)($receipt['source_id']??0)===(int)$customerLedger->id && bccomp($receipt['shifted_amount'],'0',2)>0){
                        $new=Lead::where('project_id',$projectId)->find($settlement->new_customer_id);
                        $x['transferMarks'][]='Transferred to '.trim(($new?->first_name??'').' '.($new?->last_name??'')).' | TR-'.$settlement->transfer_number.' | Rs. '.$receipt['shifted_amount'];
                    }
                }
            }
        }
        $today = Carbon::today()->toDateString();

        $bookingQuery = Booking::withTrashed()->where('project_id',$projectId)->where('customer_id',$customerLedger->customer_id)
            ->where('plot_id',$customerLedger->plot_id);
        $linkedId=$customerLedger->bookingVoucher?->booking_id;
        $matches=$bookingQuery->when($linkedId,fn($q)=>$q->whereKey($linkedId))->get();
        $booking=$matches->count()===1?$matches->first():null;

        if (!$booking) {
            $x['balance'] = 0;
            $x['balances'] = 0;

            return view('admin.booking.print_receive', $x);
        }

        $ledgerAmountIn=0;
        $report=app(\App\Services\Booking\BookingRecoveryReport::class);
        $ledgerAmountOut=(float)bcadd($report->currentReceipts($booking)->reduce(fn($sum,$receipt)=>bcadd($sum,(string)FinancialAmountColumns::credit($receipt,true),2),'0.00'),$report->transferredCredit($booking),2);

        $allBookingAmount = (float) BookingDetail::where('booking_id', $booking->id)
            ->sum('amount');

        $dueBookingAmount = (float) BookingDetail::where('booking_id', $booking->id)
            ->whereDate('due_date', '<=', $today)
            ->sum('amount');

        $x['balance'] = $allBookingAmount + $ledgerAmountIn - $ledgerAmountOut;

        $x['balances'] = $dueBookingAmount + $ledgerAmountIn - $ledgerAmountOut;

        return view('admin.booking.print_receive', $x);
    }

    private function getNextBookingVoucherNumberForProject(int $projectId, string $voucherSeries = 'PPR'): int
    {
        return $this->resolveNextBookingVoucherNumber($projectId, $voucherSeries, false);
    }

    private function allocateNextBookingVoucherNumber(int $projectId, string $voucherSeries = 'PPR'): int
    {
        if ($voucherSeries === 'PPR') {
            return app(\App\Services\Finance\ProjectVoucherAllocator::class)
                ->nextBookingReceipt($projectId);
        }
        return $this->resolveNextBookingVoucherNumber($projectId, $voucherSeries, true);
    }

    private function resolveNextBookingVoucherNumber(int $projectId, string $voucherSeries, bool $lockRows): int
    {
        $bookingVoucherQuery = BookingVoucher::query()
            ->where('project_id', $projectId)
            ->where('voucher_series', $voucherSeries)
            ->whereNotNull('voucher_number')
            ->where('voucher_number', '>', 0);

        if ($lockRows) {
            $bookingVoucherQuery->lockForUpdate();
        }

        $bookingVoucherNumbers = $bookingVoucherQuery->pluck('voucher_number');

        $ledgerQuery = Ledger::query()
            ->join('project_head_subheads', 'project_head_subheads.id', '=', 'ledgers.project_head_subheads_id')
            ->where('project_head_subheads.project_id', $projectId)
            ->where('ledgers.type', $voucherSeries)
            ->whereNotNull('ledgers.voucher_number')
            ->where('ledgers.voucher_number', '>', 0);

        if ($lockRows) {
            $ledgerQuery->lockForUpdate();
        }

        $ledgerNumbers = $ledgerQuery->pluck('ledgers.voucher_number');

        $numbers = $bookingVoucherNumbers->merge($ledgerNumbers)
            ->map(fn($number) => (int) $number)
            ->filter(fn(int $number) => $number > 0)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $nextNumber = 1;

        foreach ($numbers as $number) {
            if ($number !== $nextNumber) {
                break;
            }

            $nextNumber++;
        }

        return $nextNumber;
    }

    private function syncBookingVoucherRecord(CustomerLedger $customerLedger, ?Ledger $ledger = null, ?int $fallbackVoucherNumber = null): BookingVoucher
    {
        $ledger = $ledger ?: $customerLedger->ledger;
        $existingBookingVoucher = BookingVoucher::where('customer_ledger_id', $customerLedger->id)
            ->lockForUpdate()
            ->first();
        $bookingId = Booking::where('project_id', $customerLedger->project_id)
            ->where('customer_id', $customerLedger->customer_id)
            ->where('plot_id', $customerLedger->plot_id)
            ->where('cancel_status', '0')
            ->latest('id')
            ->value('id');

        $voucherSeries = $ledger?->type ?? $customerLedger->transaction_type;
        $voucherNumber = $ledger?->voucher_number ?? $fallbackVoucherNumber ?? $customerLedger->type_id;

        if ((string) $customerLedger->transaction_type === 'PPR') {
            $voucherSeries = $existingBookingVoucher?->voucher_series
                ?? (($ledger && (string) $ledger->type === 'PPR') ? 'PPR' : $customerLedger->transaction_type);
            $voucherNumber = $existingBookingVoucher?->voucher_number
                ?? (($ledger && (string) $ledger->type === 'PPR') ? $ledger->voucher_number : ($fallbackVoucherNumber ?? $customerLedger->type_id));
        }

        return BookingVoucher::updateOrCreate(
            ['customer_ledger_id' => $customerLedger->id],
            [
                'booking_id' => $bookingId,
                'ledger_id' => $ledger?->id,
                'project_id' => $customerLedger->project_id,
                'customer_id' => $customerLedger->customer_id,
                'plot_id' => $customerLedger->plot_id,
                'voucher_series' => $voucherSeries,
                'voucher_number' => $voucherNumber,
                'slip_reference' => $customerLedger->reference,
                'payment_type' => $customerLedger->payment_type,
                'amount' => FinancialAmountColumns::credit($customerLedger,FinancialAmountColumns::sourceDebitFirst((string)$customerLedger->transaction_type)),
                'receipt_date' => $customerLedger->date,
                'description' => $customerLedger->description,
                'bank_id' => $customerLedger->bank_id,
                't_number' => $customerLedger->t_number,
                'passing_date' => $customerLedger->passing_date,
                'is_active' => $customerLedger->is_active,
                'is_approve' => $customerLedger->is_approve,
                'create_by' => $existingBookingVoucher?->create_by ?? $ledger?->create_by ?? Auth::id(),
                'update_by' => Auth::id(),
            ]
        );
    }

    private function normalizeDecimalString($amount, int $scale = 2): string
    {
        $normalized = str_replace(',', '', trim((string) $amount));

        if ($normalized === '' || $normalized === '.') {
            return number_format(0, $scale, '.', '');
        }

        $negative = str_starts_with($normalized, '-');
        if ($negative) {
            $normalized = substr($normalized, 1);
        }

        [$integerPart, $fractionPart] = array_pad(explode('.', $normalized, 2), 2, '');
        $integerPart = ltrim(preg_replace('/\D/', '', $integerPart), '0');
        $fractionPart = preg_replace('/\D/', '', $fractionPart);

        if ($integerPart === '') {
            $integerPart = '0';
        }

        $fractionPart = substr(str_pad($fractionPart, $scale, '0'), 0, $scale);
        $result = $integerPart . '.' . $fractionPart;

        return $negative && $result !== '0.' . str_repeat('0', $scale) ? '-' . $result : $result;
    }

    private function formatPlotLabel(?Plot $plot, ?int $plotType = null): string
    {
        if (!$plot) {
            return 'Unknown Plot';
        }

        $resolvedType = $plotType;
        if ($resolvedType === null && isset($plot->type) && is_numeric($plot->type)) {
            $resolvedType = (int) $plot->type;
        }

        $prefix = $resolvedType !== null ? $this->plotTypePrefix($resolvedType, (string) ($plot->name ?? '')) : '';
        $plotName = trim((string) ($plot->name ?? ''));

        return 'Plot ' . trim($prefix . $plotName);
    }

    private function formatPartyName(?Lead $customer): string
    {
        $name = trim((string) (($customer?->first_name ?? '') . ' ' . ($customer?->last_name ?? '')));

        return $name !== '' ? $name : 'Unknown Customer';
    }

    private function paymentMethodLabel(int $paymentType): string
    {
        return match ($paymentType) {
            2 => 'online transfer',
            3 => 'cheque',
            default => 'cash',
        };
    }

    private function paymentInstrumentLabel(int $paymentType): ?string
    {
        return match ($paymentType) {
            2 => 'Txn',
            3 => 'Chq',
            default => null,
        };
    }

    private function paymentMethodCode(int $paymentType): string
    {
        return match ($paymentType) {
            2 => 'Online',
            3 => 'Cheque',
            default => 'Cash',
        };
    }

    private function appendDetailPart(array &$parts, string $label, $value): void
    {
        $normalized = trim((string) $value);
        if ($normalized === '') {
            return;
        }

        $parts[] = $label . ': ' . $normalized;
    }

    private function buildPprLedgerDetail(
        ?Plot $plot,
        ?Lead $customer,
        int $paymentType,
        ?string $reference,
        ?string $receiptDate,
        ?string $passingDate,
        ?string $narration,
        $bankId = null,
        ?string $instrumentNumber = null,
        ?int $plotType = null
    ): string {
        $parts = ['PPR'];
        $this->appendDetailPart($parts, 'Plot', $plot ? $this->formatPlotLabel($plot, $plotType) : null);
        $this->appendDetailPart($parts, 'Cust', $customer ? $this->formatPartyName($customer) : null);
        $this->appendDetailPart($parts, 'Method', $this->paymentMethodCode($paymentType));

        $bankName = $bankId ? trim((string) getBankNameById($bankId)) : '';
        if (in_array($paymentType, [2, 3], true)) {
            $this->appendDetailPart($parts, 'Bank', $bankName);
            $this->appendDetailPart($parts, $paymentType === 2 ? 'Txn' : 'Chq', $instrumentNumber);
            $this->appendDetailPart($parts, 'Pass', $passingDate);
        }

        $this->appendDetailPart($parts, 'Ref', $reference);
        $this->appendDetailPart($parts, 'Date', $receiptDate);
        $this->appendDetailPart($parts, 'Note', $narration);

        return implode(' | ', $parts);
    }

    private function approvalStatusLabel(int $status): string
    {
        return match ($status) {
            1 => 'Approved',
            2 => 'Rejected',
            default => 'Pending Approval',
        };
    }

    private function clearanceStatusLabel(int $paymentType, $passingStatus): string
    {
        if (!in_array($paymentType, [2, 3], true)) {
            return 'Posted';
        }

        return match (is_null($passingStatus) ? null : (int) $passingStatus) {
            1 => 'Passed',
            2 => 'Returned',
            3 => 'Bounced',
            0 => 'Pending Clearance',
            default => 'Posted',
        };
    }


    /**
     * A brand-new booking always has its initial BO/SV accounting. Such a
     * booking is removable only if exactly that balanced initial posting
     * exists and nothing has ever been received or linked to its plot.
     * Preserve source IDs and audit history by deactivating, never deleting GL.
     */
    private function archiveUnpaidBookingSale(Booking $booking, int $projectId): void
    {
        $related=CustomerLedger::query()->where('project_id',$projectId)
            ->where('customer_id',$booking->customer_id)
            ->where('plot_id',$booking->plot_id)->lockForUpdate()->get();
        $sv=JournalVoucher::query()->where('project_id',$projectId)
            ->where('type','SV')->where('reference','BOOKING-'.$booking->id)
            ->lockForUpdate()->first();
        if($related->isEmpty()&&!$sv){
            // An absent source header does not prove the booking was unpaid.
            // Preserve even inactive orphan legs on the customer/plot account.
            $relatedMapIds=ProjectHeadSubhead::query()->where('project_id',$projectId)
                ->where('customer_id',$booking->customer_id)
                ->where('plot_id',$booking->plot_id)->pluck('id');
            if(Ledger::query()->whereIn('project_head_subheads_id',$relatedMapIds)->lockForUpdate()->get(['id'])->isNotEmpty()){
                throw new \DomainException('Booking has linked ledger history. Use Booking Cancellation.');
            }
            return;
        }
        if($related->count()!==1||!$sv||$related->first()->transaction_type!=='Bo'
            ||(int)$related->first()->is_active!==1
            ||(float)FinancialAmountColumns::credit($related->first(),true)!==0.0
            ||bccomp((string)FinancialAmountColumns::debit($related->first(),true),(string)$booking->total_price,2)!==0){
            throw new \DomainException('Booking has dependent financial history. Use Booking Cancellation.');
        }
        $bo=$related->first();
        $legs=Ledger::query()->where('customer_ledger_id',$bo->id)
            ->where('type','SV')->where('type_id',$sv->id)
            ->where('is_active',1)->lockForUpdate()->get();
        $details=JournalVoucherDetail::query()->where('journal_voucher_id',$sv->id)
            ->lockForUpdate()->get();
        if($legs->count()!==2||$details->count()!==2
            ||Ledger::query()->where('customer_ledger_id',$bo->id)->count()!==2
            ||$legs->pluck('journal_voucher_detail_id')->unique()->count()!==2
            ||$legs->pluck('journal_voucher_detail_id')->sort()->values()->all()
                !==$details->pluck('id')->sort()->values()->all()
            ||bccomp((string)$legs->sum(fn($leg)=>FinancialAmountColumns::debit($leg,true)),(string)$booking->total_price,2)!==0
            ||bccomp((string)$legs->sum(fn($leg)=>FinancialAmountColumns::credit($leg,true)),(string)$booking->total_price,2)!==0
            ||bccomp((string)$details->sum('debit'),(string)$booking->total_price,2)!==0
            ||bccomp((string)$details->sum('credit'),(string)$booking->total_price,2)!==0){
            throw new \DomainException('Original SV is not an isolated balanced booking posting.');
        }
        // No unrelated ledger may use a customer/plot-scoped account.
        $relatedMapIds=ProjectHeadSubhead::query()->where('project_id',$projectId)
            ->where('customer_id',$booking->customer_id)
            ->where('plot_id',$booking->plot_id)->pluck('id');
        if(Ledger::query()->whereIn('project_head_subheads_id',$relatedMapIds)
            ->whereNotIn('id',$legs->pluck('id'))->exists()){
            throw new \DomainException('Booking has linked ledger history. Use Booking Cancellation.');
        }
        $now=now();
        Ledger::query()->whereIn('id',$legs->pluck('id'))->update(['is_active'=>0,'updated_at'=>$now]);
        CustomerLedger::query()->whereKey($bo->id)->update(['is_active'=>0,'updated_at'=>$now]);
        foreach($details as $detail)$detail->delete();
        $sv->delete();
    }

    public function destroy_booking(Request $request)
    {
        $projectId = (int) getSelectedTown();
        $data = $request->validate(['booking_id' => ['required','integer','min:1'], 'confirm_plot_number'=>['nullable','string','max:255']]);

        return DB::transaction(function () use ($data, $projectId) {
            DB::table('projects')->where('id',$projectId)->lockForUpdate()->firstOrFail();
            $booking = Booking::query()
                ->where('project_id', $projectId)
                ->lockForUpdate()
                ->findOrFail((int) $data['booking_id']);

            abort_if($booking->lifecycle_status==='approved',409,'Approved booking requires reviewed cancellation, not archive.');
            $plot = Plot::query()->where('project_id',$projectId)->lockForUpdate()->find($booking->plot_id);
            abort_unless($plot && isset($data['confirm_plot_number']) &&
                trim((string)$data['confirm_plot_number']) === trim((string)$plot->name),422,'Enter the exact plot number to confirm deletion.');
            // Only the untouched initial BO/SV is eligible for same-source
            // archive; all other financial history requires cancellation.
            $linkedBookingVoucherExists = BookingVoucher::query()
                ->where(function ($query) use ($booking, $projectId) {
                    $query->where('booking_id', $booking->id)
                        ->orWhere(function ($sourceQuery) use ($booking, $projectId) {
                            $sourceQuery->where('project_id', $projectId)
                                ->where('customer_id', $booking->customer_id)
                                ->where('plot_id', $booking->plot_id);
                        });
                })
                ->exists();
            if ($linkedBookingVoucherExists) {
                return response()->json([
                    'error'=>'booking_has_financial_history',
                    'message'=>'Booking has linked receipts/vouchers. Use Booking Cancellation.',
                ],409);
            }
            try {
                // The only allowed financial history is the automatic,
                // untouched BO/SV pair written during Booking creation.
                $this->archiveUnpaidBookingSale($booking,$projectId);
            } catch (\DomainException $exception) {
                return response()->json([
                    'error'=>'booking_has_financial_history',
                    'message'=>$exception->getMessage(),
                ],409);
            }

            if ($plot) {
                $history = json_decode($plot->plot_history, true) ?? [];
                $history[] = [
                    'booking_id' => $booking->id,
                    'customer_id' => $booking->customer_id,
                    'plot_id' => $booking->plot_id,
                    'plot_size' => $booking->plot_size,
                    'plot_rate' => $booking->plot_rate,
                    'total_price' => $booking->total_price,
                    'broker_id' => $booking->broker_id,
                    'booking_date' => $booking->booking_date,
                    'name' => optional($booking->customer)->first_name . ' ' . optional($booking->customer)->last_name,
                    'deleted_at' => now(),
                ];
                $plot->update(['sold' => 0, 'plot_history' => json_encode($history)]);
            }

            $booking->delete();
            return response()->json(['message' => 'Booking deleted successfully.']);
        });
    }

    public function cancel(Request $request)
    {
        // dd($request);
        $bookingId = (int) ($request->input('booking_id') ?: $request->id);

        $validator = Validator::make($request->all(), [
            'booking_id' => 'nullable', // we read it manually
            'action_type' => 'required|in:payment_not_received,plot_purchase,re_sale,resale',
            'reason' => 'nullable|string|max:2000',
            'cancel_effect' => 'required|in:charge_customer,give_profit,none',
            'deduction_amount' => 'nullable|string', // fixed amount or percentage input
            'adjustment_method' => 'nullable|in:fixed,percentage',
            'expected_received_amount'=>'nullable|required_with:expected_net_amount,expected_refund_payable|regex:/^\d{1,10}(?:\.\d{1,2})?$/D',
            'expected_net_amount'=>'nullable|required_with:expected_received_amount,expected_refund_payable|regex:/^\d{1,10}(?:\.\d{1,2})?$/D',
            'expected_refund_payable'=>'nullable|required_with:expected_received_amount,expected_net_amount|regex:/^\d{1,10}(?:\.\d{1,2})?$/D',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->input('action_type') === 'resale') $request->merge(['action_type'=>'re_sale']);
        if($request->input('action_type')==='payment_not_received' && $request->input('cancel_effect')==='give_profit'){
            return response()->json(['message'=>'Payment not received does not allow Customer Profit.'],422);
        }
        // Do not allow permissive decimal normalization to turn malformed
        // cancellation adjustments into valid financial postings.
        $rawAdjustment = trim((string) $request->input('deduction_amount', ''));
        if ($request->input('cancel_effect') === 'none' && $rawAdjustment !== '' &&
            !in_array($rawAdjustment, ['0', '0.0', '0.00'], true)) {
            return response()->json(['message' => 'Cancellation adjustment conflicts with effect.'], 422);
        }
        if ($request->input('cancel_effect') !== 'none' &&
            $rawAdjustment !== '' &&
            (!preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D', str_replace(',', '', $rawAdjustment)))) {
            return response()->json(['message' => 'Invalid cancellation adjustment.'], 422);
        }

        try {
            DB::transaction(function () use ($request, $bookingId) {

                $userId = Auth::id();

                // Lock booking row to avoid double cancellation posting
                $projectId = (int) getSelectedTown();
                DB::table('projects')->where('id',$projectId)->lockForUpdate()->firstOrFail();
                $booking = Booking::where('id', $bookingId)
                    ->where('project_id', $projectId)
                    ->lockForUpdate()->firstOrFail();

                // If already canceled, don’t repost ledgers (idempotency)
                if ((string) $booking->cancel_status === '1') {
                    return;
                }
                abort_if($booking->cancel_posted_at!==null,409,'Recorded cancellation requires reconciliation before any further action.');
                $refundSummary=null;$current=null;
                if ($booking->lifecycle_status === 'approved') {
                    $this->authorizeLifecycleProject($request);
                    abort_unless(trim((string)$request->reason) !== '', 422, 'Cancellation reason is required.');
                    abort_unless($request->user()->can('approve booking draft'), 403, 'Booking cancellation approval permission required.');
                    $current=\App\Services\Booking\BookingCurrentSale::state($booking,true);
                    // Even an unpaid approved booking owns an actual sale journal and must reverse it.
                    $paid=$current['paid'];
                    abort_if(count($paid['excluded_pending_ids'])>0,409,'Resolve pending receipts before cancellation.');
                    \App\Services\Booking\DraftLifecycle::assertReviewVersion($booking,(string)$request->input('expected_version',''));
                    $method=(string)$request->input('adjustment_method','fixed');
                    $input=$this->pvMoneyToDecimal2($request->input('deduction_amount'));
                    $amount=\App\Services\Booking\CancellationAmounts::adjustment($paid['paid_to_date'],(string)$request->cancel_effect,$method,$input);
                    $refundSummary=\App\Services\Booking\CancellationAmounts::calculate(
                        (string)$booking->total_price,$paid['paid_to_date'],(string)$request->cancel_effect,$amount);
                    $refundSummary['adjustment_method']=$method;
                    $refundSummary['adjustment_input']=$input;
                    $refundSummary['receipt_ids']=$paid['counted_receipt_ids'];
                    $refundSummary['original_journal_id']=$current['journal_id'];
                    $refundSummary['original_customer_account_id']=$current['customer_account_id'];
                    $refundSummary['original_sale_account_id']=$current['sales_account_id'];
                    $refundSummary['cash_paid']=$current['cash_paid'];
                    $refundSummary['transferred_credit']=$current['transferred_credit'];
                }

                // A pre-existing cancellation posting with an unmarked booking is
                // a reconciliation conflict. Never change booking/plot state and
                // then return early while leaving the source ledger ambiguous.
                if (Ledger::query()
                        ->where('reference', $booking->id)
                        ->where('detail', 'like', 'CANCEL#' . $booking->id . '%')
                        ->exists()) {
                    throw new \DomainException('CANCEL_PRIOR_POSTING_CONFLICT');
                }

                // A posted historical BOOKING sale must be reversed using its
                // validated exact account and current owner, for any action.
                if($refundSummary===null && JournalVoucher::withTrashed()->where('project_id',$projectId)->where('type','SV')
                    ->where('reference','BOOKING-'.$booking->id)->exists()){
                    $current=\App\Services\Booking\BookingCurrentSale::state($booking,true);
                }
                if($refundSummary===null && $current===null && $request->input('action_type')!=='payment_not_received'){
                    abort(409,'Original booking sale is missing. Reconcile it before cancellation.');
                }

                // No-payment cancellation must not silently hide an existing
                // financial source; paid bookings require the reversal workflow.
                if ($refundSummary===null && $current===null && $request->input('action_type') === 'payment_not_received') {
                    $hasCustomerSource = CustomerLedger::query()
                        ->where('project_id', $projectId)
                        ->where('customer_id', $booking->customer_id)
                        ->where('plot_id', $booking->plot_id)
                        ->exists();
                    $hasBookingVoucher = BookingVoucher::query()
                        ->where(function ($query) use ($booking, $projectId) {
                            $query->where('booking_id', $booking->id)
                                ->orWhere(function ($source) use ($booking, $projectId) {
                                    $source->where('project_id', $projectId)
                                        ->where('customer_id', $booking->customer_id)
                                        ->where('plot_id', $booking->plot_id);
                                });
                        })->exists();
                    $hasLedger = Ledger::query()
                        ->whereHas('projectHeadSubhead', function ($query) use ($booking, $projectId) {
                            $query->where('project_id', $projectId)
                                ->where('customer_id', $booking->customer_id)
                                ->where('plot_id', $booking->plot_id);
                        })->exists();
                    if ($hasCustomerSource || $hasBookingVoucher || $hasLedger) {
                        throw new \DomainException('CANCEL_NO_PAYMENT_HAS_FINANCIAL_HISTORY');
                    }
                }

                // Resolve actual received amount for legacy cancellation adjustments. A
                // financial history without attributable receipts fails closed.
                $legacySummary=null;
                if($refundSummary===null){
                    $method=(string)$request->input('adjustment_method','fixed');
                    $input=$this->pvMoneyToDecimal2($request->input('deduction_amount'));
                    $paid=$current['paid']??app(\App\Services\Booking\BookingPaidAmountResolver::class)->resolve($booking,true);
                    abort_if(count($paid['excluded_pending_ids'])>0,409,'Resolve pending receipts before cancellation.');
                    $amount=\App\Services\Booking\CancellationAmounts::adjustment($paid['paid_to_date'],(string)$request->cancel_effect,$method,$input);
                    $legacySummary=\App\Services\Booking\CancellationAmounts::calculate((string)$booking->total_price,$paid['paid_to_date'],(string)$request->cancel_effect,$amount);
                    $legacySummary['adjustment_method']=$method;
                    $legacySummary['adjustment_input']=$input;
                }

                $quote=$refundSummary??$legacySummary;
                foreach(['expected_received_amount'=>'paid','expected_net_amount'=>'net_amount','expected_refund_payable'=>'refund_payable'] as $field=>$key){
                    abort_if($request->filled($field) && bccomp((string)$request->input($field),$quote[$key],2)!==0,409,'Payment position changed. Reopen cancellation to verify the new calculation.');
                }

                // Lock plot row too (consistent state)
                $plot = Plot::where('id', $booking->plot_id)->where('project_id', $projectId)->lockForUpdate()->first();
                if ($booking->lifecycle_status === 'approved') {
                    abort_unless($plot && $plot->sold && !$plot->holdPlots()->exists(), 409, 'Plot custody changed.');
                    abort_if(Booking::where('project_id',$projectId)->where('plot_id',$booking->plot_id)->where('cancel_status','0')->where('id','<>',$booking->id)->exists(),409,'Another active booking owns this plot.');
                }

                // Update plot history + reset sold
                if ($plot) {
                    $history = json_decode($plot->plot_history, true) ?? [];
                    $history[] = [
                        'booking_id' => $booking->id,
                        'customer_id' => $booking->customer_id,
                        'plot_id' => $booking->plot_id,
                        'plot_size' => $booking->plot_size,
                        'plot_rate' => $booking->plot_rate,
                        'total_price' => $booking->total_price,
                        'broker_id' => $booking->broker_id,
                        'booking_date' => $booking->booking_date,
                        'name' => optional($booking->customer)->first_name . ' ' . optional($booking->customer)->last_name,
                        'father_name' => optional($booking->customer)->father_name,
                        'cnic' => optional($booking->customer)->nic_number,
                        'phone_number' => optional($booking->customer)->phone_number,
                        'cancel_reason' => $request->reason,
                        'deleted_at' => now(),
                    ];

                    $plot->update([
                        'sold' => 0,
                        'plot_history' => json_encode($history),
                    ]);
                }
                $effect = $request->input('cancel_effect');
                $saleAmount = $this->pvMoneyToDecimal2($booking->total_price); // from DB
                $adjustment = ($refundSummary??$legacySummary)['adjustment']; // verified server-side
                // Mark booking canceled
                $booking->update([
                    'cancel_status' => '1',
                    'cancel_type' => $request->action_type === 're_sale' ? 'resale' : $request->action_type,
                    'reason' => $request->reason,

                    // still store effect + amounts if you want (optional)
                    'cancel_effect' => $effect,
                    'cancel_sale_amount' => $saleAmount,
                    'cancel_adjustment_amount' => $adjustment,
                    'cancel_net_amount' => ($refundSummary??$legacySummary)['refund_payable'],
                    'cancel_posted_at' => now(),
                ]);
                $booking->refresh();
                abort_unless((string)$booking->cancel_status==='1',409,'Cancellation status could not be persisted.');
                /**
                 * If payment was not received, we only cancel plot/booking and stop here.
                 * (No financial reversals)
                 */
                // A genuine unposted/no-payment cancellation ends after booking
                // and plot state changes; it must never emit a refund or SV.
                if ($refundSummary===null && $current===null && $request->input('action_type') === 'payment_not_received') {
                    return;
                }

                // ========= Accounting =========

                // Sale amount from DB (trusted)
                $effect = $request->cancel_effect; // charge_customer | give_profit
                $sale = $this->pvMoneyToDecimal2($booking->total_price); // "5000000.00"
                $adj = ($refundSummary??$legacySummary)['adjustment']; // verified server-side


                if (bccomp($adj, '0.00', 2) < 0) {
                    throw new \Exception('Invalid adjustment amount.');
                }

                // Compute customer credit and system postings
                if ($effect === 'charge_customer') {
                    // fine: customer refund = sale - fine
                    if (bccomp($adj, $sale, 2) === 1) {
                        throw new \Exception('Deduction cannot be greater than sale amount.');
                    }
                    $customerCredit = bcsub($sale, $adj, 2);
                } else {
                    // profit: customer refund = sale + profit
                    $customerCredit = bcadd($sale, $adj, 2);
                }

                if($refundSummary!==null){
                    $reversal=\App\Services\Booking\CancellationAmounts::reversal($refundSummary);
                    $customerCredit=$reversal['customer_credit'];
                }
                // Resolve plot label (for detail)
                $plotName = Plot::where('id', $booking->plot_id)->value('name') ?: '';
                $plotPrefix = $this->plotTypePrefix((int) $booking->plot_type, $plotName); // "R-" / "C-" if not already present
                $customerName = trim(optional($booking->customer)->first_name . ' ' . optional($booking->customer)->last_name);
                $cancelReference = 'CANCEL-' . $booking->id . '-' . strtoupper($request->action_type);
                $cancelDescription = 'Cancellation (' . match($request->action_type){'payment_not_received'=>'Payment not received','plot_purchase'=>'Plot Purchase',default=>'ReSale'} . '): Plot ' . $plotPrefix . $plotName . ', ' . ($customerName ?: 'Customer') . ', sale value ' . $sale;

                if($effect!=='none'){
                    $summary=$refundSummary??$legacySummary;
                    $cancelDescription.=', '.($effect==='give_profit'?'Customer Profit':'Deduction').' '.$adj
                        .' ('.$summary['adjustment_method'].($summary['adjustment_method']==='percentage'?' '.$summary['adjustment_input'].'%':'').')';
                }

                // Customer pivot (must exist)
                $phsCustomer = ProjectHeadSubhead::where('project_id', $booking->project_id)
                    ->whereKey($current['customer_account_id'])
                    ->where('plot_id', $booking->plot_id)
                    ->where('customer_id', $booking->customer_id)
                    ->first();

                if (!$phsCustomer) {
                    throw new \Exception('Customer account pivot not found for cancellation.');
                }

                // System accounts under Project Sale (head=16)
                $totalSaleId=(int)$current['sales_account_id'];
                if($refundSummary!==null)abort_unless((int)$totalSaleId===(int)$refundSummary['original_sale_account_id'] && (int)$phsCustomer->id===(int)$refundSummary['original_customer_account_id'],409,'Original sale account mapping changed.');
                // Marker to avoid duplicates (optional but safe)
                $marker = 'CANCEL#' . $booking->id;
                $alreadyPosted = Ledger::where('reference', $booking->id)
                    ->where('detail', 'like', $marker . '%')
                    ->exists();

                if ($alreadyPosted) {
                    throw new \DomainException('CANCEL_PRIOR_POSTING_CONFLICT');
                }
                $cancelDate=now()->toDateString();
                $salesVoucher = $this->createSalesVoucher([
                    'project_id' => (int) $booking->project_id,
                    'reference' => $cancelReference,
                    'date' => $cancelDate,
                    'description' => $cancelDescription,
                    'total_amount' => $sale,
                    'source_type' => 'CANCEL',
                    'source_id' => $booking->id,
                ]);
                $this->recordSalesVoucherEntry($salesVoucher, [
                    'account_id' => $totalSaleId,
                    'reference' => $booking->id,
                    'debit'=>$sale,'credit'=>0,'legacy_debit_first'=>$refundSummary!==null,
                    'date' => $cancelDate,
                    'description' => $marker . " | " . $cancelDescription,
                    'update_by' => $userId,
                    'create_by' => $userId,
                    'status' => 0,
                ]);

                // 2) Credit Customer (CR in) = customerCredit
                // (Optional customer_ledger record if you want to track customer side too)
                $cl = CustomerLedger::create([
                    'date' => $cancelDate,
                    'customer_id' => $booking->customer_id,
                    'project_id' => $booking->project_id,
                    'transaction_type' => 'CR',
                    ...FinancialAmountColumns::amounts('customer_ledger',$refundSummary!==null,0,$customerCredit),
                    ...($refundSummary!==null?['reference'=>'DA-CANCEL-'.$booking->id,'plot_id'=>$booking->plot_id,'is_active'=>1,'is_approve'=>1,'type_id'=>get_new_typeID('CR')]:[]),
                    'description' => $cancelDescription,
                ]);
                app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                    (int) $booking->project_id, 'customer_ledger', (int) $cl->id, 'CR',
                    Carbon::parse($cancelDate)->toDateString()
                );
                $this->recordSalesVoucherEntry($salesVoucher, [
                    'account_id' => $phsCustomer->id,
                    'reference' => $booking->id,
                    'customer_ledger_id' => $cl->id,
                    'debit'=>0,'credit'=>$customerCredit,'legacy_debit_first'=>$refundSummary!==null,
                    'date' => $cancelDate,
                    'description' => $marker . " | " . $cancelDescription,
                    'update_by' => $userId,
                    'create_by' => $userId,
                    'status' => 0,
                ]);

                // 3) Post fine/profit system side
                if (bccomp($adj, '0.00', 2) === 1 && $effect != 'none') {
                    if ($effect === 'charge_customer') {
                        // Fine: credit Deduction account (CR in) = fine
                        $deductionAccId = $this->bookingSystemAccount((int)$booking->project_id,'booking.deduction');
                        $this->recordSalesVoucherEntry($salesVoucher, [
                            'account_id' => $deductionAccId,
                            'reference' => $booking->id,
                            'debit'=>0,'credit'=>$adj,'legacy_debit_first'=>$refundSummary!==null,
                            'date' => $cancelDate,
                            'description' => $marker . " | Deduction Credit | " . $cancelDescription,
                            'update_by' => $userId,
                            'create_by' => $userId,
                            'status' => 0,
                        ]);
                    } else {
                        // Profit: debit Party Profit (SV out) = profit
                        $partyProfitAccId = \App\Services\Booking\BookingSalesAccounts::customerProfit((int)$booking->project_id,(int)$booking->plot_type);
                        $this->recordSalesVoucherEntry($salesVoucher, [
                            'account_id' => $partyProfitAccId,
                            'reference' => $booking->id,
                            'debit'=>$adj,'credit'=>0,'legacy_debit_first'=>$refundSummary!==null,
                            'date' => $cancelDate,
                            'description' => $marker . " | Customer Profit Debit | " . $cancelDescription,
                            'update_by' => $userId,
                            'create_by' => $userId,
                            'status' => 0,
                        ]);
                    }
                }
                $this->syncSalesVoucherTotals($salesVoucher);
                if($refundSummary!==null){
                    $salesVoucher->forceFill(['status'=>'approved'])->save();
                    $batch=app(\App\Services\Finance\PostingGateway::class)->postSalesVoucher($projectId,(int)$salesVoucher->id,'booking-cancel-'.hash('sha256',$projectId.':'.$booking->id),(int)$userId);
                    $refundSummary['batch_id']=$batch;
                    $refundSummary['sale_account_id']=$totalSaleId;
                    $refundSummary['adjustment_account_id']=$deductionAccId??$partyProfitAccId??null;
                    $booking->cancel_net_amount=$refundSummary['refund_payable'];
                    $booking->save();
                    $crmAudit=\App\Models\BookingEditAudit::create([
                        'booking_id'=>$booking->id,'project_id'=>$projectId,'user_id'=>$userId,
                        'operation'=>'final_cancellation','reason'=>$request->reason,
                        'old_values'=>['sale'=>$sale,'paid'=>$refundSummary['paid']],
                        'new_values'=>$refundSummary+['customer_credit_source_id'=>$cl->id,'journal_id'=>$salesVoucher->id,'customer_account_id'=>$phsCustomer->id],
                        'old_total'=>$sale,'new_total'=>'0.00','delta'=>bcsub('0',$sale,2),'journal_voucher_id'=>$salesVoucher->id,
                    ]);
            app(\App\Services\Booking\DealerCrmActivity::class)->booking((int)$booking->project_id,(int)$booking->id,(int)$crmAudit->id,'sale cancelled',(int)$userId);
                    $this->reverseLifecycleResaleAllocation($booking);
                    app(\App\Services\Booking\FinalBookingRefund::class)->state($booking);
                }
                if($refundSummary===null && Schema::hasTable('booking_edit_audits')){
                    \App\Models\BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$projectId,'user_id'=>$userId,
                        'operation'=>'legacy_cancellation','reason'=>$request->reason,'new_values'=>$legacySummary+['journal_id'=>$salesVoucher->id,'customer_account_id'=>$phsCustomer->id,'sale_account_id'=>$totalSaleId,'adjustment_account_id'=>$deductionAccId??$partyProfitAccId??null],
                        'old_total'=>$sale,'new_total'=>'0.00','delta'=>bcsub('0',$sale,2),'journal_voucher_id'=>$salesVoucher->id]);
                }
                // Move the exact ledger identity, never copy/rewrite ledger rows. Refund reconciliation uses pivot ID, not its head.
                $phsCustomer->update(['head_accounting_id'=>\App\Services\Booking\BookingSalesAccounts::oldBuyerHead((int)$booking->project_id)]);
            });

            return response()->json(['message' => 'Booking canceled successfully.']);
        } catch (\Throwable $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface || $e instanceof \Illuminate\Validation\ValidationException) throw $e;
            if ($e instanceof \DomainException && in_array($e->getMessage(), [
                'CANCEL_NO_PAYMENT_HAS_FINANCIAL_HISTORY',
                'CANCEL_PRIOR_POSTING_CONFLICT',
                'PAYMENT_ATTRIBUTION_REQUIRED',
                'TRANSFER_HISTORY_RECONCILIATION_REQUIRED',
                'TRANSFER_ADJUSTMENT_RECONCILIATION_REQUIRED',
                'FINAL_RECEIPT_POSTING_RECONCILIATION_REQUIRED',
            ], true)) {
                return response()->json([
                    'error' => 'cancellation_requires_financial_reversal',
                    'message' => 'This booking has financial history and requires a reviewed reversal.',
                ], 409);
            }
            Log::error('Booking cancel failed', [
                'booking_id' => $bookingId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Cancellation failed',
            ], 500);
        }
    }
    private function pvMoneyToDecimal2($value): string
    {
        $raw = str_replace(',', '', (string) ($value ?? '0'));
        $raw = trim($raw);

        // keep only digits + dot
        $raw = preg_replace('/[^0-9.]/', '', $raw);
        if ($raw === '' || $raw === '.')
            return '0.00';

        // normalize to 2 decimals
        if (strpos($raw, '.') === false) {
            return $raw . '.00';
        }

        [$a, $b] = array_pad(explode('.', $raw, 2), 2, '0');
        $b = substr($b . '00', 0, 2);

        return ($a === '' ? '0' : $a) . '.' . $b;
    }


    public function chargeTypeStore(Request $request)
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:150'],
        ]);
        $project=(int)getSelectedTown();
        $charge = DB::transaction(function () use ($project,$input) {
            abort_unless(DB::table('projects')->where('id',$project)->lockForUpdate()->exists(),403);
            $name=trim($input['name']);
            if ($name==='') throw ValidationException::withMessages(['name'=>'Enter a charge type name.']);
            if (ChargeType::forProject($project)->whereRaw('LOWER(TRIM(name)) = ?',[mb_strtolower($name)])->exists()) {
                throw ValidationException::withMessages(['name'=>'Charge type already exists in this project.']);
            }
            // The selected project is server-owned and locked above. Never
            // accept membership from the request or reuse another project's type.
            $charge=new ChargeType(['name'=>$name]);
            $charge->project_ids=[$project];
            $charge->save();
            return $charge;
        });
        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'id' => $charge->id,
                'name' => $charge->name,
                'message' => 'Charge type saved.',
            ]);
        }
        return back();
    }
}
