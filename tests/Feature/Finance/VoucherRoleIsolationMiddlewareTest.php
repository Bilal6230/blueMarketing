<?php

namespace Tests\Feature\Finance;

use App\Http\Middleware\AuthorizeFinanceAction;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class VoucherRoleIsolationMiddlewareTest extends TestCase
{
    private function attempt(string $name, string $method, array $query, array $abilities): string
    {
        $request = Request::create('/admin/finance/permission-test'.($query ? '?'.http_build_query($query) : ''), $method);
        $route = new Route([$method], 'admin/finance/permission-test', fn () => null);
        $route->name($name);
        $request->setRouteResolver(fn () => $route);
        $actor = new class($abilities) {
            public function __construct(private array $abilities) {}
            public function can(string $name): bool { return in_array($name, $this->abilities, true); }
        };
        $request->setUserResolver(fn () => $actor);
        return app(AuthorizeFinanceAction::class)->handle($request, fn () => 'allowed');
    }

    public function test_create_only_cr_operator_cannot_open_dr_or_bor_create_modals(): void
    {
        self::assertSame('allowed', $this->attempt(
            'finance.voucher.in', 'GET', ['series' => 'CR', 'embed' => 1], ['finance cr create']
        ));

        foreach ([['finance.voucher.out','DR'], ['finance.voucher.in','BOR'],
            ['finance.voucher.in','CCR']] as [$route, $series]) {
            try {
                $this->attempt($route, 'GET', ['series' => $series, 'embed' => 1], ['finance cr create']);
                self::fail($series.' Create unexpectedly allowed by CR grant.');
            } catch (HttpException $e) {
                self::assertSame(403, $e->getStatusCode(), $series);
            }
        }
    }

    public function test_view_only_cr_operator_cannot_open_create_but_can_view_own_listing(): void
    {
        self::assertSame('allowed', $this->attempt(
            'finance.voucher.in', 'GET', ['series' => 'CR'], ['finance cr view']
        ));

        try {
            $this->attempt('finance.voucher.in', 'GET', ['series' => 'CR', 'embed' => 1], ['finance cr view']);
            self::fail('View grant must not allow Create modal.');
        } catch (HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
        }
    }

    public function test_cr_view_cannot_fetch_dr_data_or_unscoped_global_register(): void
    {
        self::assertSame('allowed', $this->attempt(
            'voucher.cash_in.data', 'GET', ['series' => 'CR'], ['finance cr view']
        ));

        foreach ([
            ['voucher.cash_out.data',['series'=>'DR']],
            ['voucher.cash_in.data',[]],
            ['voucher.cash_in.data',['series'=>'BOR']],
        ] as [$route, $query]) {
            try {
                $this->attempt($route, 'GET', $query, ['finance cr view']);
                self::fail('CR View grant unexpectedly allowed cross-series register access.');
            } catch (HttpException $e) {
                self::assertSame(403, $e->getStatusCode());
            }
        }
    }
}
