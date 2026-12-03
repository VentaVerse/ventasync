@props(['listing' => null, 'key'])
@if($listing instanceof \Illuminate\Database\Eloquent\Model && \App\Channels\Listings\FilledFrom::has($listing, $key))
    <span class="chp-filled" data-filled-mark>Filled from store defaults</span>
@endif
