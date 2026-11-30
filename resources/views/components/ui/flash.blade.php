{{-- The toast region, top right. A message flashed to the session shows as a toast: status
     (what was done), warning, or error. The templates let a script add toasts of its own. --}}
@php
    $flashed = array_filter([
        'good' => session('status'),
        'warn' => session('warning'),
        'bad' => session('error'),
    ], fn ($message) => is_string($message) && $message !== '');
@endphp
<div class="toasts" id="admin-toasts" aria-live="polite">
    @foreach ($flashed as $state => $message)
        <x-ui.toast :state="$state">{{ $message }}</x-ui.toast>
    @endforeach
</div>
@foreach (['good', 'warn', 'bad', 'info'] as $state)
    <template id="admin-toast-{{ $state }}"><x-ui.toast :state="$state"></x-ui.toast></template>
@endforeach
