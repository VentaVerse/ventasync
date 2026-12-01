{{-- VentaSync's own customer field: the TIN printed on invoices. --}}
@if ($readonly)
    <div class="kv"><span>TIN</span>@if (filled($customer->tin))<span class="mono">{{ $customer->tin }}</span>@else<span class="ink-3">None</span>@endif</div>
@else
    <x-ui.input name="tin" label="TIN" mono :value="$customer?->tin" maxlength="32" autocomplete="off" />
@endif
