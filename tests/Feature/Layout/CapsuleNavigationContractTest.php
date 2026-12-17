<?php

namespace Tests\Feature\Layout;

use Tests\TestCase;

class CapsuleNavigationContractTest extends TestCase
{
    public function test_shell_loads_capsule_navigation_without_removing_permission_based_menu(): void
    {
        $layout = file_get_contents(resource_path('views/admin/layouts/master.blade.php'));
        $navbar = file_get_contents(resource_path('views/admin/layouts/navbar.blade.php'));
        $source = file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php'));

        $this->assertStringContainsString('bm-capsule-shell', $layout);
        $this->assertStringContainsString('bm-capsule-flyout', $layout);
        $this->assertStringContainsString('bm-capsule-navigation.css', $layout);
        $this->assertStringContainsString('bm-capsule-navigation.js', $layout);
        $this->assertStringContainsString('bm-capsule-tabs', $navbar);
        $this->assertStringNotContainsString('data-widget="pushmenu"', $navbar);
        $this->assertStringContainsString("sidebar-menu", $layout);
        $this->assertStringContainsString('bm-menu-source', $layout);
        $this->assertStringContainsString('nav-treeview', $source);
        $this->assertStringNotContainsString("@include('admin.layouts.sidebar')", $layout);
        $this->assertStringNotContainsString('sidebar-mini', preg_replace('/<!--.*?-->|{{--.*?--}}/s', '', $layout));
    }

    public function test_navbar_brand_uses_selected_project_name_with_safe_fallback(): void
    {
        $navbar = file_get_contents(resource_path('views/admin/layouts/navbar.blade.php'));
        $this->assertStringContainsString('ProjectBranding::project(', $navbar);
        $this->assertStringContainsString('Auth::user()->project_id', $navbar);
        $this->assertStringContainsString('ProjectBranding::title($navbarProject)', $navbar);
        $this->assertStringContainsString('ProjectBranding::logoUrl($navbarProject)', $navbar);
        $this->assertStringContainsString("hasAnyRole(['superadmin', 'super-admin'])", $navbar);
        $this->assertStringContainsString("can('can project shift')", $navbar);
        $this->assertStringContainsString('id="actionDropdown"', $navbar);
        $this->assertSame(1, substr_count($navbar, 'id="actionDropdown"'));
        $this->assertStringContainsString('bm-project-nav-text', $navbar);
        $this->assertStringContainsString('aria-label="Go to Dashboard"', $navbar);
        $this->assertStringNotContainsString('fas fa-home', $navbar);
        $this->assertStringNotContainsString("Setting::getValue('app_name')", $navbar);
    }

    public function test_sidebar_width_is_not_reserved_by_layout_or_page_specific_styles(): void
    {
        $layout = file_get_contents(resource_path('views/admin/layouts/master.blade.php'));
        $styles = file_get_contents(public_path('css/blue-design-system.css'));
        $this->assertStringContainsString('class="sidebar-collapse layout-fixed layout-navbar-fixed bm-capsule-shell"', $layout);
        $this->assertStringNotContainsString('margin-left:250px', $styles);
        $this->assertStringNotContainsString('margin-left:4.6rem', $styles);
        $this->assertStringContainsString('width:100%;max-width:100%', $styles);
    }

    public function test_directory_and_voucher_pages_have_no_legacy_sidebar_width_or_doubled_gutters(): void
    {
        $bank = file_get_contents(resource_path('views/admin/finance/voucher/bank_transfer_workspace.blade.php'));
        $accounts = file_get_contents(public_path('css/modern-account-directory.css'));
        $design = file_get_contents(public_path('css/blue-design-system.css'));

        $this->assertStringNotContainsString('margin-left:250px', $bank);
        $this->assertStringNotContainsString('margin-left:4.6rem', $bank);
        $this->assertStringContainsString('width:100%;max-width:100%;padding:66px 10px 0', $bank);
        $this->assertStringContainsString('padding:10px 0 10px!important', $accounts);
        $this->assertStringNotContainsString('margin:8px 14px', $design);
        $this->assertStringContainsString('bm-booking-vouchers .bm-voucher-table-card{margin:8px 0}', $design);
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
        $this->assertStringNotContainsString('main-content.page-content:has(', $css);
        $this->assertStringNotContainsString('4.6rem', $css);
    }

    public function test_navbar_click_toggles_sidebar_without_redirecting_to_first_page(): void
    {
        $script = file_get_contents(public_path('js/bm-capsule-navigation.js'));
        $css = file_get_contents(public_path('css/bm-capsule-navigation.css'));
        $this->assertStringContainsString("'Daily Entries','Reports','CRM','Plot Management','Employee Management','Definition','Administration'", $script);
        $this->assertStringNotContainsString('firstLink(index)', $script);
        $this->assertStringNotContainsString('location.assign(url)', $script);
        $this->assertStringContainsString('open(index);', $script);
        $this->assertStringContainsString("pane.addEventListener('click'", $script);
        $this->assertStringContainsString("sessionStorage.setItem(stateKey,menu.title)", $script);
        $this->assertStringContainsString("if (pinned === index)", $script);
        $this->assertStringContainsString("if (isDashboard) sessionStorage.removeItem(stateKey)", $script);
        $this->assertStringContainsString("sidebar.style.setProperty('--bm-navbar-height'", $script);
        $this->assertStringContainsString('body.bm-capsule-expanded .main-content.page-content', $css);
        $this->assertStringContainsString('calc(100% - var(--bm-side-width))', $css);
        $this->assertStringContainsString('translateX(-100%)', $css);
        $this->assertStringNotContainsString('position:fixed;top:var(--bm-nav-bottom', $css);
    }

    public function test_tabs_do_not_open_on_hover_but_left_edge_reveals_collapsed_sidebar(): void
    {
        $script = file_get_contents(public_path('js/bm-capsule-navigation.js'));
        $css = file_get_contents(public_path('css/bm-capsule-navigation.css'));
        $layout = file_get_contents(resource_path('views/admin/layouts/master.blade.php'));

        $this->assertStringNotContainsString("button.addEventListener('pointerenter'", $script);
        $this->assertStringNotContainsString("button.addEventListener('focus'", $script);
        $this->assertStringContainsString("button.addEventListener('click'", $script);
        $this->assertStringContainsString("if (pinned === index)", $script);
        $this->assertStringContainsString("edge.addEventListener('pointerenter'", $script);
        $this->assertStringContainsString("if (isDashboard) edge.hidden = true", $script);
        $this->assertStringContainsString("bm-sidebar-edge", $layout);
        $this->assertStringContainsString("body.bm-capsule-expanded .bm-sidebar-edge", $css);
        $this->assertStringContainsString("bottom:0", $css);
    }

    public function test_page_click_and_sidebar_handle_explicitly_close_persistent_navigation(): void
    {
        $script = file_get_contents(public_path('js/bm-capsule-navigation.js'));
        $css = file_get_contents(public_path('css/bm-capsule-navigation.css'));
        $layout = file_get_contents(resource_path('views/admin/layouts/master.blade.php'));

        $this->assertStringContainsString("document.addEventListener('pointerdown'", $script);
        $this->assertStringContainsString("if (sidebar.contains(event.target) || tabs.contains(event.target)", $script);
        $this->assertStringContainsString("sidebarToggle.addEventListener('click'", $script);
        $this->assertStringContainsString("sessionStorage.setItem(stateKey, menus[index].title)", $script);
        $this->assertStringNotContainsString("scheduleClose()", $script);
        $this->assertStringNotContainsString('closeTimer', $script);
        $this->assertStringContainsString('id="bm-sidebar-toggle"', $layout);
        $this->assertStringContainsString('.bm-sidebar-toggle{', $css);
    }

    public function test_animated_nav_uses_existing_authorized_sidebar_items_and_closes_on_navigation(): void
    {
        $script = file_get_contents(public_path('js/bm-capsule-navigation.js'));
        $css = file_get_contents(public_path('css/bm-capsule-navigation.css'));
        $this->assertStringContainsString('#bm-menu-source > .nav-sidebar', $script);
        $this->assertStringContainsString("cloneNode(true)", $script);
        $this->assertStringNotContainsString("hoverTimer", $script);
        $this->assertStringContainsString("edge.addEventListener('pointerenter'", $script);
        $this->assertStringContainsString("const index = categoryForCurrentPage()", $script);
        $this->assertStringContainsString('pinned = index', $script);
        $this->assertStringContainsString("pinned = -1", $script);
        $this->assertStringContainsString("sessionStorage.removeItem(stateKey)", $script);
        $this->assertStringNotContainsString("firstLink(index)", $script);
        $this->assertStringContainsString("Escape", $script);
        $this->assertStringContainsString('backdrop-filter:blur', $css);
        $this->assertStringContainsString('prefers-reduced-motion', $css);
        $this->assertStringNotContainsString('.main-sidebar{display:none!important}', $css);
    }
}
