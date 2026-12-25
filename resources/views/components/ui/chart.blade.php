{{-- A chart in the one kit look: a bar chart of one to three series over labels, two or three
     series standing side by side in each label's group. type is bar, the only kind kept. The
     plot is drawn by the admin script; the same numbers sit in a table under it, read out to
     screen readers and shown when the script cannot run. labels: the x values as text; series:
     each ['label' => ..., 'values' => [...]] in label order. prefix and suffix wrap each value
     in the readout and the table (a currency symbol from the app's money helper, a unit);
     decimals is the places shown. caption names the chart; title, when given, heads the
     figure. height is the plot's height in px. loading draws the chart's shape while the data
     is fetched; with no labels the empty line shows. horizontal lays one series out as a row
     per label, its name in full beside its bar, for long names such as stores; height is then
     the space held while loading. --}}
@props([
    'caption',
    'labels' => [],
    'series' => [],
    'type' => 'bar',
    'title' => null,
    'prefix' => '',
    'suffix' => '',
    'decimals' => 0,
    'height' => 240,
    'loading' => false,
    'horizontal' => false,
    'empty' => 'No data for this period',
])
@php
    if ($type !== 'bar') {
        throw new InvalidArgumentException("A chart is a bar chart, not {$type}.");
    }
    if ($horizontal && count((array) $series) > 1) {
        throw new InvalidArgumentException('A horizontal chart shows one series.');
    }
    $labels = array_values(array_map('strval', (array) $labels));
    $series = array_values(array_slice(array_map(fn ($one) => [
        'label' => (string) ($one['label'] ?? ''),
        'values' => array_values(array_map(fn ($v) => is_numeric($v) ? $v + 0 : null, (array) ($one['values'] ?? []))),
    ], (array) $series), 0, 3));
    $hasData = ! $loading && $labels !== [] && $series !== [];
    $decimals = max(0, min(4, (int) $decimals));
    $height = max(120, min(640, (int) $height));
    $show = fn ($v) => $v === null ? '' : $prefix.number_format((float) $v, $decimals).$suffix;
    $heights = [120, 160, 200, 240, 280, 320, 360, 400, 480, 560, 640];
    $band = collect($heights)->first(fn ($h) => $h >= $height) ?? 640;
@endphp
<figure {{ $attributes->class(['chart', 'chart--'.$type, 'chart--horizontal' => $horizontal, 'is-loading' => $loading])->merge(['data-chart' => $hasData ? '' : null, 'aria-busy' => $loading ? 'true' : null]) }}>
    @if ($title !== null)
        <figcaption class="chart__title">{{ $title }}</figcaption>
    @endif
    @if ($hasData && count($series) > 1)
        <ul class="chart__keys">
            @foreach ($series as $i => $one)
                <li class="chart__key chart__key--{{ $i + 1 }}">{{ $one['label'] }}</li>
            @endforeach
        </ul>
    @endif
    @if ($loading)
        <div class="chart__plot chart__plot--h{{ $band }} chart__plot--wait" aria-hidden="true"></div>
        <span class="sr-only">Loading</span>
    @elseif (! $hasData)
        <div class="chart__plot chart__plot--h{{ $band }} chart__none"><x-ui.icon name="chart" /><span>{{ $empty }}</span></div>
    @else
        <div @class(['chart__plot', 'chart__plot--rows' => $horizontal, 'chart__plot--h'.$band => ! $horizontal]) data-chart-plot data-height="{{ $height }}" aria-hidden="true"></div>
        <p class="chart__readout mono" data-chart-readout aria-hidden="true" hidden></p>
        <script type="application/json" data-chart-data>{!! json_encode(['labels' => $labels, 'series' => $series, 'prefix' => (string) $prefix, 'suffix' => (string) $suffix, 'decimals' => $decimals], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        <div class="chart__table">
            <table class="table">
                <caption>{{ $caption }}</caption>
                <thead><tr><th scope="col"><span class="sr-only">Label</span></th>@foreach ($series as $one)<th scope="col" class="num">{{ $one['label'] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($labels as $i => $label)
                        <tr><th scope="row">{{ $label }}</th>@foreach ($series as $one)<td class="num mono">{{ $show($one['values'][$i] ?? null) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</figure>
