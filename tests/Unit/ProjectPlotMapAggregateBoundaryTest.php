<?php

namespace Tests\Unit;

use App\Http\Controllers\ProjectPlotMapController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ProjectPlotMapAggregateBoundaryTest extends TestCase
{
    private function filter(array $shapes): array
    {
        return (new ReflectionMethod(ProjectPlotMapController::class, 'excludeAggregateBoundaries'))
            ->invoke(null, $shapes);
    }

    private function rectangle(string $id, float $left, float $top, float $right, float $bottom): array
    {
        return [
            'id' => $id,
            'points' => [
                [$left, $top], [$right, $top], [$right, $bottom], [$left, $bottom],
            ],
        ];
    }

    public function test_plot_row_is_clickable_separately_when_enclosing_block_polygon_exists(): void
    {
        $shapes = [
            $this->rectangle('block-outline', 0, 0, 120, 100),
            $this->rectangle('plot-22', 0, 0, 60, 25),
            $this->rectangle('plot-21', 60, 0, 120, 25),
            $this->rectangle('plot-20', 0, 25, 60, 50),
            $this->rectangle('plot-19', 60, 25, 120, 50),
        ];

        $result = $this->filter($shapes);
        $ids = array_column($result, 'id');
        $this->assertNotContains('block-outline', $ids);
        $this->assertSame(['plot-22', 'plot-21', 'plot-20', 'plot-19'], $ids);
    }

    public function test_standalone_amenity_and_neighbouring_plots_are_preserved(): void
    {
        $shapes = [
            $this->rectangle('masjid', 0, 0, 100, 90),
            $this->rectangle('plot-51', 105, 0, 120, 90),
            $this->rectangle('plot-50', 120, 0, 135, 90),
            $this->rectangle('plot-49', 135, 0, 150, 90),
        ];

        $this->assertSame($shapes, $this->filter($shapes));
    }

    public function test_single_nested_shape_does_not_hide_the_parent_automatically(): void
    {
        $shapes = [
            $this->rectangle('larger-amenity', 0, 0, 100, 100),
            $this->rectangle('inner-shape', 20, 20, 40, 40),
        ];

        $this->assertSame($shapes, $this->filter($shapes));
    }
}
