<?php

namespace Tests\Unit\Finance;

use App\Services\Finance\BankSourceVoucherCompletion;
use PHPUnit\Framework\TestCase;

final class BankSourceVoucherCompletionTest extends TestCase
{
    public function test_voucher_status_tracks_allocated_amount_not_allocation_count(): void
    {
        $service = new BankSourceVoucherCompletion();

        self::assertSame('pending', $service->classify('0.00', '100000.00'));
        self::assertSame('partial', $service->classify('25000.00', '100000.00'));
        self::assertSame('partial', $service->classify('99999.99', '100000.00'));
        self::assertSame('completed', $service->classify('100000.00', '100000.00'));
        self::assertSame('completed', $service->classify('105000.00', '100000.00'));
    }

    public function test_released_vouchers_are_not_included_in_active_completion(): void
    {
        $source = file_get_contents(__DIR__.'/../../../app/Services/Finance/BankSourceVoucherCompletion.php');
        self::assertIsString($source);
        self::assertStringContainsString('finance_bank_voucher_allocation_releases', $source);
        self::assertStringContainsString('whereNotExists', $source);
        self::assertStringContainsString('allocated_total', $source);
        self::assertStringContainsString("'not_ready'", $source);
        self::assertStringContainsString("'confirmed'", $source);
        self::assertStringContainsString("'cleared'", $source);
    }

    public function test_both_modules_use_same_scoped_voucher_completion_contract(): void
    {
        foreach ([
            'OnlineIntakeController.php' => "'online'",
            'ChequeIntakeController.php' => "'cheque'",
        ] as $controller => $method) {
            $source = file_get_contents(__DIR__.'/../../../app/Http/Controllers/Finance/'.$controller);
            self::assertStringContainsString('BankSourceVoucherCompletion::class', $source);
            self::assertStringContainsString('incompleteSummary(', $source);
            self::assertStringContainsString('forRows(', $source);
            self::assertStringContainsString($method, $source);
        }
    }

    public function test_both_registers_filter_voucher_status_before_paginating(): void
    {
        $source = file_get_contents(__DIR__.'/../../../app/Services/Finance/BankSourceVoucherCompletion.php');
        foreach (["'pending'", "'partial'", "'completed'", 'whereIn($idColumn', 'whereNotExists'] as $fragment) {
            self::assertStringContainsString($fragment, $source);
        }

        foreach ([
            ['OnlineIntakeController.php', 'online/intake.blade.php', 'column_voucher_status'],
            ['ChequeIntakeController.php', 'cheque/intake.blade.php', 'voucher_status'],
        ] as [$controller, $view, $field]) {
            $backend = file_get_contents(__DIR__.'/../../../app/Http/Controllers/Finance/'.$controller);
            $template = file_get_contents(__DIR__.'/../../../resources/views/admin/finance/'.$view);

            self::assertStringContainsString("'".$field."'", $backend);
            self::assertStringContainsString('->filterByStatus(', $backend);
            self::assertLessThan(strpos($backend, '->paginate('), strpos($backend, '->filterByStatus('));
            self::assertStringContainsString('data-column="voucher_status"', $template);
            foreach (['pending', 'partial', 'completed'] as $status) {
                self::assertStringContainsString('<option value="'.$status.'">', $template);
            }
        }
    }

    public function test_voucher_status_uses_shared_heading_filter_not_a_separate_popup(): void
    {
        $shared = file_get_contents(__DIR__.'/../../../public/js/finance-voucher-heading-columns.js');
        self::assertStringContainsString("9:'voucher_status'", $shared);
        self::assertStringContainsString("10:'voucher_status'", $shared);

        foreach ([
            'online/intake.blade.php',
            'cheque/intake.blade.php',
        ] as $view) {
            $template = file_get_contents(__DIR__.'/../../../resources/views/admin/finance/'.$view);
            self::assertStringContainsString('<th>Voucher Status</th>', $template);
            self::assertStringContainsString('data-column="voucher_status"', $template);
            self::assertStringNotContainsString('bm-voucher-status-trigger', $template);
            self::assertStringNotContainsString('bm-voucher-status-visible', $template);
        }
    }

    public function test_voucher_status_sorting_uses_active_allocation_contract(): void
    {
        $service = file_get_contents(__DIR__.'/../../../app/Services/Finance/BankSourceVoucherCompletion.php');
        self::assertStringContainsString('function orderByStatus(', $service);
        self::assertStringContainsString('finance_bank_voucher_allocation_releases', $service);
        foreach (['OnlineIntakeController.php', 'ChequeIntakeController.php'] as $controller) {
            $source = file_get_contents(__DIR__.'/../../../app/Http/Controllers/Finance/'.$controller);
            self::assertStringContainsString('->orderByStatus(', $source);
        }
    }
}
