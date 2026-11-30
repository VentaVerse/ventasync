@php
    $result = session('review_result');
@endphp

@if($result)
    <div class="rv-flash" role="status" aria-live="polite">
        @if($result)
            <div class="od-note {{ ($result['ok'] ?? false) ? 'od-note--ok' : 'od-note--fail' }}">
                <span class="od-note__body">{{ $result['message'] ?? '' }}</span>
            </div>
        @endif
    </div>
@endif
