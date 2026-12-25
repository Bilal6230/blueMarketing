<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BookingLifecycleUiSecurityContractTest extends TestCase
{
    public function test_lifecycle_endpoints_require_shared_project_guard(): void
    {
        $controller=file_get_contents(dirname(__DIR__,2).'/app/Http/Controllers/BookingController.php');
        foreach(['draftDirectory','draftTransition','draftAdvance','updateDraft','draftBankAttribution','finalReceipt','finalRefund','finalPaymentState','bookingHistory'] as $method){
            $start=strpos($controller,'public function '.$method.'(');
            self::assertNotFalse($start);
            self::assertStringContainsString('$this->authorizeLifecycleProject($request);',substr($controller,$start,600));
        }
        self::assertStringContainsString("->can('read booking')",$controller);
        self::assertStringContainsString("->hasRole('superadmin')",$controller);
        self::assertStringContainsString('Recorded cancellation requires reconciliation before any further action.',$controller);
    }

    public function test_mutation_forms_keep_pending_submission_guard(): void
    {
        $root=dirname(__DIR__,2).'/resources/views/admin/booking/';
        $draft=file_get_contents($root.'drafts.blade.php');
        $sales=file_get_contents($root.'index.blade.php');
        self::assertStringContainsString("data('saving',true)",$draft);
        self::assertStringContainsString("removeData('saving')",$draft);
        self::assertStringContainsString('data("saving",true)',$sales);
        self::assertStringContainsString("can('approve booking draft')",$sales);
        self::assertStringContainsString('js/booking-cancellation.js',$sales);
        $cancellation=file_get_contents(dirname(__DIR__,2).'/public/js/booking-cancellation.js');
        self::assertStringContainsString('Refresh and check booking status before retrying.',$cancellation);
        self::assertStringContainsString('if(saving||',$cancellation);
        self::assertStringContainsString('saving=true;render();',$cancellation);
        self::assertStringContainsString('if(!confirmed){finish();return;}',$cancellation);
    }
}
