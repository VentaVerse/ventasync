<label class="lsort chp-sort">
    <span class="sr-only">Sort</span>
    <select name="order" class="select" data-autosubmit>
        @foreach($options as $value => $label)
            <option value="{{ $value }}" @selected($chosen === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
