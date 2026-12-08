<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class ExtraChargeSharedFeedbackContractTest extends TestCase
{
    public function test_extra_charge_mutations_use_shared_confirmation_and_outcomes(): void
    {
        $view = file_get_contents(dirname(__DIR__, 3).'/resources/views/admin/booking/extra_charge.blade.php');
        self::assertIsString($view);
        self::assertStringNotContainsString('Swal.fire(', $view);
        self::assertStringNotContainsString('window.toastr', $view);
        self::assertStringContainsString('$.blueUiFeedback.confirm(', $view);
        self::assertStringContainsString('$.blueUiFeedback.failure(', $view);
        self::assertStringContainsString('$.blueValidationFeedback.showErrors(', $view);
        self::assertStringContainsString('id="fvcExtraCashEditForm" novalidate', $view);
        self::assertStringContainsString('id="fvcExtraCashDeleteSubmit"', $view);
    }

    public function test_extra_charge_initial_rows_remain_canonical_cell_skeletons(): void
    {
        $view = file_get_contents(dirname(__DIR__, 3).'/resources/views/admin/booking/extra_charge.blade.php');
        self::assertIsString($view);
        self::assertStringContainsString('id="extraChargeInitialSkeleton"', $view);
        self::assertStringContainsString('admin.partials.table-skeleton-rows', $view);
        self::assertStringContainsString("'rowCount' => 10", $view);
    }

    public function test_all_extra_charge_creation_and_collection_writes_use_shared_confirmation_and_feedback(): void
    {
        $adapter = file_get_contents(dirname(__DIR__, 3).'/public/js/finance-voucher-header-filters.js');
        self::assertIsString($adapter);
        self::assertStringContainsString('function confirmExtraSubmit($entry,options,onSaved)', $adapter);
        self::assertStringContainsString('$.blueUiFeedback.validate($entry)', $adapter);
        self::assertStringContainsString("title:'Save Charge Type?'", $adapter);
        self::assertStringContainsString("title:'Save Extra Charge?'", $adapter);
        self::assertStringContainsString("title:'Record Extra Charge Payment?'", $adapter);
        self::assertStringContainsString('$.blueUiFeedback.failure($entry,xhr,message)', $adapter);
        self::assertStringNotContainsString('bmExtraConfirmModal', $adapter);
    }
}
