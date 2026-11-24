@foreach(($menu['hidden'] ?? []) as $hiddenKey => $hiddenValue)
    <input type="hidden" name="{{ $hiddenKey }}" value="{{ $hiddenValue }}">
@endforeach
