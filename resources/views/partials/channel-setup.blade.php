@php $run = $run ?? false; $storeName = $storeName ?? ''; @endphp
<x-ui.modal id="channel-setup" :title="'Setting up '.($storeName ?: 'this store')" :open="$run">
    <div class="ch-setup" data-channel-setup
         data-setup-steps="{{ json_encode(array_values($steps), JSON_UNESCAPED_SLASHES) }}"
         data-setup-run="{{ $run ? '1' : '0' }}">
        @csrf
        <p class="note">Reading from {{ $channelLabel }} what every push needs. Keep this tab open.</p>
        <div class="ch-setup__bar" role="progressbar" aria-label="Setup progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-setup-bar>
            <div class="ch-setup__fill" data-setup-fill></div>
        </div>
        <ol class="ch-setup__steps" data-setup-list>
            @foreach($steps as $step)
                <li class="ch-setup__step" data-setup-step data-state="waiting">
                    <span class="ch-setup__name">{{ $step['label'] }}</span>
                    <span class="ch-setup__state" data-step-state>Waiting</span>
                    <span class="ch-setup__note" data-step-note></span>
                </li>
            @endforeach
        </ol>
        <p class="ch-setup__status" role="status" aria-live="polite" data-setup-status></p>
    </div>
    <x-slot:foot>
        <x-ui.button variant="primary" data-setup-done data-close hidden>Continue</x-ui.button>
    </x-slot:foot>
</x-ui.modal>
