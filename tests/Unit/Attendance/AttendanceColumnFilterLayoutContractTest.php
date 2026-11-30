<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class AttendanceColumnFilterLayoutContractTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_date_and_employee_filters_live_in_table_headers_not_separate_filter_bar(): void
    {
        $view=$this->source('resources/views/admin/attendance/index.blade.php');
        self::assertStringContainsString('data-at-filter="date"', $view);
        self::assertStringContainsString('data-at-filter="employee"', $view);
        self::assertStringContainsString('id="at-filter-date-popup"', $view);
        self::assertStringContainsString('id="at-filter-employee-popup"', $view);
        self::assertStringContainsString('id="at-employee-search"', $view);
        self::assertStringContainsString('id="at-employee-select"', $view);
        self::assertStringContainsString('class="at-filter-hidden"', $view);
        self::assertStringNotContainsString('class="at-filter-area"', $view);
        self::assertStringContainsString('data-ajax-form', $view);
        self::assertStringContainsString("route('attendance.index')", $view);
        self::assertStringContainsString("appendTo('body')", $view);
        self::assertStringContainsString('aria-expanded="false"', $view);
    }

    public function test_card_fills_viewport_above_app_footer_and_only_rows_scroll(): void
    {
        $view=$this->source('resources/views/admin/attendance/index.blade.php');
        self::assertStringContainsString('function fitAttendanceCard()', $view);
        self::assertStringContainsString("document.querySelector('.main-footer')", $view);
        self::assertStringContainsString('window.innerHeight-top-footerHeight-7', $view);
        self::assertStringContainsString('.attendance-page .at-panel{flex:1 1 auto;min-height:0', $view);
        self::assertStringContainsString('.attendance-page .at-table-wrap{flex:1 1 auto;min-height:0;max-height:none;overflow:auto', $view);
        self::assertStringContainsString('position:sticky;top:0;z-index:2', $view);
        self::assertStringContainsString('.attendance-page .at-footer{flex:none}', $view);
        self::assertStringContainsString("links('pagination::bootstrap-4')", $view);
    }

    public function test_server_keeps_project_scoping_and_validates_page_size(): void
    {
        $controller=$this->source('app/Http/Controllers/AttendanceController.php');
        self::assertStringContainsString("'per_page' => ['nullable', 'integer', 'in:25,50,100']", $controller);
        self::assertStringContainsString('$query = Punch::with(', $controller);
        self::assertStringContainsString("->where('project_id', \$projectId)", $controller);
        self::assertStringContainsString("->where('employee_profile_id', \$filters['employee_profile_id'])", $controller);
        self::assertStringContainsString('paginate($perPage)->withQueryString()', $controller);
    }
}
