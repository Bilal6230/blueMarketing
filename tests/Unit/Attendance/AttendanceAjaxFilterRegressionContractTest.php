<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class AttendanceAjaxFilterRegressionContractTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_header_filters_survive_repeated_ajax_refreshes(): void
    {
        $view=$this->source('resources/views/admin/attendance/index.blade.php');
        self::assertStringContainsString("\$page.on('click','[data-at-filter]'", $view);
        self::assertStringContainsString("datePopover.on('change','#at-date-from,#at-date-to'", $view);
        self::assertStringContainsString("employeePopover.on('change','#at-employee-select'", $view);
        self::assertStringContainsString("new DOMParser().parseFromString(markup,'text/html')", $view);
        self::assertStringContainsString("\$page.find('.at-panel').replaceWith(updated)", $view);
        self::assertStringContainsString("datePopover.find('#at-date-from').val(", $view);
        self::assertStringContainsString("employeePopover.find('#at-employee-select').html(", $view);
        self::assertStringNotContainsString('datePopover.replaceWith(newDate)', $view);
        self::assertStringNotContainsString("at-filter-apply", $view);
    }

    public function test_filters_page_size_and_pagination_use_skeleton_ajax_loading(): void
    {
        $view=$this->source('resources/views/admin/attendance/index.blade.php');
        foreach ([
            "function skeleton()",
            "at-skeleton-wave",
            "aria-label=\"Loading attendance records\"",
            "dataType:'html'",
            "if(activeRequest&&activeRequest.readyState!==4)activeRequest.abort()",
            "function fetchAttendance(url,changeHistory)",
            "\$page.on('change','#at-per-page',applyFilters)",
            "\$page.on('click','.at-pagination a'",
            "window.history.pushState({attendance:true}",
            "popstate.atAttendanceFilters",
            "form.reportValidity()",
        ] as $fragment) {
            if ($fragment === "form.reportValidity()") {
                self::assertStringNotContainsString($fragment, $view);
            } else {
                self::assertStringContainsString($fragment, $view);
            }
        }
        self::assertStringContainsString("route('attendance.index')", $view);
        self::assertStringNotContainsString('at-filter-apply', $view);
    }

    public function test_footer_has_the_only_record_count_and_clear_all_filters(): void
    {
        $view=$this->source('resources/views/admin/attendance/index.blade.php');
        self::assertStringContainsString('class="at-reset-filters"', $view);
        self::assertStringContainsString('Showing <strong>{{ $showingFrom }}–{{ $showingTo }}</strong> of <strong>{{ number_format($punches->total()) }}</strong> records', $view);
        self::assertStringNotContainsString('<span class="at-counter">', $view);
        self::assertStringNotContainsString('Attendance Records</h4>', $view);
        self::assertStringContainsString("fetchAttendance(base,true)", $view);
        self::assertStringContainsString('pagination::bootstrap-4', $view);
        self::assertStringContainsString('All dates', $view);

        $controller=$this->source('app/Http/Controllers/AttendanceController.php');
        self::assertStringContainsString("\$from = \$filters['from'] ?? null;", $controller);
        self::assertStringContainsString("\$to = \$filters['to'] ?? null;", $controller);
        self::assertStringContainsString("if (\$from !== null) \$query->whereDate('punch_in', '>=', \$from)", $controller);
        self::assertStringContainsString("if (\$to !== null) \$query->whereDate('punch_in', '<=', \$to)", $controller);
        self::assertStringContainsString("->where('project_id', \$projectId)", $controller);
    }
}
