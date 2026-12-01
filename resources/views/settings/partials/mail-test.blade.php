<x-ui.settings-sheet title="Send a test" line="Sends one email with the saved settings.">
    <div class="field set-test">
        <span class="label"><label for="st-test-to">Send to</label></span>
        <span class="set-test__line">
            <input type="email" id="st-test-to" class="input" value="{{ auth()->user()->email ?? '' }}" placeholder="you@example.com" autocomplete="email">
            <x-ui.button id="st-test-send" data-test-mail="{{ route('settings.mail.test') }}" data-test-input="st-test-to" data-test-result="st-test-result">Send test</x-ui.button>
        </span>
        <p class="st-test__result" id="st-test-result" role="status" aria-live="polite" hidden></p>
    </div>
</x-ui.settings-sheet>
