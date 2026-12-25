<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use Tests\TestCase;

class HorizontalChartTest extends TestCase
{
    public function test_a_horizontal_chart_holds_a_row_plot_and_keeps_every_name_in_its_table(): void
    {
        $html = Blade::render('<x-ui.chart caption="Orders by store" horizontal :labels="$labels" :series="[[\'label\' => \'Orders\', \'values\' => [70, 33]]]" />', [
            'labels' => ['Shopee: Kalyeworks Official', 'Lazada: Corvo Trail Official'],
        ]);

        $this->assertStringContainsString('chart--horizontal', $html);
        $this->assertStringContainsString('chart__plot--rows', $html);
        $this->assertStringNotContainsString('chart__plot--h', $html);
        $this->assertStringContainsString('<th scope="row">Shopee: Kalyeworks Official</th>', $html);
        $this->assertStringContainsString('<th scope="row">Lazada: Corvo Trail Official</th>', $html);
    }

    public function test_a_horizontal_chart_shows_one_series(): void
    {
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('A horizontal chart shows one series.');

        Blade::render('<x-ui.chart caption="Two" horizontal :labels="[\'A\']" :series="[[\'label\' => \'One\', \'values\' => [1]], [\'label\' => \'Two\', \'values\' => [2]]]" />');
    }

    public function test_the_dashboard_draws_orders_by_store_horizontally(): void
    {
        $view = file_get_contents(resource_path('views/dashboard/index.blade.php'));
        $this->assertNotFalse($view);

        $this->assertStringContainsString(':caption="\'Orders by store, \'.$rangeHeading"', $view);
        $this->assertStringContainsString('horizontal data-slices-chart />', $view);
    }
}
