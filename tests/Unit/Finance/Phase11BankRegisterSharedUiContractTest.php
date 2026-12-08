<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class Phase11BankRegisterSharedUiContractTest extends TestCase
{
    public function test_bank_registers_use_canonical_skeletons_and_server_side_choice_filters(): void
    {
        $root = dirname(__DIR__, 3);
        $adapter = file_get_contents($root.'/public/js/finance-voucher-heading-columns.js');

        self::assertStringContainsString('widget.choices(', $adapter);
        self::assertStringContainsString("choiceInputs[field].val(values.length===choices.length?", $adapter);
        self::assertStringContainsString("choiceState[field].join(','):'none'", $adapter);

        foreach (['Cheque' => 'cheque', 'Online' => 'online'] as $controller => $method) {
            $view = file_get_contents($root.'/resources/views/admin/finance/'.$method.'/intake.blade.php');
            $source = file_get_contents($root.'/app/Http/Controllers/Finance/'.$controller.'IntakeController.php');

            self::assertStringContainsString("admin.partials.table-skeleton-rows", $view);
            self::assertStringContainsString("directory:true,widths:", $view);
            self::assertStringContainsString("'column_choices.voucher_status'", $source);
            self::assertStringContainsString("whereIn(\$column, explode(',', \$selection))", $source);
            self::assertStringContainsString("whereRaw('1 = 0')", $source);
            self::assertStringContainsString("\$completion->filterByStatus", $source);
            self::assertLessThan(
                strpos($source, '$summaryRows'),
                strpos($source, '// Shared heading checkbox filters')
            );
        }
    }

    public function test_draft_posting_choice_is_scoped_to_the_current_submission(): void
    {
        $root = dirname(__DIR__, 3);
        $view = file_get_contents($root.'/resources/views/admin/finance/voucher/draft_voucher.blade.php');
        $adapter = file_get_contents($root.'/public/js/finance-draft-actions.js');

        self::assertStringNotContainsString('submit.fvcDraft', $view);
        self::assertStringNotContainsString('Swal.fire(', $view);
        self::assertStringNotContainsString('onclick="saveAsLedger()"', $view);
        self::assertStringContainsString('data-draft-post="true"', $view);
        self::assertStringContainsString('data-voucher-post-url', $view);
        self::assertStringContainsString('event.originalEvent.submitter', $adapter);
        self::assertStringContainsString('url:actionUrl', $adapter);
        self::assertStringContainsString("if(!confirmed){finishSubmit();return;}", $adapter);
    }
}
