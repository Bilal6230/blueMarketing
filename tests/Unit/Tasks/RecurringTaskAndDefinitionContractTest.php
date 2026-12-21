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
        $script=file_get_contents(public_path('js/blue-repeat-directory.js'));
        foreach (['index','recurrences'] as $page) {
            $view=file_get_contents(resource_path('views/admin/employee-tasks/'.$page.'.blade.php'));
            foreach (['bm-task-shell','bm-task-table-scroll','data-task-editor-form','data-task-edit','data-task-initial-skeleton','table-skeleton-rows','data-task-rows','blue-multi-directory.js','blue-repeat-directory.js','employee-task-modern.css'] as $marker) {
                self::assertStringContainsString($marker,$view);
            }
            self::assertStringNotContainsString('data-task-column',$view);
        }
        foreach (['$.blueMultiDirectory.mount','$.blueTableSkeleton.begin','$.blueActionMenu.enhance','$.ajax(','directory.replace','$.blueUiFeedback.confirm','$.blueUiFeedback.failure'] as $marker) {
            self::assertStringContainsString($marker,$script);
        }
        foreach (['EmployeeTaskController','TaskRecurrenceController'] as $controller) {
            self::assertStringContainsString('$request->expectsJson()',file_get_contents(app_path('Http/Controllers/'.$controller.'.php')));
        }
    }

    public function test_task_pages_have_visible_heading_locked_footer_and_voucher_column_filters(): void
    {
        $css=file_get_contents(public_path('css/employee-task-modern.css'));
        $directory=file_get_contents(public_path('js/blue-multi-directory.js'));
        foreach (['index','recurrences'] as $page) {
            $view=file_get_contents(resource_path('views/admin/employee-tasks/'.$page.'.blade.php'));
            foreach (['content-wrapper bm-task-content','bm-task-heading','data-task-add','data-filter="choices"','data-filter="date"','bm-task-action-source'] as $marker) {
                self::assertStringContainsString($marker,$view);
            }
        }
        foreach (['bm-account-footer','bm-account-col','widget.choices','widget.search','Reset filters'] as $marker) {
            self::assertStringContainsString($marker,$directory);
        }
        self::assertStringContainsString('flex:1 1 auto;min-height:0',$css);
        self::assertStringContainsString('flex-shrink:0;border-top',$css);
    }

    public function test_repeat_page_uses_shared_filters_and_last_description(): void
    {
        $page=file_get_contents(resource_path('views/admin/employee-tasks/recurrences.blade.php'));
        self::assertGreaterThan(strpos($page,'name="due_after_days"'),strrpos($page,'name="description"'));
        $directory=file_get_contents(public_path('js/blue-multi-directory.js'));
        self::assertStringContainsString('$footer.append',$directory);
        self::assertStringContainsString('$reset.on',$directory);
        self::assertStringContainsString('widget.search',$directory);
    }

    public function test_employee_and_repeat_pages_share_footer_reset_search_alignment_and_card_scroll(): void
    {
        $css=file_get_contents(public_path('css/employee-task-modern.css'));
        $js=file_get_contents(public_path('js/blue-repeat-directory.js'));
        self::assertStringContainsString('body.bm-task-viewport{overflow:hidden!important}',$css);
        self::assertStringContainsString('bm-task-page .bm-task-table-scroll',$css);
        self::assertStringContainsString("document.body.classList.add('bm-task-viewport')",$js);
        self::assertStringContainsString('function fit()',$js);
        self::assertStringContainsString('$.blueMultiDirectory.mount',$js);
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
