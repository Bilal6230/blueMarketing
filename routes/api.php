<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\V1\Mobile\MobileAttendanceController;
use App\Http\Controllers\Api\V1\Mobile\MobileApprovalController;
use App\Http\Controllers\Api\V1\Mobile\MobileAuthController;
use App\Http\Controllers\Api\V1\Mobile\MobileCrmController;
use App\Http\Controllers\Api\V1\Mobile\MobileDashboardController;
use App\Http\Controllers\Api\V1\Mobile\MobileProjectController;
use App\Http\Controllers\Api\V1\Mobile\MobileReportsController;
use App\Http\Controllers\Api\V1\Mobile\MobileStockController;
use App\Http\Controllers\Api\V1\Mobile\MobileTaskController;
use App\Http\Controllers\Api\V1\Mobile\MobileNotificationController;


/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Hikvision HTTP Listening intake: device-specific credential, no user session/CSRF.
// Rate-limited even for unauthenticated attempts; never expose through GET.
Route::post('/v1/attendance/push/{device}/{token}', [\App\Http\Controllers\Api\AttendancePushController::class, 'receive'])
    ->whereNumber('device')->where('token', '[a-f0-9]{64}')
    ->middleware('throttle:60,1')
    ->name('api.attendance.push');

// Meta callback: independent inbound switch; no session or outbound delivery grant.
Route::post('/v1/crm/email/inbound',[\App\Http\Controllers\CrmEmailController::class,'receive'])->middleware('throttle:30,1')->name('api.crm.email.inbound');
Route::get('/v1/whatsapp/webhook', [\App\Http\Controllers\Api\WhatsAppWebhookController::class, 'verify'])
    ->name('api.whatsapp.webhook.verify');
Route::post('/v1/whatsapp/webhook', [\App\Http\Controllers\Api\WhatsAppWebhookController::class, 'receive'])
    ->name('api.whatsapp.webhook.receive');

Route::get('/v1/crm/capture/meta',[\App\Http\Controllers\Api\CrmCaptureController::class,'verify'])->middleware('throttle:30,1');
Route::post('/v1/crm/capture/meta',[\App\Http\Controllers\Api\CrmCaptureController::class,'meta'])->middleware('throttle:60,1');
Route::post('/v1/crm/capture/website/{connector}',[\App\Http\Controllers\Api\CrmCaptureController::class,'website'])->where('connector','[a-z0-9_-]{1,64}')->middleware('throttle:30,1');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware(\App\Http\Middleware\RecordAuthenticationAudit::class.':login')->name('api.auth.login');
Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware(\App\Http\Middleware\RecordAuthenticationAudit::class.':logout')->name('api.auth.logout');
Route::post('/project/booking/detail', [ProjectController::class, 'bookingByid'])->middleware(['form.token.auth','throttle:60,1']);

Route::post('/project/booking/list', [ProjectController::class, 'bookingList'])->middleware(['form.token.auth','throttle:60,1']);


Route::middleware('form.token.auth')->group(function () {
    Route::post('/leads/active', [LeadController::class, 'activeLeads']);
    Route::post('/leads/summary', [LeadController::class, 'leadSummary']);
    Route::post('/project/booking/summary', [ProjectController::class, 'bookingDetails']);
});

Route::prefix('v1/mobile')->group(function () {
    Route::get('app-branding', [\App\Http\Controllers\EmployeeAppBrandingController::class, 'show'])
        ->middleware('throttle:120,1');
    Route::get('app-branding/assets/{slot}/{sha}', [\App\Http\Controllers\EmployeeAppBrandingController::class, 'asset'])
        ->where(['slot'=>'logo|high|medium|normal|error','sha'=>'[a-f0-9]{64}'])->middleware('throttle:120,1')->name('mobile.branding.asset');
    Route::post('auth/login', [MobileAuthController::class, 'login'])
        ->middleware(['throttle:5,1', \App\Http\Middleware\RecordAuthenticationAudit::class.':login'])->name('mobile.auth.login');

    Route::middleware(['auth:sanctum', \App\Http\Middleware\RecordActivityAudit::class, \App\Http\Middleware\AuthorizeMobileEmployee::class])->group(function () {
        Route::get('auth/me', [MobileAuthController::class, 'me']);
        Route::post('auth/logout', [MobileAuthController::class, 'logout'])
            ->withoutMiddleware(\App\Http\Middleware\RecordActivityAudit::class)
            ->middleware(\App\Http\Middleware\RecordAuthenticationAudit::class.':logout')->name('mobile.auth.logout');
        Route::get('projects', [MobileProjectController::class, 'index']);
        Route::get('employees', [\App\Http\Controllers\Api\V1\Mobile\MobileEmployeeController::class, 'index']);
        Route::post('profile', [\App\Http\Controllers\Api\V1\Mobile\MobileProfileController::class, 'update'])->middleware('throttle:20,1,mobile-profile:');
        Route::post('profile/password', [\App\Http\Controllers\Api\V1\Mobile\MobileProfileController::class, 'password'])->middleware('throttle:5,1,mobile-password:');
        Route::get('profile/avatar', [\App\Http\Controllers\Api\V1\Mobile\MobileProfileController::class, 'avatar'])->name('mobile.profile.avatar');
        Route::get('dashboard', [MobileDashboardController::class, 'index']);

        Route::prefix('tasks')->group(function () {
            Route::get('/', [MobileTaskController::class, 'index']);
            Route::get('summary', [MobileTaskController::class, 'summary']);
            Route::get('{task}', [MobileTaskController::class, 'show'])->whereNumber('task');
            Route::patch('{task}/status', [MobileTaskController::class, 'status'])->whereNumber('task');
            Route::post('{task}/collaboration', [MobileTaskController::class, 'collaboration'])->whereNumber('task');
            Route::get('{task}/evidence/{attachment}', [MobileTaskController::class, 'evidence'])->whereNumber('task')->whereUuid('attachment')->name('mobile.tasks.evidence');

            Route::post('{task}/timer', [MobileTaskController::class, 'timer'])->whereNumber('task');
        });

        Route::prefix('notifications')->group(function () {
            Route::get('/', [MobileNotificationController::class, 'index']);
            Route::get('unread-count', [MobileNotificationController::class, 'count']);
            Route::get('realtime', [MobileNotificationController::class, 'realtime']);
            Route::post('channel-auth', [MobileNotificationController::class, 'channelAuth'])->middleware('throttle:60,1');
            Route::post('read-all', [MobileNotificationController::class, 'readAll']);
            Route::get('{notification}', [MobileNotificationController::class, 'show'])->whereUuid('notification');
            Route::patch('{notification}/read', [MobileNotificationController::class, 'update'])->whereUuid('notification');
        });

        Route::post('devices', [MobileNotificationController::class, 'registerDevice'])->middleware('throttle:20,1');
        Route::delete('devices/current', [MobileNotificationController::class, 'removeDevice']);

        Route::prefix('crm')->group(function () {
            Route::get('catalog', [MobileCrmController::class, 'catalog']);
            Route::get('summary', [MobileCrmController::class, 'summary']);
            Route::get('leads', [MobileCrmController::class, 'index']);
            Route::post('leads', [MobileCrmController::class, 'store']);
            Route::get('leads/{lead}', [MobileCrmController::class, 'show']);
            Route::put('leads/{lead}', [MobileCrmController::class, 'update']);
            Route::post('leads/{lead}/follow-up', [MobileCrmController::class, 'followUp']);
            Route::get('leads/{lead}/history', [MobileCrmController::class, 'history']);
            Route::get('leads/{lead}/pipeline',[MobileCrmController::class,'pipeline']);
            Route::post('leads/{lead}/pipeline',[MobileCrmController::class,'pipelineTransition']);
            Route::post('leads/{lead}/pipeline/decision/{pending}',[MobileCrmController::class,'pipelineDecision'])->whereNumber('pending');
            Route::post('leads/{lead}/activities', [MobileCrmController::class, 'activity']);
            Route::get('leads/{lead}/activities/{work}/attachment', [MobileCrmController::class, 'activityAttachment'])->whereNumber('work');
            Route::post('leads/{lead}/assign', [MobileCrmController::class, 'assign']);
            Route::post('leads/{lead}/share', [MobileCrmController::class, 'shareAccess']);
            Route::post('leads/{lead}/access-request', [MobileCrmController::class, 'requestAccess']);
            Route::get('observations',[\App\Http\Controllers\CrmObservationController::class,'mobileIndex']);
            Route::post('observations',[\App\Http\Controllers\CrmObservationController::class,'mobileStore']);
            Route::delete('observations/{id}',[\App\Http\Controllers\CrmObservationController::class,'mobileDestroy'])->whereNumber('id');
            Route::post('discontinue',[\App\Http\Controllers\CrmDiscontinueController::class,'mobileStore']);
            Route::post('discontinue/{id}/decision/{decision}',[\App\Http\Controllers\CrmDiscontinueController::class,'mobileDecide'])->whereNumber('id');
            Route::post('discontinue/{id}/reopen',[\App\Http\Controllers\CrmDiscontinueController::class,'mobileReopen'])->whereNumber('id');
            Route::get('delegations',[\App\Http\Controllers\CrmDelegationController::class,'mobileIndex']);
            Route::post('delegations',[\App\Http\Controllers\CrmDelegationController::class,'mobileStore']);
            Route::delete('delegations/{id}',[\App\Http\Controllers\CrmDelegationController::class,'mobileDestroy'])->whereNumber('id');
        });

        Route::prefix('attendance')->group(function () {
            Route::get('staff/today', [MobileAttendanceController::class, 'staffToday']);
            Route::post('staff/check-in', [MobileAttendanceController::class, 'staffCheckIn']);
            Route::post('staff/check-out', [MobileAttendanceController::class, 'staffCheckOut']);
            Route::get('staff/history', [MobileAttendanceController::class, 'staffHistory']);
            Route::get('staff/summary', [MobileAttendanceController::class, 'staffSummary']);

            Route::get('labour', [MobileAttendanceController::class, 'labourIndex']);
            Route::post('labour/mark', [MobileAttendanceController::class, 'markLabour']);
            Route::get('labour/report', [MobileAttendanceController::class, 'labourReport']);
            Route::get('labour/payment-summary', [MobileAttendanceController::class, 'labourPaymentSummary']);
        });

        Route::prefix('stock')->group(function () {
            Route::get('meta', [MobileStockController::class, 'meta']);
            Route::get('items', [MobileStockController::class, 'items']);
            Route::get('parties', [MobileStockController::class, 'parties']);
            Route::get('entries', [MobileStockController::class, 'entries']);
            Route::get('entries/{entry}', [MobileStockController::class, 'entryDetail'])
                ->whereNumber('entry');
            Route::post('entries/in', [MobileStockController::class, 'storeIn']);
            Route::post('entries/out', [MobileStockController::class, 'storeOut']);
            Route::post('finance/{kind}/{sourceId}/approve', [MobileStockController::class, 'approveFinance'])
                ->where('kind', 'stock_entry|stock_bill')->whereNumber('sourceId')
                ->middleware('permission:can approve');
            Route::get('report', [MobileStockController::class, 'report']);
        });

        Route::prefix('reports')->group(function () {
            Route::get('inventory', [MobileReportsController::class, 'inventory']);
            Route::get('projects', [MobileReportsController::class, 'projects']);
            Route::get('projects/{project}', [MobileReportsController::class, 'projectDetail'])
                ->whereNumber('project');
            Route::get('projects/{project}/plots', [MobileReportsController::class, 'projectPlots'])
                ->whereNumber('project');
            Route::get('projects/{project}/bookings', [MobileReportsController::class, 'projectBookings'])
                ->whereNumber('project');
            Route::get('projects/{project}/recovery', [MobileReportsController::class, 'projectRecovery'])
                ->whereNumber('project');
            Route::get('projects/{project}/customers', [MobileReportsController::class, 'projectCustomers'])
                ->whereNumber('project');
        });

        Route::prefix('approvals')->group(function () {
            Route::get('summary', [MobileApprovalController::class, 'summary']);
            Route::get('/', [MobileApprovalController::class, 'index']);
            Route::get('{approval}/preview', [MobileApprovalController::class, 'preview'])
                ->whereNumber('approval');
            Route::post('{approval}/approve', [MobileApprovalController::class, 'approve'])
                ->whereNumber('approval');
            Route::post('{approval}/reject', [MobileApprovalController::class, 'reject'])
                ->whereNumber('approval');
            Route::get('{approval}', [MobileApprovalController::class, 'show'])
                ->whereNumber('approval');
        });
    });
});



Route::get('/test', function () {
    return "API is working!";
});

/*
| Unified finance API endpoints. Authentication, project scope and finance
| permissions are enforced on every request.
*/
{
    Route::middleware(['auth:sanctum', 'throttle:30,1', \App\Http\Middleware\RecordActivityAudit::class])
        ->prefix('finance/projects/{projectId}')
        ->group(function (): void {
            $controller = \App\Http\Controllers\Api\Finance\FinanceApiController::class;
            Route::get('postings', [$controller, 'lines'])->whereNumber('projectId');
            Route::get('sources/{kind}/{sourceId}/readiness', [$controller, 'sourceReadiness'])
                ->whereNumber('projectId')->whereNumber('sourceId')
                ->where('kind', 'journal|sales|cash|customer|commission|booking|labour|stock_entry|stock_bill');
            Route::get('voucher-register/export', [$controller, 'exportVoucherRegister'])
                ->whereNumber('projectId');
            Route::get('voucher-register', [$controller, 'voucherRegister'])
                ->whereNumber('projectId');
            Route::get('summary', [$controller, 'summary'])->whereNumber('projectId');
            Route::get('trial-balance', [$controller, 'trialBalance'])->whereNumber('projectId');
            Route::get('trial-balance/export', [$controller, 'exportTrialBalance'])
                ->whereNumber('projectId');
            Route::get('accounts/{accountId}/statement/export', [$controller, 'exportAccountStatement'])
                ->whereNumber('projectId')->whereNumber('accountId');
            Route::get('accounts/{accountId}/statement', [$controller, 'accountStatement'])
                ->whereNumber('projectId')->whereNumber('accountId');
            Route::post('postings', [$controller, 'post'])->whereNumber('projectId');
            Route::post('bank-transfers', [$controller, 'bankTransfer'])->whereNumber('projectId');
            Route::post('plot-receipts', [$controller, 'plotReceipt'])->whereNumber('projectId');
            Route::get('plot-receipts/{receiptId}', [$controller, 'plotReceipt'])
                ->whereNumber('projectId')->whereNumber('receiptId');
            Route::get('plot-receipts/{receiptId}/plots/{plotId}/print', [$controller, 'plotReceiptPrint'])
                ->whereNumber('projectId')->whereNumber('receiptId')->whereNumber('plotId');
            Route::post('plot-purchases', [$controller, 'plotPurchase'])->whereNumber('projectId');
            Route::get('plot-purchases/{purchaseId}', [$controller, 'plotPurchase'])
                ->whereNumber('projectId')->whereNumber('purchaseId');
            Route::post('plot-vouchers/{kind}/{sourceId}/void', [$controller, 'voidPlotVoucher'])
                ->whereNumber('projectId')->whereNumber('sourceId')
                ->where('kind', 'plot_receipt|plot_purchase');
            Route::post('reversals', [$controller, 'reverse'])->whereNumber('projectId');
            Route::post('commission-drafts/{action}/{sourceId?}', [$controller, 'commissionDraft'])
                ->whereNumber('projectId')->whereNumber('sourceId')
                ->where('action', 'create|update|cancel|approve');
            Route::post('vouchers/{kind}/{sourceId}/void', [$controller, 'voidVoucher'])
                ->whereNumber('projectId')->whereNumber('sourceId')
                ->where('kind', 'journal|commission');
        });
}


// CRM-040: dedicated explicitly scoped Sanctum tokens, no session or wildcard access.
Route::middleware(['auth:sanctum','throttle:30,1'])->prefix('v1/crm/integration/{project}/{adapter}')
    ->where(['project'=>'[0-9]+','adapter'=>'pos|ecommerce|distribution'])->group(function(){
        Route::post('customers',[\App\Http\Controllers\Api\CrmIntegrationController::class,'map'])->name('api.crm.integration.map');
        Route::get('references',[\App\Http\Controllers\Api\CrmIntegrationController::class,'references'])->name('api.crm.integration.references');
        Route::post('webhook',[\App\Http\Controllers\Api\CrmIntegrationController::class,'webhook'])->name('api.crm.integration.webhook');
        Route::get('logs',[\App\Http\Controllers\Api\CrmIntegrationController::class,'logs'])->name('api.crm.integration.logs');
    });
