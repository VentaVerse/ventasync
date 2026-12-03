<form method="POST" action="{{ $a['action'] }}" data-bulk-form @if($kind === 'button') data-bulk-per-id @endif @if(! empty($a['field'])) data-bulk-field="{{ $a['field'] }}" @endif
      @if(! empty($extra['verb'])) data-bulk-verb="{{ $extra['verb'] }}" data-verb-codes="{{ $extra['codes'] }}" data-verb-label="{{ $extra['verbLabel'] }}" hidden @endif>
    @csrf
    @foreach((array) ($a['fields'] ?? []) as $k => $v)
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
    @if($kind === 'button')
        <x-ui.button type="submit" size="row" :data-confirm="$title" :data-confirm-text="$text" :data-confirm-base="$text" :data-confirm-label="$title ? $label : null">{{ $label }}</x-ui.button>
    @else
        <x-ui.menu-item type="submit" :danger="$kind === 'danger'" :data-confirm="$title" :data-confirm-text="$text" :data-confirm-base="$text" :data-confirm-label="$title ? $label : null">{{ $label }}</x-ui.menu-item>
    @endif
</form>
