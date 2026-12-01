@php
    $canManage = auth()->user()?->hasPermission('manage_settings/error_log') ?? false;
    $toneFor = ['danger' => 'bad', 'warning' => 'warn', 'info' => 'info', 'neutral' => 'neutral'];
    $activityUrl = \App\Support\Navigation::allows('ext.audit.activity-log.index') ? route('ext.audit.activity-log.index') : null;
    $apiLogs = \App\Support\ApiLogLinks::for(auth()->user());

    $entries = collect($lines)->reverse()->values()->map(function ($line) {
        $ok = preg_match(
            '/^\[(?<at>[^\]]+)\]\s+(?<level>E_[A-Z0-9_]+):\s+(?<message>.*?)(?:\s+in\s+(?<file>[^ ]+):(?<line>\d+))?(?:\s+\|\s+(?<where>[^|]*?))?(?:\s+\|\s+(?<who>[^|]*?))?$/',
            $line,
            $m
        );

        if (! $ok) {
            return ['raw' => $line, 'level' => null, 'at' => null, 'message' => $line,
                    'file' => null, 'line' => null, 'where' => null, 'who' => null];
        }

        return [
            'raw'     => $line,
            'level'   => $m['level'],
            'at'      => $m['at'],
            'message' => trim($m['message']),
            'file'    => $m['file'] ?? null,
            'line'    => $m['line'] ?? null,
            'where'   => trim($m['where'] ?? ''),
            'who'     => trim($m['who'] ?? ''),
        ];
    });

    $severity = function (?string $level): array {
        if ($level === null) {
            return ['key' => 'other', 'label' => 'Unparsed', 'tone' => 'neutral'];
        }
        if (str_contains($level, 'DEPRECATED') || str_contains($level, 'STRICT')) {
            return ['key' => 'deprecated', 'label' => 'Deprecated', 'tone' => 'neutral'];
        }
        if (str_contains($level, 'ERROR')) {
            return ['key' => 'error', 'label' => 'Error', 'tone' => 'danger'];
        }
        if (str_contains($level, 'WARNING')) {
            return ['key' => 'warning', 'label' => 'Warning', 'tone' => 'warning'];
        }
        return ['key' => 'notice', 'label' => 'Notice', 'tone' => 'info'];
    };

    $entries = $entries->map(fn ($e) => $e + ['sev' => $severity($e['level'])]);
    $counts = $entries->groupBy(fn ($e) => $e['sev']['key'])->map->count();

    $filters = [
        ''           => 'Everything',
        'error'      => 'Errors',
        'warning'    => 'Warnings',
        'notice'     => 'Notices',
        'deprecated' => 'Deprecations',
    ];
@endphp
<x-settings.shell active="logs">
    <x-ui.settings-sheet title="Error log" line="PHP warnings, notices and deprecations VentaSync caught. Fatal errors go to the Laravel log.">
        @if ($canManage)
            <x-slot:tools>
                <form method="POST" action="{{ route('error_log.test') }}">
                    @csrf
                    <x-ui.button type="submit" size="row">Write a test line</x-ui.button>
                </form>
                <x-ui.button type="submit" form="st-log-clear" size="row" variant="danger"
                    data-confirm="Empty error.log?" data-confirm-text="Every line below is deleted from the file. This cannot be undone." data-confirm-label="Empty the file">Empty the file</x-ui.button>
            </x-slot:tools>
        @endif
        <div class="set-sheet__row">
            <span>File</span>
            <span class="mono set-log__path">{{ $logPath }}</span>
        </div>
        <div class="set-sheet__row">
            <span>Size</span>
            <span class="mono">{{ $sizeHuman }}</span>
        </div>
        <div class="set-sheet__row">
            <span>Writable</span>
            <x-ui.badge :state="$writable ? 'good' : 'bad'">{{ $writable ? 'Yes' : 'No, nothing new can be recorded' }}</x-ui.badge>
        </div>
        @if (! $logExists)
            <div class="set-sheet__pad"><p class="note">No error.log yet. It is made the first time VentaSync catches a PHP error.</p></div>
        @elseif ($entries->isEmpty())
            <div class="set-sheet__pad"><p class="note">The file is empty.@if ($canManage) Write a test line to check that errors are recorded.@endif</p></div>
        @else
            <div class="set-log" x-data="{ sev: '', term: '' }">
                <div class="set-sheet__row set-log__tools">
                    <div class="seg" role="radiogroup" aria-label="Show">
                        @foreach ($filters as $key => $label)
                            @if ($key === '' || ($counts[$key] ?? 0) > 0)
                                <button type="button" class="seg__opt" role="radio" :aria-checked="sev === '{{ $key }}' ? 'true' : 'false'" @click="sev = '{{ $key }}'">
                                    {{ $label }} <span class="mono">{{ number_format($key === '' ? $entries->count() : $counts[$key]) }}</span>
                                </button>
                            @endif
                        @endforeach
                    </div>
                    <label class="sr-only" for="st-log-q">Search these lines</label>
                    <input type="search" id="st-log-q" class="input input--row set-log__search" x-model="term" placeholder="Search these lines" autocomplete="off">
                </div>
                <ol class="set-log__list">
                    @foreach ($entries as $entry)
                        <li class="set-log__row" data-sev="{{ $entry['sev']['key'] }}" data-hay="{{ Str::lower($entry['raw']) }}"
                            x-show="(sev === '' || sev === '{{ $entry['sev']['key'] }}') && (term === '' || $el.dataset.hay.includes(term.toLowerCase()))">
                            <div class="set-log__top">
                                <x-ui.badge :state="$toneFor[$entry['sev']['tone']] ?? 'neutral'">{{ $entry['sev']['label'] }}</x-ui.badge>
                                @if ($entry['at'])<span class="mono set-log__at">{{ $entry['at'] }}</span>@endif
                                @if ($entry['level'])<span class="mono set-log__lvl">{{ $entry['level'] }}</span>@endif
                            </div>
                            <p class="set-log__msg">{{ $entry['message'] }}</p>
                            @if ($entry['file'] || $entry['where'] || $entry['who'])
                                <p class="set-log__meta mono">
                                    @if ($entry['file'])<span>{{ $entry['file'] }}:{{ $entry['line'] }}</span>@endif
                                    @if ($entry['where'])<span>{{ $entry['where'] }}</span>@endif
                                    @if ($entry['who'])<span>{{ $entry['who'] }}</span>@endif
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ol>
                <div class="set-sheet__pad"><p class="note">The last {{ number_format($entries->count()) }} {{ Str::plural('line', $entries->count()) }} in the file, newest first.</p></div>
            </div>
        @endif
    </x-ui.settings-sheet>
    @if ($canManage)
        <form id="st-log-clear" method="POST" action="{{ route('error_log.clear') }}" hidden>@csrf</form>
    @endif

    @if ($activityUrl !== null)
        <x-ui.settings-sheet title="Activity history" line="Who changed what, and when.">
            <div class="set-sheet__row">
                <span>Changes made in VentaSync, by person and date.</span>
                <x-ui.button size="row" :href="$activityUrl">Open activity history</x-ui.button>
            </div>
        </x-ui.settings-sheet>
    @endif

    <x-ui.settings-sheet title="API logs" line="Each store keeps its own log of the calls it makes, in its settings.">
        @forelse ($apiLogs as $log)
            <a class="set-sheet__row set-link" href="{{ $log['url'] }}">
                <span>{{ $log['channel'] }}: {{ $log['store'] }}</span>
                <span class="set-link__go">{{ $log['what'] }}<x-ui.icon name="chevron-right" /></span>
            </a>
        @empty
            <div class="set-sheet__pad"><p class="note">No store yet.</p></div>
        @endforelse
    </x-ui.settings-sheet>
</x-settings.shell>
