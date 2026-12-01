<?php

namespace Tests\Unit\Tasks;

use App\Services\Tasks\RecurringTaskGenerator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

final class RecurringTaskAndDefinitionContractTest extends TestCase
{
    public function test_repeat_intervals_handle_day_week_and_month_end(): void
    {
        $service = new RecurringTaskGenerator();
        $start = CarbonImmutable::parse('2027-01-31 09:30:00', 'Asia/Karachi');
        self::assertSame('2027-02-02 09:30:00', $service->nextOccurrence($start, 2, 'days')->format('Y-m-d H:i:s'));
        self::assertSame('2027-02-07 09:30:00', $service->nextOccurrence($start, 1, 'weeks')->format('Y-m-d H:i:s'));
        self::assertSame('2027-02-28 09:30:00', $service->nextOccurrence($start, 1, 'months')->format('Y-m-d H:i:s'));
        $this->expectException(\InvalidArgumentException::class);
        $service->nextOccurrence($start, 0, 'days');
    }

    public function test_scheduler_uses_lock_and_unique_occurrence(): void
    {
        $generator = file_get_contents(app_path('Services/Tasks/RecurringTaskGenerator.php'));
        $migration = file_get_contents(database_path('migrations/2026_12_01_160000_add_recurring_employee_task_rules.php'));
        $kernel = file_get_contents(app_path('Console/Kernel.php'));
        self::assertStringContainsString('lockForUpdate()', $generator);
        self::assertStringContainsString('insertOrIgnore', $generator);
        self::assertStringContainsString('scheduled_for', $generator);
        self::assertStringContainsString('recurrence_id', $generator);
        self::assertStringContainsString("unique(['recurrence_id', 'scheduled_for']", $migration);
        self::assertStringContainsString('tasks:generate-recurring', $kernel);
        self::assertStringContainsString('everyMinute()->withoutOverlapping(5)', $kernel);
    }

    public function test_recurrence_configuration_is_project_scoped(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/TaskRecurrenceController.php'));
        $tasks = file_get_contents(app_path('Http/Controllers/EmployeeTaskController.php'));
        $routes = file_get_contents(base_path('routes/web.php'));
        $view = file_get_contents(resource_path('views/admin/employee-tasks/recurrences.blade.php'));
        self::assertStringContainsString('getSelectedTown()', $controller);
        self::assertStringContainsString("Rule::in(['days','weeks','months'])", $controller);
        self::assertStringContainsString('repeat_enabled', $tasks);
        self::assertStringContainsString('DB::transaction(', $tasks);
        self::assertStringContainsString('employee-task-recurrences.index', $routes);
        self::assertStringContainsString('permission:update employee task', $routes);
        self::assertStringContainsString('Pause', $view);
        self::assertStringContainsString('Resume', $view);
        self::assertStringContainsString('Due within', $view);
    }

    public function test_definition_menu_and_section_shortcuts_exist(): void
    {
        $menu = file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php'));
        $labour = file_get_contents(resource_path('views/admin/labours/index.blade.php'));
        $stock = file_get_contents(resource_path('views/admin/stocks/index.blade.php'));
        foreach (['PROJECTS','PLOTS &amp; INVENTORY','ACCOUNTS','VOUCHER','LABOUR',
            'MATERIAL &amp; SUPPLY','ATTENDANCE','TASK MANAGEMENT'] as $label) {
            self::assertStringContainsString($label, $menu);
        }
        self::assertStringContainsString('Task Name &amp; Repeat Setting', $menu);
        self::assertStringContainsString('definition', $labour);
        self::assertStringContainsString('definition', $stock);
        self::assertStringContainsString('URLSearchParams(window.location.search)', $labour);
        self::assertStringContainsString('URLSearchParams(window.location.search)', $stock);
    }

    public function test_definition_accordion_is_single_open_and_marks_current_page_active(): void
    {
        $navigation = file_get_contents(public_path('js/bm-capsule-navigation.js'));
        $css = file_get_contents(public_path('css/bm-capsule-navigation.css'));
        $layout = file_get_contents(resource_path('views/admin/layouts/master.blade.php'));
        self::assertStringContainsString('function definitionAccordion(list)', $navigation);
        self::assertStringContainsString("menu.title === 'Definition'", $navigation);
        self::assertStringContainsString("g.items.hidden = !open", $navigation);
        self::assertStringContainsString("g.button.setAttribute('aria-expanded', String(open))", $navigation);
        self::assertStringContainsString("activeLink.link.setAttribute('aria-current', 'page')", $navigation);
        self::assertStringContainsString("url.search === current.search", $navigation);
        self::assertStringContainsString('.bm-definition-links[hidden]{display:none!important}', $css);
        self::assertStringContainsString('bm-capsule-navigation.css', $layout);
        self::assertStringContainsString('bm-capsule-navigation.js', $layout);
    }

    public function test_all_navigation_tabs_mark_current_link_with_exact_query(): void
    {
        $script = file_get_contents(public_path('js/bm-capsule-navigation.js'));
        self::assertStringContainsString('function markCurrentMenuPage(list)', $script);
        self::assertStringContainsString("x.url.search === current.search", $script);
        self::assertStringContainsString("chosen.link.classList.add('active')", $script);
        self::assertStringContainsString("chosen.link.setAttribute('aria-current','page')", $script);
        self::assertStringContainsString("menu.title !== 'Definition'", $script);
        self::assertStringContainsString("if (menu.title === 'Definition') definitionAccordion(links)", $script);
    }

    public function test_both_task_directories_have_cr_style_ajax_tables_and_modals(): void
    {
        $tasks = file_get_contents(resource_path('views/admin/employee-tasks/index.blade.php'));
        $repeats = file_get_contents(resource_path('views/admin/employee-tasks/recurrences.blade.php'));
        $style = file_get_contents(public_path('css/employee-task-modern.css'));
        $script = file_get_contents(public_path('js/employee-task-modern.js'));
        $taskController = file_get_contents(app_path('Http/Controllers/EmployeeTaskController.php'));
        $repeatController = file_get_contents(app_path('Http/Controllers/TaskRecurrenceController.php'));
        foreach ([$tasks, $repeats] as $view) {
            self::assertStringContainsString('bm-task-shell', $view);
            self::assertStringContainsString('bm-task-table-scroll', $view);
            self::assertStringContainsString('data-task-filters', $view);

            self::assertStringContainsString('data-task-edit', $view);
            self::assertStringContainsString('data-task-editor-form', $view);
            self::assertStringContainsString('bm-task-skeleton', $view);
            self::assertStringContainsString('data-task-footer', $view);
            self::assertStringContainsString('employee-task-modern.js', $view);
            self::assertStringContainsString('employee-task-modern.css', $view);
        }
        // Columns visibility dropdown was intentionally removed from both pages.
        // Per-column header filtering remains available.
        self::assertStringNotContainsString('data-task-column', $tasks);
        self::assertStringNotContainsString('data-task-column', $repeats);
        self::assertStringContainsString('data-task-header-filter=', $tasks);
        self::assertStringContainsString('data-task-header-filter=', $repeats);
        self::assertStringContainsString('data-task-status', $tasks);
        self::assertStringContainsString('data-task-toggle', $repeats);
        self::assertStringContainsString('.bm-task-skeleton', $style);
        self::assertStringContainsString('var(--task-accent)', $style);
        self::assertStringContainsString('function applyPage(url,push)', $script);
        self::assertStringContainsString('new FormData(filters)', $script);
        self::assertStringContainsString('AbortController', $script);
        self::assertStringContainsString('window.toastr', $script);
        self::assertStringContainsString('window.Swal.fire', $script);
        self::assertStringContainsString('$request->expectsJson()', $taskController);
        self::assertStringContainsString('$request->expectsJson()', $repeatController);
    }

    public function test_task_pages_have_visible_heading_locked_footer_and_voucher_column_filters(): void
    {
        $tasks = file_get_contents(resource_path('views/admin/employee-tasks/index.blade.php'));
        $repeat = file_get_contents(resource_path('views/admin/employee-tasks/recurrences.blade.php'));
        $css = file_get_contents(public_path('css/employee-task-modern.css'));
        $js = file_get_contents(public_path('js/employee-task-modern.js'));
        foreach ([$tasks, $repeat] as $page) {
            self::assertStringContainsString('content-wrapper bm-task-content', $page);
            self::assertStringContainsString('bm-task-heading', $page);
            self::assertStringContainsString('data-task-add', $page);
            self::assertStringContainsString('data-task-header-filter=', $page);
            self::assertStringContainsString('bm-task-table-scroll', $page);
            self::assertStringContainsString('data-task-footer', $page);
            self::assertStringContainsString('bm-task-row-dropdown', $page);

            self::assertStringContainsString('data-task-edit', $page);
        }
        self::assertStringContainsString('height:calc(100dvh - 122px)', $css);
        self::assertStringContainsString('flex:1 1 auto;min-height:0', $css);
        self::assertStringContainsString('bm-task-col-filter-btn', $css);
        self::assertStringContainsString('function openColumnFilter(trigger)', $js);
        self::assertStringContainsString('function applyColumnVisibility()', $js);
        self::assertStringContainsString('function applyPage(url,push)', $js);
        self::assertStringContainsString('function closePopover()', $js);
    }

    public function test_repeat_page_uses_bottom_reset_right_search_and_last_description(): void
    {
        $page=file_get_contents(resource_path('views/admin/employee-tasks/recurrences.blade.php'));
        $css=file_get_contents(public_path('css/employee-task-modern.css'));
        $script=file_get_contents(public_path('js/employee-task-modern.js'));
        self::assertStringNotContainsString('data-task-column', $page);
        self::assertStringContainsString('bm-task-search-right', $page);
        self::assertStringContainsString('data-task-reset', $page);
        self::assertGreaterThan(strpos($page,'data-task-footer'),strpos($page,'data-task-reset'));
        self::assertGreaterThan(strpos($page,'name="due_after_days"'),strrpos($page,'name="description"'));
        self::assertStringContainsString('body.bm-task-viewport{overflow:hidden!important}', $css);
        self::assertStringContainsString('bm-task-page .bm-task-table-scroll', $css);
        self::assertStringContainsString("document.body.classList.add('bm-task-viewport')", $script);
        self::assertStringContainsString('fitTaskPage()', $script);
    }

    public function test_employee_and_repeat_pages_share_footer_reset_search_alignment_and_card_scroll(): void
    {
        $css=file_get_contents(public_path('css/employee-task-modern.css'));
        $js=file_get_contents(public_path('js/employee-task-modern.js'));
        foreach (['index','recurrences'] as $pageName) {
            $view=file_get_contents(resource_path('views/admin/employee-tasks/'.$pageName.'.blade.php'));
            self::assertStringNotContainsString('data-task-column', $view);
            self::assertStringContainsString('bm-task-search-right', $view);
            self::assertGreaterThan(strpos($view,'data-task-footer'),strpos($view,'data-task-reset'));
            self::assertStringContainsString('data-task-header-filter=', $view);
            self::assertStringContainsString('data-task-add', $view);
            self::assertStringContainsString('employee-task-modern.js', $view);
        }
        self::assertStringContainsString('body.bm-task-viewport{overflow:hidden!important}', $css);
        self::assertStringContainsString('bm-task-page .bm-task-table-scroll', $css);
        self::assertStringContainsString("document.body.classList.add('bm-task-viewport')", $js);
        self::assertStringContainsString('fitTaskPage()', $js);
    }

    public function test_top_tab_click_only_toggles_sidebar_without_first_page_redirect(): void
    {
        $navigation = file_get_contents(public_path('js/bm-capsule-navigation.js'));
        self::assertStringNotContainsString('location.assign(url)', $navigation);
        self::assertStringNotContainsString('firstLink(index)', $navigation);
        self::assertStringContainsString("button.addEventListener('click',function (event)", $navigation);
        self::assertStringContainsString('pinned = index;', $navigation);
        self::assertStringContainsString('open(index);', $navigation);
        self::assertStringContainsString('collapse();', $navigation);
    }

    public function test_task_assignment_and_completion_notifications_are_typed(): void
    {
        $notification = file_get_contents(app_path('Notifications/EmployeeTaskNotification.php'));
        $controller = file_get_contents(app_path('Http/Controllers/EmployeeTaskController.php'));
        self::assertStringContainsString('channel', $notification);
        self::assertStringContainsString('task.assigned', $controller);
        self::assertStringContainsString('task.completed', $controller);
        self::assertStringContainsString('EmployeeTaskNotification', $controller);
    }
}
