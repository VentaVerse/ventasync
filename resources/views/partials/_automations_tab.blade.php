@php
    $hostForm = $form ?? null;
    $jobs = \App\Models\ScheduledJob::query()
        ->where('extension', $extension)
        ->when($storeId ?? null, fn($q, $sid) => $q->where('store_id', $sid))
        ->orderBy('id')
        ->get();

    $settingModel = match ($extension) {
        'shopee' => \Extensions\Shopee\Models\ShopeeStore::class,
        'lazada' => \Extensions\Lazada\Models\LazadaStore::class,
        'tiktok' => \Extensions\TikTok\Models\TikTokStore::class,
        default  => null,
    };
    $setting = ($settingModel && class_exists($settingModel)) ? $settingModel::query()->first() : null;

    $hasOrdersWindow  = $setting !== null
        && \Illuminate\Support\Facades\Schema::hasColumn($setting->getTable(), 'sync_last_days');
    $hasReturnsWindow = $setting !== null
        && \Illuminate\Support\Facades\Schema::hasColumn($setting->getTable(), 'sync_last_days_returns');

    $reviewsJob = $jobs->firstWhere('command', "{$extension}:sync-reviews");
    $hasReviewsWindow = $reviewsJob !== null;

    $payoutsJob = $jobs->firstWhere('command', "{$extension}:sync-payouts");
    $hasPayoutsWindow = $payoutsJob !== null;

    $autoForm = $hostForm ?? ('automations-' . $extension);
    $windows = [];
    if (! $hostForm && $hasOrdersWindow) {
        $windows[] = ['windows[sync_last_days]', 'Orders, look back', $setting->sync_last_days ?? '', '14', null];
    }
    if (! $hostForm && $hasReturnsWindow) {
        $windows[] = ['windows[sync_last_days_returns]', 'Returns, look back', $setting->sync_last_days_returns ?? '', '14', null];
    }
    if (! $hostForm && $hasReviewsWindow) {
        $windows[] = ['jobs[' . $reviewsJob->id . '][days]', 'Reviews, look back', $reviewsJob->getOption('days', 7), '7', null];
    }
    if (! $hostForm && $hasPayoutsWindow) {
        $windows[] = ['jobs[' . $payoutsJob->id . '][days]', 'Payouts, look back', $payoutsJob->getOption('days', \App\Support\PayoutStatus::DEFAULT_LOOKBACK_DAYS), (string) \App\Support\PayoutStatus::DEFAULT_LOOKBACK_DAYS, 'An order still not paid out after this many days is marked No payout found and no longer checked. Raise it to check older orders again.'];
    }
@endphp

<div class="ch-auto">
    @if(! $hostForm)
        <form method="POST" action="{{ route('automations.batch_update') }}" id="{{ $autoForm }}" data-save-mode="beside" novalidate>
            @csrf
            <input type="hidden" name="extension" value="{{ $extension }}">
    @endif

    @if($windows !== [])
        <x-ui.settings-sheet title="Sync windows" id="automations-windows-{{ $extension }}"
            line="How far back to look when fetching orders, returns, reviews and payouts. Applied to the matching jobs below.">
            @foreach($windows as [$wName, $wLabel, $wValue, $wPlaceholder, $wHelp])
                <x-ui.input :name="$wName" :label="$wLabel" type="number" :value="$wValue" :placeholder="$wPlaceholder" min="1" max="365" mono num suffix="days" :help="$wHelp" />
            @endforeach
        </x-ui.settings-sheet>
    @endif

    <x-ui.table caption="Scheduled jobs" phone="cards" :rows="false" class="ch-auto__jobs">
        <x-slot:head>
            <tr>
                <th class="ch-auto__on"><span class="sr-only">On</span></th>
                <th>Job</th>
                <th>Every</th>
                <th>Last run</th>
                <th class="ch-auto__act"><span class="sr-only">Run</span></th>
            </tr>
        </x-slot:head>
        @foreach($jobs as $job)
            @php
                $statusState = $job->last_run_at
                    ? ($job->last_run_ok === false ? 'fail' : ($job->last_run_ok === true ? 'ok' : 'pending'))
                    : 'never';
            @endphp
            <tr @class(['ch-auto__row', 'is-off' => ! $job->enabled])>
                <td class="ch-auto__on" data-label="On">
                    <label class="switch" title="Enable or disable this job">
                        <input type="checkbox" role="switch" name="jobs[{{ $job->id }}][enabled]" value="1" @checked($job->enabled) form="{{ $autoForm }}" aria-label="Run {{ $job->display_name }} on its schedule">
                        <span class="switch__track" aria-hidden="true"></span>
                    </label>
                </td>
                <td data-label="Job">
                    <span class="ch-auto__name"><span class="ch-auto__dot" data-state="{{ $statusState }}" aria-hidden="true"></span>{{ $job->display_name }}</span>
                </td>
                <td data-label="Every">
                    <div class="ch-auto__cadence">
                        <input id="automation-{{ $job->id }}-cadence" type="number" name="jobs[{{ $job->id }}][cadence_value]" form="{{ $autoForm }}"
                               value="{{ $job->cadence_value }}" min="1" max="9999" class="input input--row mono num" required aria-label="How often {{ $job->display_name }} runs">
                        <select name="jobs[{{ $job->id }}][cadence_unit]" class="select select--row" aria-label="Cadence unit" form="{{ $autoForm }}">
                            <option value="minute" @selected($job->cadence_unit === 'minute')>min</option>
                            <option value="hour" @selected($job->cadence_unit === 'hour')>hr</option>
                            <option value="day" @selected($job->cadence_unit === 'day')>day</option>
                        </select>
                    </div>
                </td>
                <td data-label="Last run">
                    @if($job->last_run_at)
                        <time class="mono" datetime="{{ $job->last_run_at->toIso8601String() }}">{{ $job->last_run_at->format('M d, H:i') }}</time>
                        @if($job->last_run_ok === true)
                            <x-ui.badge state="good">OK</x-ui.badge>
                        @elseif($job->last_run_ok === false)
                            <x-ui.badge state="bad">Failed</x-ui.badge>
                            @php($failedUrl = \App\Channels\Support\PushFailureLink::for($job, $storeId ?? null))
                            @if($failedUrl)
                                <a class="link ch-auto__failed" href="{{ $failedUrl }}">See which products failed</a>
                            @endif
                        @endif
                    @else
                        <span class="ink-3">never</span>
                    @endif
                </td>
                <td class="ch-auto__act">
                    <x-ui.button type="submit" size="row" form="automation-run-{{ $job->id }}"
                        title="Run {{ $job->display_name }} now, without waiting for the schedule">Run now</x-ui.button>
                </td>
            </tr>
        @endforeach
    </x-ui.table>

    @if(! $hostForm)
            <div class="form-acts">
                <x-ui.button data-discard data-when-dirty>Discard</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save All Automations</x-ui.button>
            </div>
        </form>
    @endif

    @foreach($jobs as $job)
        <form id="automation-run-{{ $job->id }}" method="POST" action="{{ route('automations.run', $job->id) }}"
              data-run-name="{{ $job->display_name }}">
            @csrf
        </form>
    @endforeach
    @include('partials.automation-run-modal', ['stepUrl' => route('automations.run_step', ['run' => 0]), 'stopUrl' => route('automations.run_stop', ['run' => 0])])
</div>
