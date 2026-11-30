{{-- One short sentence saying what happened. An error stays until dismissed; any other leaves
     after five seconds. --}}
@props(['state' => 'good'])
@php
    $icon = ['good' => 'check-circle', 'warn' => 'alert', 'bad' => 'alert', 'info' => 'info'][$state] ?? 'info';
@endphp
<div {{ $attributes->class(['toast', 'toast--'.$state])->merge(['role' => $state === 'bad' ? 'alert' : 'status', 'data-state' => $state]) }}>
    <x-ui.icon :name="$icon" />
    <p class="toast__text">{{ $slot }}</p>
    <x-ui.button variant="ghost" icon="x" label="Dismiss" data-dismiss />
</div>
