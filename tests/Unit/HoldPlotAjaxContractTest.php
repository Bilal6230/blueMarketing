<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class HoldPlotAjaxContractTest extends TestCase
{
    public function test_hold_actions_return_json_and_refresh_the_directory_without_navigation(): void
    {
        $root = __DIR__.'/../..';
        $controller = file_get_contents($root.'/app/Http/Controllers/PlotController.php');
        $script = file_get_contents($root.'/public/js/modern-account-directory.js');
        $view = file_get_contents($root.'/resources/views/admin/plots/hold_plots.blade.php');
        foreach (['hold','unHold'] as $action) {
            $body = explode('public function ', explode('public function '.$action.'(Request $request)', $controller, 2)[1], 2)[0];
            self::assertStringContainsString('expectsJson()', $body);
            self::assertStringContainsString('response()->json', $body);
            self::assertStringContainsString('DB::transaction', $body);
        }
        $block = explode('// Shared no-navigation CRUD', explode("if(kind==='hold-plot'){", $script, 2)[1], 2)[0];
        self::assertStringContainsString('event.preventDefault()', $block);
        self::assertStringContainsString('submitAjax', $block);
        self::assertStringContainsString('},true)', $block);
        self::assertStringNotContainsString('location.reload', $block);
        self::assertStringContainsString('reloadRows(preservePage)', $script);
        self::assertStringContainsString('if(preservePage!==true)currentPage=1', $script);
        self::assertStringContainsString('data-account-kind="hold-plot"', $view);
        self::assertStringContainsString('Universal same-page action rule', file_get_contents($root.'/AGENTS.md'));
    }
}
