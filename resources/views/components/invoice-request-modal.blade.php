@props([
    'invoice'   => null,
    'reference' => '',
])

@php
    if (!is_array($invoice) || ($invoice['is_requested'] ?? false) !== true) {
        return;
    }

    $modalId    = 'invoiceModal_' . preg_replace('/[^a-zA-Z0-9]/', '', (string) $reference);
    $type       = ucfirst((string) ($invoice['type'] ?? ''));
    $name       = (string) ($invoice['name'] ?? '');
    $tin        = (string) ($invoice['tin'] ?? '');
    $email      = (string) ($invoice['email'] ?? '');
    $phone      = (string) ($invoice['phone'] ?? '');
    $address    = is_array($invoice['address'] ?? null) ? $invoice['address'] : [];
    $fullAddr   = (string) ($address['full'] ?? '');
@endphp

<x-ui.button size="row" icon="file" data-open="{{ $modalId }}" title="The customer asked for an invoice">Invoice</x-ui.button>

<x-ui.modal :id="$modalId" title="Invoice request">
    <x-ui.banner state="info">The customer asked for {{ $type !== '' ? 'a '.strtolower($type).' invoice' : 'an invoice' }}.</x-ui.banner>
    <div class="kvs kvs--after fq-invoice__kvs">
        <div class="kv"><span>Customer</span><span>{{ $name !== '' ? $name : '-' }}</span></div>
        <div class="kv"><span>TIN</span><span><span class="mono" id="{{ $modalId }}-tin">{{ $tin !== '' ? $tin : '-' }}</span>@if($tin !== '') <x-ui.button variant="ghost" size="row" icon="copy" :data-copy="$modalId.'-tin'">Copy</x-ui.button>@endif</span></div>
        <div class="kv"><span>Email</span><span><span id="{{ $modalId }}-email">{{ $email !== '' ? $email : '-' }}</span>@if($email !== '') <x-ui.button variant="ghost" size="row" icon="copy" :data-copy="$modalId.'-email'">Copy</x-ui.button>@endif</span></div>
        <div class="kv"><span>Telephone</span><span>{{ $phone !== '' ? $phone : '-' }}</span></div>
        <div class="kv"><span>Address</span><span><span id="{{ $modalId }}-address">{{ $fullAddr !== '' ? $fullAddr : '-' }}</span>@if($fullAddr !== '') <x-ui.button variant="ghost" size="row" icon="copy" :data-copy="$modalId.'-address'">Copy</x-ui.button>@endif</span></div>
    </div>
    <x-slot:foot>
        <x-ui.button data-close>Close</x-ui.button>
    </x-slot:foot>
</x-ui.modal>
