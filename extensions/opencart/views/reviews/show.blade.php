@php
    use App\Support\ChannelStatusTone;

    $user = auth()->user();
    $canManage = $user?->hasPermission('manage_opencart/review') ?? false;

    $openCartOpen = in_array($review->opencart_sync_status, ['pending', 'error'], true);
    $ventaCartStatus = $review->ventacart_sync_status ?? 'pending';
    $ventaCartOpen = in_array($ventaCartStatus, ['pending', 'error'], true)
        && Route::has('ext.ventacart.reviews.push')
        && $canManage;
    $wcStatus = $review->woocommerce_sync_status ?? 'pending';
    $wcOpen = in_array($wcStatus, ['pending', 'error'], true)
        && Route::has('ext.woocommerce.reviews.push')
        && ($user?->hasPermission('manage_woocommerce/review') ?? false);

    $images = $review->images ?? [];
    $videos = $review->videos ?? [];
    $author = $review->author ?: 'Anonymous';
    $result = session('review_result');
    $tones = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'info' => 'info', 'neutral' => 'neutral'];
    $ocTone = $tones[ChannelStatusTone::toneFor('opencart.reviews', $review->opencart_sync_status)] ?? 'neutral';

    $stamp = new \Illuminate\Support\HtmlString(
        '<span>'.e(Str::headline($review->channel)).'</span><span aria-hidden="true">&middot;</span>'
        .'<span>Reviewed <span class="mono">'.e($review->reviewed_at ? $review->reviewed_at->format('Y-m-d H:i') : 'Unknown').'</span></span>'
        .'<span aria-hidden="true">&middot;</span><span>'.(int) $review->rating.' of 5</span>'
    );

    $targets = [
        ['OpenCart', $review->opencart_sync_status, $review->opencart_review_id, $review->opencart_pushed_at, $review->opencart_push_error, 'opencart'],
        ['VentaCart', $ventaCartStatus, $review->ventacart_review_id, $review->ventacart_pushed_at, $review->ventacart_push_error, 'ventacart'],
    ];
    if (Route::has('ext.woocommerce.reviews.push')) {
        $targets[] = ['WooCommerce', $wcStatus, $review->woocommerce_review_id, $review->woocommerce_pushed_at, $review->woocommerce_push_error, 'woocommerce'];
    }
@endphp
<x-blotter.page :title="$author" :header="true" :stamp="$stamp" :trail="[['Reviews', route('ext.opencart.reviews.index')]]" :legacy-confirm="false" :band="false">
    @if($ventaCartOpen || $wcOpen || ($canManage && $openCartOpen))
        <x-slot:actions>
            @if($ventaCartOpen)
                <x-ui.button type="submit" form="rv-ventacart">Push to VentaCart</x-ui.button>
            @endif
            @if($wcOpen)
                <x-ui.button type="submit" form="rv-woocommerce">Push to WooCommerce</x-ui.button>
            @endif
            @if($canManage && $openCartOpen)
                <x-ui.button variant="primary" type="submit" form="rv-push">{{ $review->opencart_sync_status === 'error' ? 'Try the push again' : 'Push to OpenCart' }}</x-ui.button>
                <x-ui.row-menu label="More actions for this review" id="rv-more">
                    <x-ui.menu-item type="submit" form="rv-skip" icon="x">Skip this review</x-ui.menu-item>
                </x-ui.row-menu>
            @endif
        </x-slot:actions>
    @endif
    @if($result)
        <x-slot:banners>
            <x-ui.banner :state="($result['ok'] ?? false) ? 'good' : 'bad'">{{ $result['message'] ?? '' }}</x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="pform pform--record pform--main-first ch-review">
        <div class="pform__main">
            <section class="sheet" aria-labelledby="rv-said-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="rv-said-title">What they wrote</h2>
                    <div class="sheet__tools">@include('ext-opencart::reviews.partials.stars', ['rating' => $review->rating])</div>
                </div>
                <p @class(['ch-review__quote', 'ink-3' => ! $review->comment])>{{ $review->comment ?: 'They left a rating but no words.' }}</p>
            </section>

            @if(!empty($images))
                <section class="sheet" aria-labelledby="rv-photos-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="rv-photos-title">Photos</h2>
                        <span class="sheet__meta mono">{{ count($images) }}</span>
                    </div>
                    <div class="ch-review__gallery">
                        @foreach($images as $image)
                            <a class="ch-review__photo" href="{{ $image }}" target="_blank" rel="noopener noreferrer">
                                <img src="{{ $image }}" alt="Photo {{ $loop->iteration }} from this review" loading="lazy" referrerpolicy="no-referrer">
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            @if(!empty($videos))
                <section class="sheet" aria-labelledby="rv-videos-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="rv-videos-title">Videos</h2>
                        <span class="sheet__meta mono">{{ count($videos) }}</span>
                    </div>
                    <div class="btns">
                        @foreach($videos as $video)
                            <x-ui.button size="row" icon="video" :href="$video" target="_blank" rel="noopener noreferrer">Video {{ $loop->iteration }}</x-ui.button>
                        @endforeach
                    </div>
                </section>
            @endif

            @if($review->reply)
                <section class="sheet" aria-labelledby="rv-reply-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="rv-reply-title">Your reply</h2>
                        @if($review->replied_at)<span class="sheet__meta">Sent <span class="mono">{{ $review->replied_at->format('Y-m-d H:i') }}</span></span>@endif
                    </div>
                    <p class="prewrap">{{ $review->reply }}</p>
                </section>
            @endif

            @if($review->raw)
                <section class="sheet" aria-labelledby="rv-raw-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="rv-raw-title">What the channel sent</h2></div>
                    <details class="ch-fold">
                        <summary>Show the raw response</summary>
                        <pre class="ch-pre">{{ json_encode($review->raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    </details>
                </section>
            @endif
        </div>

        <aside class="pform__side" aria-label="Where this review went">
            @foreach($targets as [$tName, $tState, $tId, $tPushed, $tError, $tKey])
                <section class="sheet card" aria-labelledby="rv-{{ $tKey }}-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="rv-{{ $tKey }}-title">{{ $tName }}</h2>
                        @if($tKey === 'opencart')
                            <x-ui.badge :state="$ocTone">{{ ChannelStatusTone::labelFor('opencart.reviews', $tState) }}</x-ui.badge>
                        @endif
                    </div>
                    <div class="kvs">
                        <div class="kv"><span>State</span><span>{{ ChannelStatusTone::labelFor('opencart.reviews', $tState) }}</span></div>
                        @if($review->store_id)
                            <div class="kv"><span>Store</span><span class="mono">{{ $review->store_id }}</span></div>
                        @endif
                        @if($tId)
                            <div class="kv"><span>Review ID there</span><span class="mono">{{ $tId }}</span></div>
                        @endif
                        @if($tPushed)
                            <div class="kv"><span>Pushed</span><span class="mono">{{ $tPushed->format('Y-m-d H:i') }}</span></div>
                        @endif
                    </div>
                    @if($tError)
                        <p class="note note--warn note--after"><x-ui.icon name="alert" /><span>{{ $tError }}</span></p>
                    @endif
                </section>
            @endforeach

            <section class="sheet card" aria-labelledby="rv-source-title">
                <div class="sheet__head"><h2 class="sheet__title" id="rv-source-title">Where it came from</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Review</span><span class="mono">{{ $review->channel_review_id }}</span></div>
                    @if($review->channel_item_id)
                        <div class="kv"><span>Listing</span><span class="mono">{{ $review->channel_item_id }}</span></div>
                    @endif
                    @if($review->channel_order_id)
                        <div class="kv"><span>Order</span><span class="mono">{{ $review->channel_order_id }}</span></div>
                    @endif
                    <div class="kv"><span>Product</span><span>{{ $review->product_name ?? 'Not matched to a product' }}</span></div>
                    @if($review->product_id)
                        <div class="kv"><span>Master Catalog product</span><span class="mono">{{ $review->product_id }}</span></div>
                    @endif
                </div>
            </section>
        </aside>
    </div>

    @if($canManage && $openCartOpen)
        <form id="rv-push" method="POST" action="{{ route('ext.opencart.reviews.push', $review->id) }}" hidden>@csrf</form>
        <form id="rv-skip" method="POST" action="{{ route('ext.opencart.reviews.skip', $review->id) }}" hidden>@csrf</form>
    @endif
    @if($ventaCartOpen)
        <form id="rv-ventacart" method="POST" action="{{ route('ext.ventacart.reviews.push', $review->id) }}" hidden>@csrf</form>
    @endif
    @if($wcOpen)
        <form id="rv-woocommerce" method="POST" action="{{ route('ext.woocommerce.reviews.push', $review->id) }}" hidden>@csrf</form>
    @endif
</x-blotter.page>
