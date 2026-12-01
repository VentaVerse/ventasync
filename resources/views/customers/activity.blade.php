{{-- The customer's activity, on the customer page's Activity tab: who changed what, newest first. --}}
@php
    $activities = \App\Support\CustomerAdapters\CustomerActivity::entries($customer);
@endphp
<section class="sheet" aria-labelledby="customer-activity-title" data-activity>
    <div class="sheet__head"><h2 class="sheet__title" id="customer-activity-title">Activity</h2></div>
    @if ($activities->isEmpty())
        <p class="note">No activity recorded yet.</p>
    @else
        <ol class="hist" aria-label="Activity">
            @foreach ($activities as $activity)
                <li class="hist__item">
                    <div class="hist__head">
                        <span>{{ \App\Support\CustomerAdapters\CustomerActivity::sentence($activity) }}@if ($activity->user_name) <span class="ink-3">by {{ $activity->user_name }}</span>@endif</span>
                        <span class="mono hist__date" title="{{ $activity->created_at?->diffForHumans() }}">{{ $activity->created_at?->format('Y-m-d H:i') }}</span>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</section>
