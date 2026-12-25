<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class FinanceVoucherInitialSkeletonTest extends TestCase
{
    public function test_ajax_voucher_directories_have_shared_skeleton_lifecycle(): void
    {
        $root = dirname(__DIR__, 2);
        $views = [
            'bank_transfer_workspace.blade.php' => ['#transferRows', 'columns:9'],
            'plot_receipt_workspace.blade.php' => ['#prHistoryRows', 'columns:9'],
            'plot_purchase_workspace.blade.php' => ['#ppHistory', 'columns:8'],
        ];

        foreach ($views as $filename => [$target, $columns]) {
            $view = file_get_contents($root.'/resources/views/admin/finance/voucher/'.$filename);
            self::assertIsString($view);
            self::assertStringContainsString('$.blueTableSkeleton.begin(', $view, $filename);
            self::assertStringContainsString('stop();', $view, $filename);
            self::assertStringContainsString($target, $view, $filename);
            self::assertStringContainsString($columns, $view, $filename);
        }
    }

    public function test_extra_charge_hides_raw_rows_until_datatables_initializes(): void
    {
        $view = file_get_contents(dirname(__DIR__, 2).'/resources/views/admin/booking/extra_charge.blade.php');
        self::assertIsString($view);
        self::assertStringContainsString('bm-pending-directory', $view);
        self::assertStringContainsString('extraChargeInitialSkeleton', $view);
        self::assertStringContainsString("$(document).on('init.dt draw.dt'", $view);
        self::assertStringContainsString("settings.nTable.id==='example1'", $view);
        self::assertStringContainsString("removeClass('bm-pending-directory')", $view);
        self::assertStringContainsString('admin.partials.table-skeleton-rows', $view);
        self::assertStringNotContainsString('bm-extra-list-skeleton', $view);
    }
    public function test_shared_skeleton_takes_voucher_theme_color_and_preserves_credit_debit_tones(): void
    {
        $root = dirname(__DIR__, 2);
        $css = file_get_contents($root.'/public/css/blue-table-skeleton.css');
        self::assertIsString($css);
        self::assertStringContainsString('--voucher-accent', $css);
        self::assertStringContainsString('.bm-skeleton-neutral', $css);
        self::assertStringContainsString('.bm-skeleton-credit', $css);
        self::assertStringContainsString('.bm-skeleton-debit', $css);
    }

    public function test_draft_and_extra_initial_rows_stay_concealed_until_datatables_ready(): void
    {
        $root = dirname(__DIR__, 2);
        $draft = file_get_contents($root.'/resources/views/admin/finance/voucher/draft_voucher.blade.php');
        $extra = file_get_contents($root.'/resources/views/admin/booking/extra_charge.blade.php');
        $layout = file_get_contents($root.'/resources/views/admin/layouts/master.blade.php');
        self::assertIsString($draft);
        self::assertIsString($extra);
        self::assertStringContainsString('draftVoucherInitialSkeleton', $draft);
        self::assertStringContainsString("settings.nTable.id==='bmDraftTable'", $draft);
        self::assertStringContainsString('extraChargeInitialSkeleton', $extra);
        self::assertStringContainsString("settings.nTable.id==='example1'", $extra);
        self::assertStringContainsString('.bm-modern-extra #example1.bm-pending-directory', $layout);
        self::assertStringContainsString('bm-pending-directory', $draft);
    }

    public function test_first_frame_is_server_rendered_skeleton_not_loading_text(): void
    {
        $root = dirname(__DIR__, 2);
        foreach ([
            'bank_transfer_workspace.blade.php' => 9,
            'plot_receipt_workspace.blade.php' => 9,
            'plot_purchase_workspace.blade.php' => 8,
        ] as $name => $columns) {
            $view = file_get_contents($root.'/resources/views/admin/finance/voucher/'.$name);
            self::assertIsString($view);
            self::assertSame(1, preg_match("/table-skeleton-rows', \[\'columnWidths\' => \[([0-9, ]+)\]\]/", $view, $match), $name);
            self::assertCount($columns, explode(',', $match[1]), $name);
            self::assertStringNotContainsString('Loading vouchers…</td>', $view);
            self::assertStringNotContainsString('Loading purchases…</td>', $view);
        }
        $partial = file_get_contents($root.'/resources/views/admin/partials/table-skeleton-rows.blade.php');
        self::assertIsString($partial);
        self::assertStringContainsString('bm-skeleton-row bm-skeleton-neutral', $partial);
        self::assertStringContainsString('bm-skeleton-bar', $partial);
    }

    public function test_initial_table_visibility_rules_are_in_head_before_the_content(): void
    {
        $root = dirname(__DIR__, 2);
        $layout = file_get_contents($root.'/resources/views/admin/layouts/master.blade.php');
        self::assertIsString($layout);
        $headEnd = strpos($layout, '</head>');
        $critical = strpos($layout, '.bm-modern-extra #example1.bm-pending-directory tbody');
        self::assertNotFalse($headEnd);
        self::assertNotFalse($critical);
        self::assertLessThan($headEnd, $critical);
        $extra = file_get_contents($root.'/resources/views/admin/booking/extra_charge.blade.php');
        $draft = file_get_contents($root.'/resources/views/admin/finance/voucher/draft_voucher.blade.php');
        self::assertStringContainsString("table-skeleton-rows', ['columnWidths' => \$extraSkeletonWidths, 'rowCount' => 10]", $extra);
        self::assertStringContainsString("table-skeleton-rows', ['columnWidths' => \$draftSkeletonWidths, 'rowCount' => 10]", $draft);
        self::assertStringContainsString('bm-pending-directory', $extra);
        self::assertStringContainsString('bm-pending-directory', $draft);
    }

}
