<?php

namespace Tests\Unit\Plots;

use PHPUnit\Framework\TestCase;

final class ProjectMasterMapContractTest extends TestCase
{
    private function contents(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_reuses_existing_projects_and_plots_without_new_tables(): void
    {
        $migration = $this->contents('database/migrations/2026_11_29_190000_add_project_master_map_and_plot_polygon.php');
        $this->assertStringContainsString("Schema::table('projects'", $migration);
        $this->assertStringContainsString("Schema::table('plots'", $migration);
        $this->assertStringContainsString("master_map_path", $migration);
        $this->assertStringContainsString("map_polygon", $migration);
        $this->assertStringNotContainsString('Schema::create(', $migration);
    }

    public function test_upload_and_tagging_are_project_scoped_and_permission_guarded(): void
    {
        $routes = $this->contents('routes/web.php');
        $controller = $this->contents('app/Http/Controllers/ProjectPlotMapController.php');
        $this->assertStringContainsString("name('project.plot.map')", $routes);
        foreach (['project.plot.map.upload', 'project.plot.map.tag', 'project.plot.map.clear'] as $name) {
            $this->assertMatchesRegularExpression(
                "/permission:update plot[^;]*name\\('".preg_quote($name,'/')."'\\)/s",
                $routes,
                $name
            );
        }
        $this->assertStringContainsString("getSelectedTown()", $controller);
        $this->assertStringContainsString("plot->project_id", $controller);
        $this->assertStringContainsString("where('project_id', \$project->id)", $controller);
        $this->assertStringContainsString("whereNotNull('map_polygon')->exists()", $controller);
        $this->assertStringContainsString('Storage::disk(\'local\')', $controller);
        $this->assertStringContainsString("'points.*.*' => ['required','numeric','between:0,1000']", $controller);
    }

    public function test_buyer_names_are_only_returned_when_booking_and_lead_access_exist(): void
    {
        $controller = $this->contents('app/Http/Controllers/ProjectPlotMapController.php');
        $view = $this->contents('resources/views/admin/plots/master-map.blade.php');
        $this->assertStringContainsString("can('read booking')", $controller);
        $this->assertStringContainsString("can('read lead')", $controller);
        $this->assertStringContainsString("'buyer_visible' => \$canBuyer", $controller);
        $this->assertStringContainsString("if(buyerAllowed&&document.getElementById('pm-buyer').checked", $view);
        $this->assertStringContainsString("route('project.plot.map.data')", $view);
        $this->assertStringContainsString("route('project.plot.map.image')", $view);
        $this->assertStringContainsString("id=\"pm-shapes\"", $view);
    }

    public function test_tagging_buttons_enable_only_when_boundary_is_ready(): void
    {
        $view = $this->contents('resources/views/admin/plots/master-map.blade.php');
        $this->assertStringContainsString('function updateTagButtons()', $view);
        $this->assertStringContainsString("'pm-save').disabled=saving||!tagging||!selectedPlot||draft.length<3", $view);
        $this->assertStringContainsString("'pm-undo').disabled=saving||!tagging||draft.length===0", $view);
        $this->assertStringContainsString("'pm-clear').disabled=saving||!selectedPlot||!Array.isArray(selectedPlot.polygon)", $view);
        $this->assertStringContainsString('function draftDisplay(){updateTagButtons();', $view);
        $this->assertStringContainsString('saving=true;updateTagButtons();', $view);
        $this->assertStringContainsString('id="pm-corner-counter"', $view);
        $this->assertStringContainsString("draft.length+'/3 minimum'", $view);
        $this->assertStringContainsString("getElementById('pm-stage').addEventListener('pointerdown'", $view);
        $this->assertStringContainsString("draft.push([Number(p.x.toFixed(2))", $view);
        $this->assertStringContainsString("Boundary ready (", $view);
    }

    public function test_status_derives_from_existing_plot_hold_and_booking_records(): void
    {
        $controller = $this->contents('app/Http/Controllers/ProjectPlotMapController.php');
        $this->assertStringContainsString("plot->sold", $controller);
        $this->assertStringContainsString("plot->holdPlots", $controller);
        $this->assertStringContainsString("plot->bookings", $controller);
        $this->assertStringContainsString("'booked'", $controller);
        $this->assertStringContainsString("'hold'", $controller);
        $this->assertStringContainsString("'available'", $controller);
    }
}
