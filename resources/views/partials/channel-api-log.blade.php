@php
    $modeLabels = \App\Support\ApiLogMode::labels();
    $keepDays = \App\Support\ApiLogPanel::keepDays();
    $showErrors = request('log_show') === 'errors';
    $logQ = trim((string) request('log_q', ''));
    $filtered = $showErrors || $logQ !== '';
@endphp

<x-ui.settings-sheet title="Recording" id="api-log-recording"
    :line="'Everything keeps each request sent to '.$logChannel.' and the answer. Errors only keeps the failed calls. Rows older than '.$keepDays.' days are removed nightly.'">
    <div class="set-sheet__row">
        @if($canManage)
            <form method="POST" action="{{ $modeUrl }}" class="seg" role="group" aria-label="What the API log records">
                @csrf
                @foreach($modeLabels as $mode => $label)
                    <button type="submit" name="mode" value="{{ $mode }}" class="seg__opt"
                            aria-pressed="{{ $logMode === $mode ? 'true' : 'false' }}"
                            @if($logMode === $mode) aria-current="true" @endif>{{ $label }}</button>
                @endforeach
            </form>
        @else
            <x-ui.badge :state="$logMode === \App\Support\ApiLogMode::OFF ? 'neutral' : 'good'">{{ $modeLabels[$logMode] ?? 'Everything' }}</x-ui.badge>
        @endif
    </div>
</x-ui.settings-sheet>

<section class="ch-log" aria-labelledby="api-log-calls">
    <div class="ch-log__head">
        <h2 class="set-sheet__title" id="api-log-calls">Recent calls</h2>
        @if($canManage && $clearUrl && $logs->total() > 0)
            <form method="POST" action="{{ $clearUrl }}">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" variant="danger" size="row" icon="trash"
                    :data-confirm="'Delete every recorded '.$logChannel.' API call?'"
                    data-confirm-text="This cannot be undone."
                    data-confirm-label="Delete all">Delete all</x-ui.button>
            </form>
        @endif
    </div>
    <div class="ltools">
        <nav class="seg" aria-label="Which calls to show">
            <a class="seg__opt" href="{{ request()->fullUrlWithQuery(['log_show' => null, 'logPage' => null]) }}"
               @if(!$showErrors) aria-current="true" @endif>All</a>
            <a class="seg__opt" href="{{ request()->fullUrlWithQuery(['log_show' => 'errors', 'logPage' => null]) }}"
               @if($showErrors) aria-current="true" @endif>Errors</a>
        </nav>
        <form method="GET" action="{{ request()->url() }}" class="ltools__search" role="search" aria-label="API calls">
            <input type="hidden" name="tab" value="logs">
            @if($showErrors)<input type="hidden" name="log_show" value="errors">@endif
            <label class="lsearch">
                <span class="sr-only">Show only calls whose path contains this</span>
                <x-ui.icon name="search" />
                <input class="input" type="search" name="log_q" value="{{ $logQ }}" placeholder="Filter by path" maxlength="200">
            </label>
        </form>
        <x-ui.button variant="ghost" :href="request()->fullUrl()" icon="history" label="Refresh the call list" title="Refresh this list (keeps the filters and this tab)" />
    </div>

    @if($logs->total() === 0)
        <section class="sheet" aria-label="Recent calls">
            @if($filtered)
                <x-ui.empty icon="search" title="Nothing matches" line="No recorded call fits the current filter. Clear it to see everything that was kept.">
                    <x-ui.button :href="request()->fullUrlWithQuery(['log_show' => null, 'log_q' => null, 'logPage' => null])">Clear filters</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="file" title="Nothing recorded yet" line="Calls appear here as soon as a sync runs, provided recording is on." />
            @endif
        </section>
    @else
        <x-ui.table caption="Recent API calls" phone="cards" :rows="false" class="ch-log__table">
            <x-slot:head>
                <tr>
                    <th class="ch-col-when">When</th>
                    <th class="ch-col-method">Method</th>
                    <th>Path</th>
                    @if($map['signed'] ?? null)<th class="ch-col-auth">Signed</th>@endif
                    <th class="num">Status</th>
                    @if($map['ms'] ?? null)<th class="num">Time</th>@endif
                </tr>
            </x-slot:head>
            @foreach($logs as $log)
                @php $rowOk = (bool) ($map['okFn'])($log); @endphp
                <tr>
                    <td class="ch-col-when" data-label="When"><span class="mono">{{ $log->created_at?->format('M d, H:i:s') }}</span></td>
                    <td class="ch-col-method" data-label="Method">
                        <x-ui.badge :state="$rowOk ? 'good' : 'bad'">{{ $log->method }}</x-ui.badge>
                    </td>
                    <td data-label="Path">
                        @if(($map['pack'] ?? null) && !empty($log->{$map['pack']}))
                            <span class="rowsub">{{ $log->{$map['pack']} }}</span>
                        @endif
                        <span class="mono ch-code">{{ $log->{$map['path']} }}</span>
                        @if(!$rowOk && $log->{$map['response']})
                            <span class="ch-err">{{ \Illuminate\Support\Str::limit(json_encode($log->{$map['response']}), 120) }}</span>
                        @endif
                        <details class="ch-fold">
                            <summary>Request and response</summary>
                            <span class="ch-fold__label">{{ $map['requestLabel'] }}</span>
                            <pre class="ch-pre">{{ $log->{$map['request']} ? json_encode($log->{$map['request']}, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : 'Nothing sent (a GET request)' }}</pre>
                            <span class="ch-fold__label">Response</span>
                            <pre class="ch-pre">{{ $log->{$map['response']} ? json_encode($log->{$map['response']}, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : 'Empty response' }}</pre>
                        </details>
                    </td>
                    @if($map['signed'] ?? null)
                        <td class="ch-col-auth" data-label="Signed">{{ $log->{$map['signed']} ? 'Yes' : 'No' }}</td>
                    @endif
                    <td class="num" data-label="Status"><span class="mono">{{ $log->{$map['status']} ?? '-' }}</span></td>
                    @if($map['ms'] ?? null)
                        <td class="num" data-label="Time"><span class="mono">{{ $log->{$map['ms']} !== null ? $log->{$map['ms']} . ' ms' : '-' }}</span></td>
                    @endif
                </tr>
            @endforeach
        </x-ui.table>
        @include('partials.channel-pages', ['paginator' => $logs])
    @endif
</section>
