<?php

namespace Tests\Unit\Finance;

use App\Support\Finance\FinanceActionPermission;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use PHPUnit\Framework\TestCase;

final class GranularVoucherEntryPermissionContractTest extends TestCase
{
    private function ability(string $routeName, string $method, string $uri, array $query = [], array $form = []): ?array
    {
        $url = $uri.($query ? '?'.http_build_query($query) : '');
        $request = Request::create($url, $method, $form);
        $route = new Route([$method], 'admin/finance/voucher', fn () => null);
        $route->name($routeName);
        $request->setRouteResolver(fn () => $route);
        return FinanceActionPermission::forRequest($request);
    }

    public function test_ordinary_operator_can_open_each_approved_voucher_entry_with_only_its_granular_create_permission(): void
    {
        foreach ([
            'CR' => 'finance.voucher.in',
            'DR' => 'finance.voucher.out',
            'CCR' => 'finance.voucher.in',
            'CDR' => 'finance.voucher.out',
            'BOR' => 'finance.voucher.in',
            'BOP' => 'finance.voucher.out',
        ] as $series => $route) {
            self::assertSame([strtolower($series), 'create'],
                $this->ability($route, 'GET', '/admin/finance/voucher',
                    ['series' => $series, 'embed' => '1']), $series);
            self::assertSame([strtolower($series), 'create'],
                $this->ability('check_new_voucher_number', 'POST', '/admin/finance/check_new_voucher_number',
                    [], ['type' => $series]), 'number preview '.$series);
        }
        self::assertSame(['dr','create'],
            $this->ability('check_new_voucher_number', 'POST',
                '/admin/finance/check_new_voucher_number', [], ['type' => 'CP']));
    }

    public function test_verified_source_picker_uses_the_requested_series_create_grant(): void
    {
        foreach (['CR','DR','BOR','BOP','BD','BW','PPR'] as $series) {
            $expected = FinanceActionPermission::moduleForSeries($series);
            self::assertSame([$expected, 'create'],
                $this->ability('finance.voucher.passed_sources', 'GET',
                    '/admin/finance/voucher/passed-sources',
                    ['voucher_series' => $series, 'method' => 'online', 'direction' => 'receipt']),
                $series);
        }
        self::assertSame(['directory','view'],
            $this->ability('finance.voucher.passed_sources','GET',
                '/admin/finance/voucher/passed-sources'));
    }

    public function test_legacy_cash_register_data_is_series_scoped_and_does_not_require_global_read_voucher(): void
    {
        foreach ([
            'CR' => 'voucher.cash_in.data',
            'CCR' => 'voucher.cash_in.data',
            'BOR' => 'voucher.cash_in.data',
            'DR' => 'voucher.cash_out.data',
            'CDR' => 'voucher.cash_out.data',
            'BOP' => 'voucher.cash_out.data',
        ] as $series => $route) {
            self::assertSame([strtolower($series),'view'],
                $this->ability($route,'GET','/admin/finance/voucher/data',
                    ['series'=>$series]),$series);
        }
        self::assertSame(['directory','view'],
            $this->ability('voucher.cash_in.data','GET','/admin/finance/voucher/data'));
        self::assertSame(['directory','create'],
            $this->ability('voucher.cash_in.data','GET','/admin/finance/voucher/data',
                ['series'=>'DR']));
    }

    public function test_invalid_number_preview_type_fails_closed(): void
    {
        self::assertSame(['directory','create'],
            $this->ability('check_new_voucher_number', 'POST',
                '/admin/finance/check_new_voucher_number', [], ['type' => 'NOT_A_VOUCHER']));
    }

    public function test_cash_entry_blade_no_longer_requires_hidden_legacy_grants(): void
    {
        $root = dirname(__DIR__, 3);
        $view = file_get_contents($root.'/resources/views/admin/finance/voucher/cash_voucher.blade.php');
        $routes = file_get_contents($root.'/routes/web.php');
        $policy = file_get_contents($root.'/app/Support/Finance/FinanceActionPermission.php');

        foreach (['create voucher','read voucher','update voucher','delete voucher','print voucher'] as $legacy) {
            self::assertStringNotContainsString("@can('".$legacy."')", $view);
            self::assertStringNotContainsString("@canany(['update voucher'", $view);
        }
        self::assertStringContainsString(".' create'))", $view);
        self::assertStringContainsString(".' view'))", $view);
        self::assertStringContainsString(".' edit'))", $view);
        self::assertStringContainsString(".' delete'))", $view);
        self::assertStringContainsString(".' print'))", $view);
        self::assertStringContainsString("if (\$name === 'check_new_voucher_number')", $policy);
        self::assertStringContainsString("return \$module ? [\$module,'create']", $policy);
        self::assertStringContainsString(
            "Route::post('finance/check_new_voucher_number', 'checkNewVoucherNumber')->name('check_new_voucher_number')",
            $routes
        );
        self::assertStringNotContainsString(
            "Route::post('finance/check_new_voucher_number', 'checkNewVoucherNumber')->middleware(['permission:read voucher'])",
            $routes
        );
    }
}
