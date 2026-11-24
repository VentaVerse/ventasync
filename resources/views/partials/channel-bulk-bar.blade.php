@php
    $b = $bulk;
    $bulkForm = function (array $a, string $label, string $variant = 'secondary', string $extra = '', ?string $class = null) {
        $attrs = '';
        if (! empty($a['confirm'])) {
            $attrs .= ' data-bulk-confirm="' . e($a['confirm']) . '"';
        }
        if (! empty($a['field'])) {
            $attrs .= ' data-bulk-field="' . e($a['field']) . '"';
        }
        $fields = '';
        foreach ((array) ($a['fields'] ?? []) as $k => $v) {
            $fields .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
        }

        return '<form method="POST" action="' . e($a['action']) . '" data-bulk-form' . $attrs . $extra . '>' . csrf_field() . $fields
            . '<button type="submit" class="' . e($class ?? 'x-btn x-btn--' . $variant . ' x-btn--sm') . '">' . e($label) . '</button></form>';
    };
    $item = 'x-menu__item cc-bulkbar__item';
    $danger = 'x-menu__item x-menu__item--danger cc-bulkbar__item';
    $more = '';
    if (! empty($b['price'])) {
        $more .= $bulkForm($b['price'], $b['price']['label'] ?? 'Sync price', 'secondary', '', $item);
    }
    foreach ((array) ($b['switch'] ?? []) as $s) {
        $more .= $bulkForm($s, $s['button'], 'secondary',
            ' data-bulk-verb="' . e($s['verb']) . '" data-verb-codes="' . e($s['codes']) . '" data-verb-label="' . e($s['label']) . '" hidden', $item);
    }
    if (! empty($b['link'])) {
        $more .= $bulkForm($b['link'], $b['link']['label'] ?? 'Link IDs', 'secondary', '', $item);
    }
    if (! empty($b['template'])) {
        $more .= $bulkForm(array_merge($b['template'], ['fields' => array_merge((array) ($b['template']['fields'] ?? []), ['_return' => request()->getRequestUri()])]),
            $b['template']['label'] ?? 'Apply template', 'secondary', ' data-bulk-plain', $item);
    }
    if (! empty($b['delete']) || ! empty($b['remove'])) {
        $more .= '<div class="x-menu__sep" role="separator"></div>';
    }
    if (! empty($b['delete'])) {
        $more .= $bulkForm($b['delete'], $b['delete']['label'] ?? 'Delete', 'danger', '', $danger);
    }
    if (! empty($b['remove'])) {
        $more .= $bulkForm($b['remove'], $b['remove']['label'] ?? 'Remove', 'danger', '', $danger);
    }
    $edit = $b['edit'] ?? null;
    $matching = (int) ($edit['matching'] ?? 0);
    $selection = $edit['selection'] ?? null;
    $return = request()->getRequestUri();
@endphp
<div class="cc-bulkbar" x-show="selected.length > 0" x-cloak data-bulkbar role="status"
     x-data="{ all: false }" x-effect="if (selected.length < ids.length) all = false">
    <span class="cc-bulkbar__count" aria-live="polite">
        <span x-show="!all"><span class="x-num" x-text="selected.length"></span> selected.</span>
        @if($edit && is_array($selection) && $matching > 0)
            <span class="cc-bulkbar__all" x-show="!all && selected.length === ids.length && {{ $matching }} > ids.length">
                <button type="button" class="cc-bulkbar__link" @click="all = true" data-select-all>Select all {{ number_format($matching) }} matching</button>
            </span>
            <span x-show="all" x-cloak>All <span class="x-num">{{ number_format($matching) }}</span> matching selected.
                <button type="button" class="cc-bulkbar__link" @click="all = false; selected = []">Clear</button>
            </span>
        @endif
    </span>
    <div class="cc-bulkbar__actions">
        @if($edit)
            <form method="POST" action="{{ $edit['action'] }}" data-bulk-form data-bulk-plain data-bulk-field="product_ids[]" x-show="!all" data-bulk-edit>
                @csrf
                <input type="hidden" name="_return" value="{{ $return }}">
                <button type="submit" class="x-btn x-btn--primary x-btn--sm">Edit listings</button>
            </form>
            @if(is_array($selection))
                <form method="POST" action="{{ $edit['action'] }}" x-show="all" x-cloak data-bulk-edit-all>
                    @csrf
                    <input type="hidden" name="all_matching" value="1">
                    @foreach($selection as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <input type="hidden" name="_return" value="{{ $return }}">
                    <button type="submit" class="x-btn x-btn--primary x-btn--sm">Edit listings</button>
                </form>
            @endif
        @endif
        <span class="cc-bulkbar__rest" x-show="!all">
            @if(! empty($b['push'])){!! $bulkForm($b['push'], $b['push']['label'] ?? 'Push') !!}@endif
            @if(! empty($b['stock'])){!! $bulkForm($b['stock'], $b['stock']['label'] ?? 'Sync stock') !!}@endif
            @if($more !== '')
                <x-ui.menu label="More actions" class="cc-bulkbar__more">
                    <x-slot:trigger>More <x-ui.icon name="chevron-down" size="12" /></x-slot:trigger>
                    {!! $more !!}
                </x-ui.menu>
            @endif
        </span>
    </div>
</div>
