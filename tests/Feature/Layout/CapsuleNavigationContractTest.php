<?php

namespace Tests\Feature\Layout;

use Tests\TestCase;

class CapsuleNavigationContractTest extends TestCase
{
    public function test_shell_loads_capsule_navigation_without_removing_permission_based_menu(): void
    {
        $layout = file_get_contents(resource_path('views/admin/layouts/master.blade.php'));
        $navbar = file_get_contents(resource_path('views/admin/layouts/navbar.blade.php'));
        $sidebar = file_get_contents(resource_path('views/admin/layouts/sidebar.blade.php'));

        $this->assertStringContainsString('bm-capsule-shell', $layout);
        $this->assertStringContainsString('bm-capsule-flyout', $layout);
        $this->assertStringContainsString('bm-capsule-navigation.css', $layout);
        $this->assertStringContainsString('bm-capsule-navigation.js', $layout);
        $this->assertStringContainsString('bm-capsule-tabs', $navbar);
        $this->assertStringNotContainsString('data-widget="pushmenu"', $navbar);
        $this->assertStringContainsString("sidebar-menu", $sidebar);
    }

    public function test_dashboard_handles_deleted_attendance_users_without_crashing(): void
    {
        $dashboard = file_get_contents(resource_path('views/admin/dashboard.blade.php'));
        $this->assertStringContainsString('$punch->user?->name', $dashboard);
        $this->assertStringNotContainsString('$punch->user->name', $dashboard);
    }

    public function test_employee_categories_and_full_width_shell_follow_requested_navigation(): void
    {
        $js = file_get_contents(public_path('js/bm-capsule-navigation.js'));
        $css = file_get_contents(public_path('css/bm-capsule-navigation.css'));
        foreach (['Employee Management', 'Store & Inventory', 'Labour Management',
            'Employee Task Management', 'Employee Attendance', 'Attendance Review'] as $label) {
            $this->assertStringContainsString($label, $js);
        }
        $this->assertStringContainsString("menu.title === 'Dashboard'", $js);
        $this->assertStringContainsString("menu.title = 'Definition'", $js);
        $this->assertStringContainsString("menu.title = 'Plot Management'", $js);
        $this->assertStringContainsString("menu.title = 'Inventory'", $js);
        $this->assertStringContainsString('bm-capsule-shell.sidebar-collapse', $css);
        $this->assertStringContainsString('width:100%!important', $css);
    }

    public function test_animated_nav_uses_existing_authorized_sidebar_items_and_closes_on_navigation(): void
    {
        $script = file_get_contents(public_path('js/bm-capsule-navigation.js'));
        $css = file_get_contents(public_path('css/bm-capsule-navigation.css'));
        $this->assertStringContainsString('.main-sidebar .nav-sidebar', $script);
        $this->assertStringContainsString("cloneNode(true)", $script);
        $this->assertStringContainsString("hoverTimer", $script);
        $this->assertStringContainsString("pinned = -1", $script);
        $this->assertStringContainsString("hide(); // navigational links", $script);
        $this->assertStringContainsString("Escape", $script);
        $this->assertStringContainsString('backdrop-filter:blur', $css);
        $this->assertStringContainsString('prefers-reduced-motion', $css);
        $this->assertStringContainsString('.main-sidebar{display:none!important}', $css);
    }
}
