@props(['channel', 'storeId' => null, 'formId', 'channelLabel', 'beginUrl', 'stepUrl', 'stopUrl', 'stateUrl'])
@php
    $resumable = \App\Models\OrderFetchRun::resumable($channel, $storeId !== null ? (int) $storeId : null);
    $resumableState = $resumable ? $resumable->toState() : null;
    $resumableWhen = $resumable?->updated_at?->diffForHumans();
@endphp
<div class="of" data-order-fetch data-form="{{ $formId }}" data-channel="{{ $channelLabel }}"
     data-begin-url="{{ $beginUrl }}" data-step-url="{{ $stepUrl }}" data-stop-url="{{ $stopUrl }}" data-state-url="{{ $stateUrl }}"
     @if($resumableState) data-resumable='@json($resumableState)' data-resumable-when="{{ $resumableWhen }}" @endif hidden>

    <div class="of-strip" data-of-strip role="status" aria-live="polite" hidden>
        <span class="of-strip__title" data-of-title>Fetching orders from {{ $channelLabel }}</span>
        <div class="of-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-of-bar><div class="of-bar__fill" data-of-fill></div></div>
        <span class="of-strip__count" data-of-count></span>
        <span class="of-strip__verdict" data-of-verdict hidden></span>
        <button type="button" class="btn btn--secondary btn--row" data-of-open data-open="of-sheet-{{ $channel }}">Open</button>
        <button type="button" class="btn btn--secondary btn--row" data-of-retry hidden>Try again</button>
        <button type="button" class="btn btn--secondary btn--row" data-of-stop>Stop</button>
        <button type="button" class="btn btn--primary btn--row" data-of-close hidden>Close</button>
    </div>

    <x-ui.modal :id="'of-sheet-'.$channel" :title="'Fetching orders from '.$channelLabel">
        <div class="of-run">
        <p class="of-run__sub" data-of-sheet-sub></p>
        <div class="of-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-of-bar><div class="of-bar__fill" data-of-fill></div></div>
        <div class="of-run__count"><span data-of-count></span><span class="of-run__page" data-of-page></span></div>
        <p class="of-run__verdict" data-of-verdict hidden></p>
        <ul class="of-ledger" data-of-ledger></ul>
        </div>
        <x-slot:foot>
            <x-ui.button data-of-startover data-close hidden>Start over</x-ui.button>
            <x-ui.button data-of-retry hidden>Try again</x-ui.button>
            <x-ui.button data-of-stop>Stop after this page</x-ui.button>
            <x-ui.button data-of-minimise data-close>Keep working</x-ui.button>
            <x-ui.button variant="primary" data-of-continue hidden>Continue</x-ui.button>
            <x-ui.button variant="primary" data-of-close data-close hidden>Close</x-ui.button>
        </x-slot:foot>
    </x-ui.modal>
</div>
