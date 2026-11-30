<?php

namespace Tests\Unit;

use App\Http\Controllers\ProjectPlotMapController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ProjectPlotMapGeometryTest extends TestCase
{
    private function overlaps(array $a, array $b): bool
    {
        $method = new ReflectionMethod(ProjectPlotMapController::class, 'intersectPolygons');
        return $method->invoke(null, $a, $b);
    }

    public function test_same_plot_boundary_cannot_be_assigned_twice(): void
    {
        $shape = [[10,10],[110,10],[110,90],[10,90]];
        $this->assertTrue($this->overlaps($shape, $shape));
    }

    public function test_adjacent_plots_may_share_a_common_edge(): void
    {
        $one = [[10,10],[110,10],[110,90],[10,90]];
        $two = [[110,10],[210,10],[210,90],[110,90]];
        $this->assertFalse($this->overlaps($one, $two));
    }

    public function test_partially_overlapping_plots_are_rejected(): void
    {
        $one = [[10,10],[110,10],[110,90],[10,90]];
        $two = [[80,20],[160,20],[160,100],[80,100]];
        $this->assertTrue($this->overlaps($one, $two));
    }

    public function test_contained_plot_is_rejected(): void
    {
        $outer = [[10,10],[210,10],[210,210],[10,210]];
        $inner = [[40,40],[80,40],[80,80],[40,80]];
        $this->assertTrue($this->overlaps($outer, $inner));
    }
}
