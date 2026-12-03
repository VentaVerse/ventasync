@props(['order' => null])
@php $buyerNote = \App\Support\Fulfillment\BuyerNotes::of($order); @endphp
@if($buyerNote !== '')
    <span class="fq-note" title="{{ $buyerNote }}"><span class="fq-note__key">Buyer note</span><span class="fq-note__text">{{ $buyerNote }}</span></span>
@endif
