@php
    $current = $current ?? [];
    $levels = ['none' => 'None', 'read' => 'Read', 'write' => 'Read & write'];
@endphp
<x-ui.settings-sheet title="Permissions" id="api-scopes-title" :line="$line" data-scope-matrix>
    <x-slot:tools>
        <div class="menu-wrap ug-setall">
            <button type="button" class="btn btn--ghost btn--row" aria-haspopup="true" aria-expanded="false"
                    aria-controls="api-scope-all" data-menu aria-label="Set every resource">Set all<x-ui.icon name="chevron-down" /></button>
            <div class="menu" id="api-scope-all" hidden>
                @foreach ($levels as $value => $label)
                    <button type="button" class="menu__item" data-scope-all="{{ $value }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>
    </x-slot:tools>
    @foreach ($scopes as $key => $meta)
        @php
            $offersWrite = in_array('write', $meta['actions'], true);
            $offered = $offersWrite ? $levels : array_slice($levels, 0, 2, true);
            $held = in_array("$key:write", $current, true) && $offersWrite
                ? 'write'
                : (in_array("$key:read", $current, true) ? 'read' : 'none');
            $level = old("scopes.$key", $held);
            if (is_array($level)) {
                $level = ! empty($level['write']) && $offersWrite ? 'write' : (! empty($level['read']) ? 'read' : 'none');
            }
            if (! array_key_exists($level, $offered)) {
                $level = 'none';
            }
        @endphp
        <div class="ug-row api-scope" data-scope-row>
            <div class="ug-row__text">
                <span class="ug-row__name" id="st-scope-{{ $key }}">{{ $meta['label'] }} <code class="api-scope__key">{{ $key }}</code></span>
                <span class="ug-row__note">{{ $meta['description'] }}</span>
            </div>
            <div class="ug-seg" role="radiogroup" aria-labelledby="st-scope-{{ $key }}">
                @foreach ($offered as $value => $label)
                    <label class="ug-seg__opt" data-level="{{ $value === 'write' ? 'rw' : $value }}">
                        <input type="radio" class="ug-seg__input" name="scopes[{{ $key }}]" value="{{ $value }}" @checked($level === $value)>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    @endforeach
    @error('scopes')<div class="set-sheet__pad"><p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p></div>@enderror
</x-ui.settings-sheet>
