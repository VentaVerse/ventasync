@php
    $raw = is_array($raw ?? null) ? $raw : [];

    $statusStr = (string) ($return->status ?? '');
    $status = strtoupper(trim($statusStr));
    $states = ['success' => 'good', 'warning' => 'warn', 'info' => 'info', 'danger' => 'bad', 'neutral' => 'neutral'];
    $statusState = $states[\App\Support\ChannelStatusTone::toneFor('shopee.returns', $statusStr)] ?? 'neutral';
    $statusLabel = \App\Support\ChannelStatusTone::labelFor('shopee.returns', $statusStr);

    $currencyCode = (string) ($return->currency ?? '');
    $money = fn ($amount) => $currencyCode !== ''
        ? \App\Support\Money::foreign((float) $amount, $currencyCode)
        : \App\Support\Money::base((float) $amount);

    $stamp = function ($ts) {
        if (!$ts) return null;
        try { return \Carbon\Carbon::createFromTimestamp((int) $ts, config('app.timezone'))->format('Y-m-d H:i'); }
        catch (\Throwable $e) { return null; }
    };

    $items          = is_array($raw['item'] ?? null) ? $raw['item'] : [];
    $customerPhotos    = is_array($raw['image'] ?? null) ? $raw['image'] : [];
    $customerVideos    = is_array($raw['buyer_videos'] ?? null) ? $raw['buyer_videos'] : [];
    $user           = is_array($raw['user'] ?? null) ? $raw['user'] : [];
    $negotiation    = is_array($raw['negotiation'] ?? null) ? $raw['negotiation'] : [];
    $disputeReasons = is_array($raw['dispute_reason'] ?? null) ? $raw['dispute_reason'] : [];
    $disputeTexts   = is_array($raw['dispute_text_reason'] ?? null) ? $raw['dispute_text_reason'] : [];

    $needsLogistics = $return->needs_logistics;

    $plain = function ($value) {
        $value = trim((string) $value);
        if ($value === '') return '';
        if (!preg_match('/^[A-Z0-9_]+$/', $value)) return $value;
        return ucfirst(strtolower(str_replace('_', ' ', $value)));
    };

    [$adviceText, $adviceTone] = match (true) {
        in_array($status, ['REQUESTED', 'PROCESSING', 'JUDGING', 'SELLER_DISPUTE'], true)
            => ['This return is still with Shopee. There is nothing to do yet, beyond watching it.', 'info'],
        $status === 'ACCEPTED' && $needsLogistics === true
            => ['The goods are on their way back. Check them against the list below when they arrive, put them back into stock, then set the order to Returned. That last step happens on the order itself, linked under The order below.', 'warn'],
        $status === 'ACCEPTED' && $needsLogistics === false
            => ['A refund only. Nothing is coming back, so do not put anything into stock.', 'info'],
        $status === 'REFUND_PAID'
            => ['The refund has been paid and nothing is coming back. Do not put anything into stock.', 'info'],
        $status === 'SELLER_COMPENSATION'
            => ['Shopee compensated you for this. Leave the order as sold.', 'good'],
        in_array($status, ['CANCELLED', 'CLOSED'], true)
            => ['This return is finished and nothing came of it. Leave the order as sold.', 'good'],
        default => [null, 'info'],
    };

    $requested = $stamp($raw['create_time'] ?? null);
    $headStamp = new \Illuminate\Support\HtmlString(
        ($statusStr !== '' ? '<span class="badge badge--'.e($statusState).'">'.e($statusLabel).'</span>' : '')
        .($statusStr !== '' && $requested ? '<span aria-hidden="true">&middot;</span>' : '')
        .($requested ? '<span>Requested <span class="mono">'.e($requested).'</span></span>' : '')
    );
@endphp
<x-channel.page :title="$return->return_sn" :stamp="$headStamp" :trail="[['Returns', route('ext.shopee.orders.returns')]]">
    @if($adviceText)
        <x-slot:banners>
            <x-ui.banner :state="$adviceTone">{{ $adviceText }}</x-ui.banner>
        </x-slot:banners>
    @endif

    <div id="shopee-return-detail-page" class="pform pform--record pform--main-first pform--order oview cho"
         data-solutions-url="{{ route('ext.shopee.orders.return_solutions', ['returnSn' => $return->return_sn]) }}">
        <div class="pform__main">
            <section class="sheet rs" aria-labelledby="cho-offer-title" data-return-solutions>
                <div class="sheet__head">
                    <h2 class="sheet__title" id="cho-offer-title">What can be offered</h2>
                    <div class="sheet__tools"><x-ui.button size="row" data-solutions-ask>Ask Shopee</x-ui.button></div>
                </div>
                <p class="note">Shopee decides which resolutions are open on a return, and up to how much. Asking shows the answer here. Nothing is sent to the customer and nothing is resolved.</p>
                <div class="rs__out" data-solutions-out role="status" aria-live="polite"></div>
            </section>

            <section class="sheet sheet--flush" aria-labelledby="cho-items-title" data-panel="items">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="cho-items-title">What is being returned</h2>
                    <span class="sheet__meta mono">{{ count($items) }}</span>
                </div>
                @if(empty($items))
                    <p class="note oview__none">Shopee sent no line detail with this return.</p>
                @endif
                <div class="tscroll">
                    <table class="table otable">
                        <caption class="sr-only">What is being returned</caption>
                        @if(!empty($items))
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th class="num">Returning</th>
                                    <th class="num">Refund</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($items as $item)
                                    @php
                                        $image = $item['images'][0] ?? ($item['image_url'] ?? null);
                                        $orderedKey = ((string) ($item['item_id'] ?? '')) . '_' . ((string) ($item['model_id'] ?? ''));
                                        $ordered = $orderedQty[$orderedKey] ?? null;
                                        $returning = (int) ($item['amount'] ?? 0);
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="pname">
                                                @if($image)
                                                    <img class="thumb" src="{{ $image }}" alt="" loading="lazy" decoding="async" width="36" height="36">
                                                @else
                                                    <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                                                @endif
                                                <span class="pname__text">
                                                    <span class="oname">{{ $item['name'] ?? 'Unnamed item' }}</span>
                                                    <span class="osub">
                                                        @if(!empty($item['item_sku']))<span class="note">SKU <span class="mono">{{ $item['item_sku'] }}</span></span>@endif
                                                        @if(!empty($item['variation_sku']))<span class="note">Variation <span class="mono">{{ $item['variation_sku'] }}</span></span>@endif
                                                    </span>
                                                </span>
                                            </div>
                                        </td>
                                        <td class="num" data-label="Returning"><span class="mono">{{ $returning }}@if($ordered !== null) of {{ $ordered }}@endif</span></td>
                                        <td class="num" data-label="Refund"><span class="mono">{{ $money($item['refund_amount'] ?? 0) }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endif
                        <tfoot class="otot" data-panel="totals">
                            <tr data-total="total">
                                <th scope="row" colspan="2">Total refund</th>
                                <td class="num"><span class="mono">{{ $money($return->refund_amount) }}</span></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <section class="sheet" aria-labelledby="cho-reason-title" data-panel="reason">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-reason-title">Why the customer is returning it</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Reason given</span><span>{{ $return->reason ? $plain($return->reason) : 'None given' }}</span></div>
                </div>
                @if(!empty($return->reason_text))
                    <p class="note cho-quote">{{ $return->reason_text }}</p>
                @endif
                @if(count($customerPhotos) || count($customerVideos))
                    <div class="cho-media">
                        @foreach($customerPhotos as $photo)
                            <a class="cho-media__item" href="{{ $photo }}" target="_blank" rel="noopener">
                                <img src="{{ $photo }}" alt="Photograph the customer uploaded" loading="lazy" decoding="async">
                            </a>
                        @endforeach
                        @foreach($customerVideos as $video)
                            <a class="cho-media__item" href="{{ $video['video_url'] ?? '#' }}" target="_blank" rel="noopener">
                                <img src="{{ $video['thumbnail_url'] ?? '' }}" alt="Video the customer uploaded" loading="lazy" decoding="async">
                                <span class="cho-media__play" aria-hidden="true"><x-ui.icon name="video" /></span>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="note note--after">The customer uploaded no photographs or video.</p>
                @endif
            </section>

            @if(!empty(array_filter($negotiation)) || count($disputeReasons))
                <section class="sheet" aria-labelledby="cho-dispute-title" data-panel="dispute">
                    <div class="sheet__head"><h2 class="sheet__title" id="cho-dispute-title">The dispute</h2></div>
                    <div class="kvs">
                        @if(!empty($negotiation['latest_solution']))
                            <div class="kv"><span>Latest proposal</span><span>{{ $plain($negotiation['latest_solution']) }}</span></div>
                        @endif
                        @if(($negotiation['latest_offer_amount'] ?? null) !== null)
                            <div class="kv"><span>Latest offer, from {{ $negotiation['latest_offer_creator'] ?? 'someone unnamed' }}</span><span class="mono">{{ $money($negotiation['latest_offer_amount']) }}</span></div>
                        @endif
                        @if(($negotiation['counter_limit'] ?? null) !== null)
                            <div class="kv"><span>Counter offers left</span><span class="mono">{{ $negotiation['counter_limit'] }}</span></div>
                        @endif
                        @foreach($disputeReasons as $index => $reason)
                            <div class="kv"><span>Dispute reason</span><span>{{ $plain($reason) }}</span></div>
                        @endforeach
                    </div>
                    @foreach($disputeReasons as $index => $reason)
                        @if(!empty($disputeTexts[$index]))<p class="note cho-quote">{{ $disputeTexts[$index] }}</p>@endif
                    @endforeach
                </section>
            @endif
        </div>

        <aside class="pform__side" aria-label="Return details">
            <section class="sheet card" aria-labelledby="cho-return-title" data-panel="return">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-return-title">Return</h2></div>
                <div class="kvs">
                    <div class="kv cho-strong"><span>Refund</span><span class="mono">{{ $money($return->refund_amount) }}</span></div>
                    <div class="kv"><span>Goods coming back</span><span>{{ $needsLogistics === true ? 'Yes' : ($needsLogistics === false ? 'No, refund only' : 'Shopee has not said') }}</span></div>
                    @if($requested)
                        <div class="kv"><span>Requested</span><span class="mono">{{ $requested }}</span></div>
                    @endif
                    @if($stamp($raw['update_time'] ?? null))
                        <div class="kv"><span>Last change</span><span class="mono">{{ $stamp($raw['update_time']) }}</span></div>
                    @endif
                    @if($stamp($raw['due_date'] ?? null))
                        <div class="kv"><span>Shopee decides by</span><span class="mono">{{ $stamp($raw['due_date']) }}</span></div>
                    @endif
                </div>
            </section>

            <section class="sheet card" aria-labelledby="cho-order-title" data-panel="order">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-order-title">The order</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Shopee order</span><span>@if($return->order_sn)<a class="ocard__link mono" href="{{ route('ext.shopee.orders.show', ['orderSn' => $return->order_sn]) }}">{{ $return->order_sn }}</a>@else<span class="ink-3">Not linked</span>@endif</span></div>
                    <div class="kv"><span>Sales order</span><span>@if($return->order && $return->order->sales_order_id)<a class="ocard__link mono" href="{{ url('/sales/orders/' . $return->order->sales_order_id) }}">{{ $return->order->sales_order_id }}</a>@else<span class="ink-3">Not linked</span>@endif</span></div>
                    <div class="kv"><span>Customer</span><span>{{ $user['username'] ?? 'Not given' }}</span></div>
                    @if(!empty($user['email']))
                        <div class="kv"><span>Email</span><span>{{ $user['email'] }}</span></div>
                    @endif
                </div>
            </section>

            <section class="sheet card" aria-labelledby="cho-shipment-title" data-panel="shipment">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-shipment-title">The return shipment</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Stage</span><span>{{ $return->reverse_logistics_status ? $plain($return->reverse_logistics_status) : 'Nothing shipping' }}</span></div>
                    @php $retTracking = $return->tracking_number ?: ($raw['tracking_number'] ?? ''); @endphp
                    <div class="kv"><span>Tracking</span><span @class(['mono' => $retTracking !== ''])>{{ $retTracking !== '' ? $retTracking : 'None yet' }}</span></div>
                    @if(!empty($raw['seller_compensation']['seller_compensation_status']))
                        <div class="kv"><span>Compensation</span><span>{{ $plain($raw['seller_compensation']['seller_compensation_status']) }}</span></div>
                    @endif
                </div>
            </section>

            <section class="sheet card" aria-labelledby="cho-answer-title" data-panel="answer">
                <div class="sheet__head"><h2 class="sheet__title" id="cho-answer-title">Answering this return</h2></div>
                <p class="note">Accepting, disputing, offering an amount and uploading proof are done in Shopee's own back office for now. Everything above is read from Shopee and kept up to date here.</p>
            </section>
        </aside>
    </div>
</x-channel.page>
