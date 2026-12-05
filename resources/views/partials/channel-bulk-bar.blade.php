@php
    $b = $bulk;
    $ask = function (string $message): array {
        $at = strpos($message, '?');

        return $at === false ? [$message, ''] : [substr($message, 0, $at + 1), trim(substr($message, $at + 1))];
    };
    $edit = $b['edit'] ?? null;
    $matching = (int) ($edit['matching'] ?? 0);
    $selection = $edit['selection'] ?? null;
    $everyMatching = $edit && is_array($selection) && $matching > 0;
    $return = request()->getRequestUri();
    $hasMore = ! empty($b['price']) || ! empty($b['switch']) || ! empty($b['link']) || ! empty($b['delete']) || ! empty($b['remove']);
    $moreId = 'bulk-more-' . \Illuminate\Support\Str::random(6);
@endphp
@php
    $bulkForm = function (array $a, string $label, string $kind, array $extra = []) use ($ask) {
        [$title, $text] = ! empty($a['confirm']) ? $ask((string) $a['confirm']) : [null, null];

        return view('partials.channel-bulk-form', compact('a', 'label', 'kind', 'extra', 'title', 'text'))->render();
    };
@endphp
<x-ui.bulk-bar data-bulkbar :data-bulk-matching="$everyMatching ? $matching : null">
    @if($everyMatching)
        <span class="chp-bulk__all" data-bulk-all-offer hidden><button type="button" class="link" data-select-matching>Select all {{ number_format($matching) }} matching</button></span>
        <span class="chp-bulk__all" data-bulk-all-on hidden>All <span class="mono">{{ number_format($matching) }}</span> matching selected.</span>
    @endif
    @if($edit)
        <form method="POST" action="{{ $edit['action'] }}" data-bulk-form data-bulk-plain data-bulk-field="product_ids[]" data-bulk-per-id data-bulk-edit>
            @csrf
            <input type="hidden" name="_return" value="{{ $return }}">
            <x-ui.button type="submit" variant="primary" size="row">Edit listings</x-ui.button>
        </form>
        @if(is_array($selection))
            <form method="POST" action="{{ $edit['action'] }}" hidden data-bulk-edit-all>
                @csrf
                <input type="hidden" name="all_matching" value="1">
                @foreach($selection as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <input type="hidden" name="_return" value="{{ $return }}">
                <x-ui.button type="submit" variant="primary" size="row">Edit listings</x-ui.button>
            </form>
        @endif
    @endif
    @if(! empty($b['push'])){!! $bulkForm($b['push'], $b['push']['label'] ?? 'Push', 'button') !!}@endif
    @if(! empty($b['stock'])){!! $bulkForm($b['stock'], $b['stock']['label'] ?? 'Sync stock', 'button') !!}@endif
    @if($hasMore)
        <div class="menu-wrap" data-bulk-per-id>
            <button type="button" class="btn btn--secondary btn--row" aria-haspopup="true" aria-expanded="false" aria-controls="{{ $moreId }}" data-menu>More<x-ui.icon name="chevron-down" /></button>
            <div class="menu" id="{{ $moreId }}" hidden>
                @if(! empty($b['price'])){!! $bulkForm($b['price'], $b['price']['label'] ?? 'Sync price', 'item') !!}@endif
                @foreach((array) ($b['switch'] ?? []) as $s)
                    {!! $bulkForm($s, $s['button'], 'item', ['verb' => $s['verb'], 'codes' => $s['codes'], 'verbLabel' => $s['label']]) !!}
                @endforeach
                @if(! empty($b['link'])){!! $bulkForm($b['link'], $b['link']['label'] ?? 'Link IDs', 'item') !!}@endif
                @if(! empty($b['delete']) || ! empty($b['remove']))
                    <hr class="menu__sep">
                @endif
                @if(! empty($b['delete'])){!! $bulkForm($b['delete'], $b['delete']['label'] ?? 'Delete', 'danger') !!}@endif
                @if(! empty($b['remove'])){!! $bulkForm($b['remove'], $b['remove']['label'] ?? 'Remove', 'danger') !!}@endif
            </div>
        </div>
    @endif
</x-ui.bulk-bar>
