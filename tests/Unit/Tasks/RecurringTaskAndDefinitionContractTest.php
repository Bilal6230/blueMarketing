<?php

namespace Tests\Unit\Tasks;

use App\Services\Tasks\RecurringTaskGenerator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

final class RecurringTaskAndDefinitionContractTest extends TestCase
{
    public function test_interval_generation_handles_days_weeks_and_month_ends(): void
    {
        $generator = new RecurringTaskGenerator();
        $start = CarbonImmutable::parse('2027-01-31 09:30:00', 'Asia/Karachi');
        self::assertSame('2027-02-02 09:30:00', $generator->nextOccurrence($start,2,'days')->format('Y-m-d H:i:s'));
        self::assertSame('2027-02-07 09:30:00', $generator->nextOccurrence($start,1,'weeks')->format('Y-m-d H:i:s'));
        self::assertSame('2027-02-28 09:30:00', $generator->nextOccurrence($start,1,'months')->format('Y-m-d H:i:s'));
        $this->expectException(\InvalidArgumentException::class);
        $generator->nextOccurrence($start,0,'days');
    }

    public function test_due_tasks_are_idempotent_and_schedule_is_serialized(): void
    {
        $source = file_get_contents(app_path('Services/Tasks/RecurringTaskGenerator.php'));
        $migration = file_get_contents(database_path('migrations/2026_12_01_160000_add_recurring_employee_task_rules.php'));
        $kernel = file_get_contents(app_path('Console/Kernel.php'));
        self::assertStringContainsString('lockForUpdate()', $source);
        self::assertStringContainsString('insertOrIgnore', $source);
        self::assertStringContainsString('scheduled_for', $source);
        self::assertStringContainsString('recurrence_id', $source);
        self::assertStringContainsString('EmployeeTaskNotification', $source);
        self::assertStringContainsString('->unique([\'recurrence_id\', \'scheduled_for\']', $migration);
        self::assertStringContainsString('tasks:generate-recurring', $kernel);
        self::assertStringContainsString('->everyMinute()->withoutOverlapping(5)', $kernel);
    }

    public function test_schedule_crud_is_project_scoped_and_permissions_preserved(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/TaskRecurrenceController.php'));
        $tasks = file_get_contents(app_path('Http/Controllers/EmployeeTaskController.php'));
        $routes = file_get_contents(base_path('routes/web.php'));
        $view = file_get_contents(resource_path('views/admin/employee-tasks/recurrences.blade.php'));
        self::assertStringContainsString("where('project_id',".', $controller);
        self::assertStringContainsString('getSelectedTown()', $controller);
        self::assertStringContainsString("Rule::in(['days','weeks','months'])", $controller);
        self::assertStringContainsString("repeat_enabled", $tasks);
        self::assertStringContainsString("DB::transaction(", $tasks);
        self::assertStringContainsString('employee-task-recurrences.index', $routes);
        self::assertStringContainsString("permission:update employee task", $routes);
        self::assertStringContainsString('Pause', $view);
        self::assertStringContainsString('Resume', $view);
        self::assertStringContainsString('Due within', $view);
    }

    public function test_definition_navigation_has_client_categories_and_deep_links(): void
    {
        $menu = file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php'));
        $labour = file_get_contents(resource_path('views/admin/labours/index.blade.php'));
        $stock = file_get_contents(resource_path('views/admin/stocks/index.blade.php'));
        foreach (['PROJECTS','PLOTS &amp; INVENTORY','ACCOUNTS','VOUCHER','LABOUR',
            'MATERIAL &amp; SUPPLY','ATTENDANCE','TASK MANAGEMENT'] as $label) {
            self::assertStringContainsString($label, $menu);
        }
        self::assertStringContainsString('Task Name &amp; Repeat Setting', $menu);
        self::assertStringContainsString('route(\'labours.index\',[\'definition\'=>\'sites\'])', $menu);
        self::assertStringContainsString('route(\'stocks.index\',[\'definition\'=>\'items\'])', $menu);
        self::assertStringContainsString('URLSearchParams(window.location.search)', $labour);
        self::assertStringContainsString('URLSearchParams(window.location.search)', $stock);
        self::assertStringContainsString("@can('read labour')", $menu);
    }

    public function test_task_notification_has_stable_mobile_friendly_metadata(): void
    {
        $notification = file_get_contents(app_path('Notifications/EmployeeTaskNotification.php'));
        $controller = file_get_contents(app_path('Http/Controllers/EmployeeTaskController.php'));
        self::assertStringContainsString("'type'=>".', $notification);
        self::assertStringContainsString("'channel'=>'tasks'", $notification);
        self::assertStringContainsString("'task.completed'", $controller);
        self::assertStringContainsString("'task.assigned'", $controller);
        self::assertStringContainsString('EmployeeTaskNotification', $controller);
    }
}
."project)", $controller);
        self::assertStringContainsString('getSelectedTown()', $controller);
        self::assertStringContainsString("Rule::in(['days','weeks','months'])", $controller);
        self::assertStringContainsString("repeat_enabled", $tasks);
        self::assertStringContainsString("DB::transaction(", $tasks);
        self::assertStringContainsString('employee-task-recurrences.index', $routes);
        self::assertStringContainsString("permission:update employee task", $routes);
        self::assertStringContainsString('Pause', $view);
        self::assertStringContainsString('Resume', $view);
        self::assertStringContainsString('Due within', $view);
    }

    public function test_definition_navigation_has_client_categories_and_deep_links(): void
    {
        $menu = file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php'));
        $labour = file_get_contents(resource_path('views/admin/labours/index.blade.php'));
        $stock = file_get_contents(resource_path('views/admin/stocks/index.blade.php'));
        foreach (['PROJECTS','PLOTS &amp; INVENTORY','ACCOUNTS','VOUCHER','LABOUR',
            'MATERIAL &amp; SUPPLY','ATTENDANCE','TASK MANAGEMENT'] as $label) {
            self::assertStringContainsString($label, $menu);
        }
        self::assertStringContainsString('Task Name &amp; Repeat Setting', $menu);
        self::assertStringContainsString('route(\'labours.index\',[\'definition\'=>\'sites\'])', $menu);
        self::assertStringContainsString('route(\'stocks.index\',[\'definition\'=>\'items\'])', $menu);
        self::assertStringContainsString('URLSearchParams(window.location.search)', $labour);
        self::assertStringContainsString('URLSearchParams(window.location.search)', $stock);
        self::assertStringContainsString("@can('read labour')", $menu);
    }

    public function test_task_notification_has_stable_mobile_friendly_metadata(): void
    {
        $notification = file_get_contents(app_path('Notifications/EmployeeTaskNotification.php'));
        $controller = file_get_contents(app_path('Http/Controllers/EmployeeTaskController.php'));
        self::assertStringContainsString("'type'=>$this->event", $notification);
        self::assertStringContainsString("'channel'=>'tasks'", $notification);
        self::assertStringContainsString("'task.completed'", $controller);
        self::assertStringContainsString("'task.assigned'", $controller);
        self::assertStringContainsString('EmployeeTaskNotification', $controller);
    }
}
."this->event", $notification);
        self::assertStringContainsString("'channel'=>'tasks'", $notification);
        self::assertStringContainsString("'task.completed'", $controller);
        self::assertStringContainsString("'task.assigned'", $controller);
        self::assertStringContainsString('EmployeeTaskNotification', $controller);
    }
}
."project)", $controller);
        self::assertStringContainsString('getSelectedTown()', $controller);
        self::assertStringContainsString("Rule::in(['days','weeks','months'])", $controller);
        self::assertStringContainsString("repeat_enabled", $tasks);
        self::assertStringContainsString("DB::transaction(", $tasks);
        self::assertStringContainsString('employee-task-recurrences.index', $routes);
        self::assertStringContainsString("permission:update employee task", $routes);
        self::assertStringContainsString('Pause', $view);
        self::assertStringContainsString('Resume', $view);
        self::assertStringContainsString('Due within', $view);
    }

    public function test_definition_navigation_has_client_categories_and_deep_links(): void
    {
        $menu = file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php'));
        $labour = file_get_contents(resource_path('views/admin/labours/index.blade.php'));
        $stock = file_get_contents(resource_path('views/admin/stocks/index.blade.php'));
        foreach (['PROJECTS','PLOTS &amp; INVENTORY','ACCOUNTS','VOUCHER','LABOUR',
            'MATERIAL &amp; SUPPLY','ATTENDANCE','TASK MANAGEMENT'] as $label) {
            self::assertStringContainsString($label, $menu);
        }
        self::assertStringContainsString('Task Name &amp; Repeat Setting', $menu);
        self::assertStringContainsString('route(\'labours.index\',[\'definition\'=>\'sites\'])', $menu);
        self::assertStringContainsString('route(\'stocks.index\',[\'definition\'=>\'items\'])', $menu);
        self::assertStringContainsString('URLSearchParams(window.location.search)', $labour);
        self::assertStringContainsString('URLSearchParams(window.location.search)', $stock);
        self::assertStringContainsString("@can('read labour')", $menu);
    }

    public function test_task_notification_has_stable_mobile_friendly_metadata(): void
    {
        $notification = file_get_contents(app_path('Notifications/EmployeeTaskNotification.php'));
        $controller = file_get_contents(app_path('Http/Controllers/EmployeeTaskController.php'));
        self::assertStringContainsString("'type'=>$this->event", $notification);
        self::assertStringContainsString("'channel'=>'tasks'", $notification);
        self::assertStringContainsString("'task.completed'", $controller);
        self::assertStringContainsString("'task.assigned'", $controller);
        self::assertStringContainsString('EmployeeTaskNotification', $controller);
    }
}
