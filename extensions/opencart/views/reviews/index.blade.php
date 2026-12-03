@php
    use App\Support\ChannelStatusTone;

    $canManage = auth()->user()?->hasPermission('manage_opencart/review') ?? false;
    $hasFilters = $q !== '' || $rating > 0 || $syncStatus !== '' || $hasMedia !== '' || $dateFrom !== '' || $dateTo !== '';
    $pushable = ['pending', 'error'];
    $tones = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'info' => 'info', 'neutral' => 'neutral'];
    $tone = fn ($state) => $tones[ChannelStatusTone::toneFor('opencart.reviews', $state)] ?? 'neutral';
    $result = session('review_result');
    $line = number_format($reviews->total()) . ' ' . Str::plural('review', $reviews->total()) . ' pulled from Shopee and Lazada, averaging ' . number_format($avgRating ?? 0, 1) . ' of 5.';
    $resetUrl = route('ext.opencart.reviews.index', ['channel' => $channel]);
@endphp
<x-blotter.page title="Marketplace reviews" :header="true" :line="$line" :legacy-confirm="false" :band="false">
    @if($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="history" data-open="rv-fetch">Fetch reviews</x-ui.button>
            <x-ui.row-menu label="More review actions" id="rv-more">
                <x-ui.menu-item type="submit" form="rv-delete-all" icon="trash" danger
                    data-confirm="Delete every review stored here?"
                    :data-confirm-text="'This removes all '.number_format($channelCounts['all'] ?? 0).' of them from VentaSync. Reviews already pushed to OpenCart stay there. This cannot be undone.'"
                    data-confirm-label="Delete every review">Delete every review</x-ui.menu-item>
            </x-ui.row-menu>
        </x-slot:actions>
    @endif
    @if($result || ($canManage && $pendingCount > 0))
        <x-slot:banners>
            @if($result)
                <x-ui.banner :state="($result['ok'] ?? false) ? 'good' : 'bad'">{{ $result['message'] ?? '' }}</x-ui.banner>
            @endif
            @if($canManage && $pendingCount > 0)
                <x-ui.banner state="info">
                    {{ number_format($pendingCount) }} {{ Str::plural('review', $pendingCount) }} {{ $pendingCount === 1 ? 'has' : 'have' }} not been pushed to OpenCart yet.
                    <x-slot:action>
                        <x-ui.button size="row" type="submit" form="rv-push-all"
                            data-confirm="Push every review that is waiting or that failed?"
                            data-confirm-text="This runs in the background against your OpenCart stores."
                            data-confirm-label="Push them all">Push them all</x-ui.button>
                    </x-slot:action>
                </x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    <div class="ch-reviews" data-reviews-page>
        <div class="ltools">
            <nav class="seg" aria-label="Channel">
                @foreach($channels as $key => $definition)
                    <a class="seg__opt" href="{{ route('ext.opencart.reviews.index', array_merge(request()->except('channel', 'page'), ['channel' => $key])) }}" @if($channel === $key) aria-current="true" @endif>
                        <span>{{ $definition['label'] }}</span>@if(($channelCounts[$key] ?? 0) > 0)<span class="fq-count">{{ number_format($channelCounts[$key]) }}</span>@endif
                    </a>
                @endforeach
            </nav>
        </div>

        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ route('ext.opencart.reviews.index') }}" role="search" aria-label="Reviews">
                <input type="hidden" name="channel" value="{{ $channel }}">
                <label class="lsearch">
                    <span class="sr-only">Search</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" id="rv-q" name="q" value="{{ $q }}" placeholder="Author, comment or product" maxlength="200">
                </label>
                <label class="lfilter">
                    <span class="sr-only">Rating</span>
                    <select class="select" id="rv-rating" name="rating">
                        <option value="0">Any rating</option>
                        @for($i = 5; $i >= 1; $i--)
                            <option value="{{ $i }}" @selected($rating === $i)>{{ $i }} {{ Str::plural('star', $i) }}</option>
                        @endfor
                    </select>
                </label>
                <label class="lfilter">
                    <span class="sr-only">Sync state</span>
                    <select class="select" id="rv-sync" name="sync_status">
                        <option value="">Any sync state</option>
                        @foreach(['pending', 'pushed', 'skipped', 'error'] as $state)
                            <option value="{{ $state }}" @selected($syncStatus === $state)>{{ ChannelStatusTone::labelFor('opencart.reviews', $state) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="lfilter">
                    <span class="sr-only">Media</span>
                    <select class="select" id="rv-media" name="has_media">
                        <option value="">With or without media</option>
                        <option value="any" @selected($hasMedia === 'any')>Has media</option>
                        <option value="photos" @selected($hasMedia === 'photos')>Has photos</option>
                        <option value="videos" @selected($hasMedia === 'videos')>Has videos</option>
                    </select>
                </label>
                <label class="lfilter lfilter--date">
                    <span class="lfilter__label">From</span>
                    <input class="input" id="rv-date-from" type="date" name="date_from" value="{{ $dateFrom }}">
                </label>
                <label class="lfilter lfilter--date">
                    <span class="lfilter__label">To</span>
                    <input class="input" id="rv-date-to" type="date" name="date_to" value="{{ $dateTo }}">
                </label>
                <x-ui.button type="submit">Search</x-ui.button>
            </form>
            @if($hasFilters)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$resetUrl">Clear filters</x-ui.button>
            @endif
        </div>

        @if($reviews->isEmpty())
            <section class="sheet" aria-label="Reviews">
                @if($hasFilters)
                    <x-ui.empty icon="search" title="No reviews match those filters" line="Try a different search, any rating, or a wider date range.">
                        <x-ui.button :href="$resetUrl">Clear filters</x-ui.button>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="inbox" title="No reviews stored yet" line="Use Fetch reviews to pull what Shopee and Lazada already hold for your listings.">
                        @if($canManage)
                            <x-ui.button variant="primary" data-open="rv-fetch">Fetch reviews</x-ui.button>
                        @endif
                    </x-ui.empty>
                @endif
            </section>
        @else
            <x-ui.table caption="Reviews" phone="cards" class="ch-reviews__table">
                @if($canManage)
                    <x-slot:bulk>
                        <x-ui.bulk-bar>
                            <x-ui.button variant="primary" size="row" type="submit" form="rv-bulk-form"
                                data-confirm="Push the selected reviews to OpenCart?"
                                data-confirm-label="Push selected">Push selected</x-ui.button>
                        </x-ui.bulk-bar>
                    </x-slot:bulk>
                @endif
                <x-slot:head>
                    <tr>
                        @if($canManage)
                            <th scope="col" class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every pushable review on this page" data-all-check /></label></th>
                        @endif
                        <th scope="col">Reviewed</th>
                        <th scope="col">Channel</th>
                        <th scope="col">Product</th>
                        <th scope="col">Rating</th>
                        <th scope="col">Comment</th>
                        <th scope="col" class="hide-phone">Media</th>
                        <th scope="col">OpenCart</th>
                        <th scope="col" class="ch-reviews__act"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach($reviews as $review)
                    @php
                        $images = $review->images ?? [];
                        $videos = $review->videos ?? [];
                        $canPush = in_array($review->opencart_sync_status, $pushable, true);
                    @endphp
                    <tr>
                        @if($canManage)
                            <td class="col-check">
                                @if($canPush)
                                    <label class="checkcell"><x-ui.checkbox bare :label="'Select review '.$review->channel_review_id" name="ids[]" :value="$review->id" form="rv-bulk-form" data-row-check /></label>
                                @endif
                            </td>
                        @endif
                        <td data-label="Reviewed">
                            <a class="rowlink mono" href="{{ route('ext.opencart.reviews.show', $review->id) }}">{{ $review->reviewed_at ? $review->reviewed_at->format('Y-m-d') : 'Unknown' }}</a>
                        </td>
                        <td data-label="Channel">{{ Str::headline($review->channel) }}</td>
                        <td data-label="Product"><span class="ch-reviews__product">{{ $review->product_name ?? 'Not matched to a product' }}</span></td>
                        <td data-label="Rating">@include('ext-opencart::reviews.partials.stars', ['rating' => $review->rating])</td>
                        <td data-label="Comment"><span class="ch-reviews__snippet">{{ $review->comment ?: 'No comment' }}</span></td>
                        <td data-label="Media" class="hide-phone">
                            @if(!empty($images) || !empty($videos))
                                <span class="ch-reviews__media">
                                    @foreach(array_slice($images, 0, 2) as $image)
                                        <img class="thumb" src="{{ $image }}" alt="" loading="lazy" referrerpolicy="no-referrer" width="32" height="32">
                                    @endforeach
                                    @if(count($images) > 2)
                                        <span class="mono ink-3">+{{ count($images) - 2 }}</span>
                                    @endif
                                    @if(!empty($videos))
                                        <span class="ch-reviews__vid" title="{{ count($videos) }} {{ Str::plural('video', count($videos)) }}"><x-ui.icon name="video" /><span class="mono">{{ count($videos) }}</span></span>
                                    @endif
                                </span>
                            @else
                                <span class="ink-3">None</span>
                            @endif
                        </td>
                        <td data-label="OpenCart"><x-ui.badge :state="$tone($review->opencart_sync_status)">{{ ChannelStatusTone::labelFor('opencart.reviews', $review->opencart_sync_status) }}</x-ui.badge></td>
                        <td class="ch-reviews__act">
                            @if($canManage && $canPush)
                                <x-ui.row-menu :label="'Actions for review '.$review->channel_review_id">
                                    <x-ui.menu-item :href="route('ext.opencart.reviews.show', $review->id)" icon="eye">Open</x-ui.menu-item>
                                    <hr class="menu__sep">
                                    <x-ui.menu-item type="submit" form="rv-push-{{ $review->id }}" icon="upload">{{ $review->opencart_sync_status === 'error' ? 'Try the push again' : 'Push to OpenCart' }}</x-ui.menu-item>
                                    <x-ui.menu-item type="submit" form="rv-skip-{{ $review->id }}" icon="x">Skip this one</x-ui.menu-item>
                                </x-ui.row-menu>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            @include('partials.channel-pages', ['paginator' => $reviews])
        @endif
    </div>

    @if($canManage)
        <x-ui.modal id="rv-fetch" title="Fetch reviews" :open="$errors->hasAny(['date_from', 'date_to', 'channel'])">
            <form method="POST" action="{{ route('ext.opencart.reviews.fetch') }}" id="rv-fetch-form" class="stack">
                @csrf
                <div class="grid grid--2">
                    <x-ui.input type="date" name="date_from" id="rv-from" label="From" required mono />
                    <x-ui.input type="date" name="date_to" id="rv-to" label="To" required mono />
                </div>
                <x-ui.select name="channel" id="rv-channel" label="Channel" :options="['all' => 'Shopee and Lazada', 'shopee' => 'Shopee only', 'lazada' => 'Lazada only']" value="all" />
                <p class="note">Fetching runs in the background and can take a few minutes. Reload this page afterwards to see what came in.</p>
            </form>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" form="rv-fetch-form">Fetch</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>

        <form method="POST" action="{{ route('ext.opencart.reviews.bulk_push') }}" id="rv-bulk-form" hidden>@csrf</form>
        @foreach($reviews as $review)
            @if(in_array($review->opencart_sync_status, $pushable, true))
                <form id="rv-push-{{ $review->id }}" method="POST" action="{{ route('ext.opencart.reviews.push', $review->id) }}" hidden>@csrf</form>
                <form id="rv-skip-{{ $review->id }}" method="POST" action="{{ route('ext.opencart.reviews.skip', $review->id) }}" hidden>@csrf</form>
            @endif
        @endforeach
        <form id="rv-push-all" method="POST" action="{{ route('ext.opencart.reviews.push_all') }}" hidden>@csrf</form>
        <form id="rv-delete-all" method="POST" action="{{ route('ext.opencart.reviews.delete_all') }}" hidden>@csrf</form>
    @endif
</x-blotter.page>
