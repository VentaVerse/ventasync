@props(['parcel' => null])

@if(!empty($parcel) && !empty($parcel['items']))
    <div class="fq-parcel">
        <ul class="fq-parcel__items">
            @foreach($parcel['items'] as $item)
                <li class="fq-parcel__item">
                    @if(!empty($item['image']))
                        <img class="fq-thumb" src="{{ $item['image'] }}" alt="">
                    @else
                        <span class="fq-thumb fq-thumb--none" aria-hidden="true"></span>
                    @endif
                    <span class="fq-parcel__body">
                        <span class="fq-parcel__name">{{ ($item['name'] ?? '') !== '' ? $item['name'] : 'Unnamed product' }}</span>
                        <span class="fq-line__meta">
                            @if(trim((string) ($item['sku'] ?? '')) !== '')
                                <span class="fq-sku">{{ $item['sku'] }}</span>
                            @endif
                            <x-fulfillment.variation :sku="$item['sku'] ?? null" :fallback="$item['variation'] ?? null" :order="$parcel['sales_order_id'] ?? null" :name="$item['name'] ?? null" />
                        </span>
                    </span>
                    <span class="fq-parcel__qty">&times;{{ (int) ($item['quantity'] ?? 1) }}</span>
                </li>
            @endforeach
        </ul>

        @php $parcelNote = \App\Support\Fulfillment\BuyerNotes::of($parcel['sales_order_id'] ?? null); @endphp
        @if($parcelNote !== '')
            <p class="fq-note"><span class="fq-note__label">Buyer note</span> {{ $parcelNote }}</p>
        @endif

        <dl class="fq-parcel__facts">
            <div>
                <dt>Units</dt>
                <dd>{{ $parcel['unit_count'] }} in {{ $parcel['line_count'] }} {{ $parcel['line_count'] === 1 ? 'line' : 'lines' }}</dd>
            </div>
            <div>
                <dt>Courier</dt>
                <dd>
                    @if(!empty($parcel['courier']))
                        {{ $parcel['courier'] }}
                    @else
                        <span class="fq-muted">Not assigned yet</span>
                    @endif
                </dd>
            </div>
            @if(!empty($parcel['destination']))
                <div>
                    <dt>To</dt>
                    <dd>{{ $parcel['destination'] }}</dd>
                </div>
            @endif
        </dl>
    </div>
@endif
