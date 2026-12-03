<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ChannelTrendBarsTest extends TestCase
{
    public function test_the_overview_draws_revenue_and_orders_as_kit_bar_charts(): void
    {
        $view = file_get_contents(resource_path('views/channels/workspace.blade.php'));
        $this->assertNotFalse($view);

        $this->assertSame(2, preg_match_all('/<x-ui\.chart type="bar" caption="(Revenue|Orders), last 30 days"/', $view));
        $this->assertStringNotContainsString('_trend-bars', $view);
    }

    public function test_a_period_with_sales_draws_a_bar_chart_and_an_empty_one_draws_none(): void
    {
        $chart = '<x-ui.chart type="bar" caption="Revenue" :labels="$labels" :series="[[\'label\' => \'Revenue\', \'values\' => $values]]" />';

        $drawn = Blade::render($chart, ['labels' => ['Nov 1', 'Nov 2', 'Nov 3'], 'values' => [1200, 0, 600]]);
        $this->assertStringContainsString('chart--bar', $drawn);
        $this->assertStringContainsString('data-chart', $drawn);

        $empty = Blade::render($chart, ['labels' => [], 'values' => []]);
        $this->assertStringNotContainsString('data-chart=', $empty);
    }
}
