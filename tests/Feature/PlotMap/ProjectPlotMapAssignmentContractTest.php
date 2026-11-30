<?php

namespace Tests\Feature\PlotMap;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProjectPlotMapAssignmentContractTest extends TestCase
{
    public function test_svg_shape_and_tag_routes_are_permission_protected(): void
    {
        foreach ([
            'project.plot.map.shapes' => 'permission:read plot',
            'project.plot.map.upload' => 'permission:update plot',
            'project.plot.map.tag' => 'permission:update plot',
            'project.plot.map.clear' => 'permission:update plot',
        ] as $name => $middleware) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains($middleware, $route->gatherMiddleware());
        }
    }

    public function test_plot_listing_supports_legacy_sold_assignment_and_post_create_tagging(): void
    {
        $view = file_get_contents(resource_path('views/admin/plots/index.blade.php'));
        $this->assertStringContainsString('bm-assign-plot-map', $view);
        $this->assertStringContainsString('bm-plot-tag-modal', $view);
        $this->assertStringContainsString('name="tag_on_map"', $view);
        $this->assertStringContainsString('plot-map-saved', $view);

        $controller = file_get_contents(app_path('Http/Controllers/PlotController.php'));
        $this->assertStringContainsString("boolean('tag_on_map')", $controller);
    }

    public function test_safe_local_svg_paint_references_and_3d_hover_are_supported(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/ProjectPlotMapController.php'));
        $this->assertStringContainsString('stripLocalPaintRefs', $controller);
        $this->assertStringContainsString('@font-face', $controller);
        $this->assertStringContainsString('LIBXML_NONET', $controller);

        $view = file_get_contents(resource_path('views/admin/plots/master-map.blade.php'));
        $this->assertStringContainsString('pm-hover-raised', $view);
        $this->assertStringContainsString('pm-hover-card', $view);
        $this->assertStringContainsString('hoverTimer=setTimeout', $view);
        $this->assertStringContainsString('leavePlotHover', $view);
        $this->assertStringContainsString('prefers-reduced-motion', $view);
    }

    public function test_uploaded_svg_is_handled_without_executable_inline_markup(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/ProjectPlotMapController.php'));
        $this->assertStringContainsString("image/svg+xml", $controller);
        $this->assertStringContainsString('LIBXML_NONET', $controller);
        $this->assertStringContainsString('Content-Security-Policy', $controller);
        $this->assertStringContainsString('intersectPolygons', $controller);
    }
}
