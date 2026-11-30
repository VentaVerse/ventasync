{{-- A page-level state, placed under the page header: a fact, never instructions. state: good,
     warn, bad or info. One action at most, in the action slot. Only an info banner can be
     dismissed. --}}
@props(['state' => 'info', 'dismissible' => false])
@php
    $icon = ['good' => 'check-circle', 'warn' => 'alert', 'bad' => 'alert', 'info' => 'info'][$state] ?? 'info';
@endphp
<div {{ $attributes->class(['banner', 'banner--'.$state])->merge(['role' => $state === 'bad' ? 'alert' : 'status']) }}>
    <x-ui.icon :name="$icon" />
    <div class="banner__body">{{ $slot }}</div>
    @if (isset($action) || ($dismissible && $state === 'info'))
        <div class="banner__act">
            {{ $action ?? '' }}
            @if ($dismissible && $state === 'info')
                <x-ui.button variant="ghost" icon="x" label="Dismiss" data-dismiss />
            @endif
        </div>
    @endif
</div>
