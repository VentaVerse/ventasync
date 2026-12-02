@php
    $flash = $flash ?? null;
    $flashName = $flashName ?? null;
@endphp
<x-ui.modal id="st-token-modal" :title="$flashName ? 'Token for '.$flashName : 'Token'" :open="$flash !== null" data-token-modal>
    <p class="note" data-token-status role="status" @if ($flash) hidden @endif></p>
    <div class="set-code" data-token-row @unless ($flash) hidden @endunless>
        <input class="set-code__text" id="st-token-value" type="text" readonly autocomplete="off" spellcheck="false"
            data-select-on-focus aria-label="API token" value="{{ $flash }}" @if ($flash) data-token-flash @endif>
        <x-ui.button size="row" icon="copy" data-copy="st-token-value">Copy</x-ui.button>
    </div>
    @if ($flash)
        <p class="note note--after">Copy it now and keep it somewhere safe. Anyone holding it can use what this application is granted.</p>
    @endif
    <x-slot:foot>
        <x-ui.button data-close>Done</x-ui.button>
    </x-slot:foot>
</x-ui.modal>
