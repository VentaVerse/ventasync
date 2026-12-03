@php
    $ok = (bool) ($result['ok'] ?? false);
    $mode = $mode ?? 'full';
    $title = (string) ($result['title'] ?? 'Result');
    $answerText = null;
    if (!$ok) {
        $answerRaw = is_array($result['data'] ?? null) ? $result['data'] : ['body' => ['message' => (string) ($result['data'] ?? '')], 'ok' => false];
        $answerText = \App\Support\ChannelAnswer::errorText($channel, $answerRaw);
    }
@endphp
@if($mode === 'note')
    <x-ui.banner :state="$ok ? 'good' : 'bad'" class="ch-result-note">
        @if($ok)
            <strong>{{ $title }} succeeded.</strong>
        @else
            <strong>{{ $title }} did not go through.</strong>
            @include('partials.channel-answer', ['channel' => $channel, 'raw' => $answerText, 'settingsRoute' => null, 'kit' => true])
        @endif
        @unless($ok)
            <x-slot:action>
                <x-ui.button size="row" :href="request()->fullUrlWithQuery(['tab' => 'logs'])">See the API log</x-ui.button>
            </x-slot:action>
        @endunless
    </x-ui.banner>
@else
    <x-ui.settings-sheet title="Last result" :line="$title" id="api-last-result">
        <x-slot:tools>
            <x-ui.badge :state="$ok ? 'good' : 'bad'">{{ $ok ? 'Succeeded' : 'Failed' }}</x-ui.badge>
        </x-slot:tools>
        <div class="set-sheet__pad">
            @if(!$ok)
                <div class="note">@include('partials.channel-answer', ['channel' => $channel, 'raw' => $answerText, 'settingsRoute' => null, 'kit' => true])</div>
                <details class="ch-fold">
                    <summary>Full response</summary>
                    <pre class="ch-pre">{{ json_encode($result['data'] ?? $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                </details>
            @else
                <pre class="ch-pre">{{ json_encode($result['data'] ?? $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            @endif
        </div>
    </x-ui.settings-sheet>
@endif
