@if (! empty($storeOptions))
<form method="GET" action="{{ route('dashboard') }}" class="dstore" role="search" aria-label="Store">
    <input type="hidden" name="range" value="{{ $range }}">
    <label class="sr-only" for="db-store">Store</label>
    <select class="select dsel" id="db-store" name="store" data-autosubmit>
        <option value="" @selected($storeKey === '')>All stores</option>
        @foreach (collect($storeOptions)->groupBy('channel') as $channel => $stores)
            <optgroup label="{{ $channel }}">
                @foreach ($stores as $s)
                    <option value="{{ $s['key'] }}" @selected($storeKey === $s['key'])>{{ $s['label'] }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <noscript><x-ui.button type="submit">Show</x-ui.button></noscript>
</form>
@endif
