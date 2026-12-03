@php
    $storeName = (string) ($storeName ?? '');
    $channelLabel = $channelLabel ?? 'the channel';
    $open = $open ?? $errors->has('confirm_name');
    $holds = $holds ?? ('its listings, links, couriers, ' . $channelLabel . ' orders and returns, and its API log');
@endphp
<x-ui.modal id="channel-delete" :title="'Delete '.($storeName !== '' ? $storeName : 'this store')" :open="$open">
    <form method="POST" action="{{ $action }}" id="channel-delete-form" class="ch-delete" data-channel-delete novalidate>
        @csrf
        <ul class="ch-delete__list">
            <li>{{ ucfirst($holds) }} go with it.</li>
            <li>Sales already imported stay, under the name {{ $storeName !== '' ? $storeName : 'of this store' }}.</li>
            <li>There is no undo.</li>
        </ul>
        <x-ui.input name="confirm_name" id="cs-delete-name" label="Type the store name to confirm" :required="true" autocomplete="off" data-delete-name data-expect="{{ $storeName }}" />
    </form>
    <x-slot:foot>
        <x-ui.button data-close>Keep the store</x-ui.button>
        <x-ui.button type="submit" variant="danger-confirm" form="channel-delete-form" data-delete-submit disabled>Delete this store</x-ui.button>
    </x-slot:foot>
</x-ui.modal>
