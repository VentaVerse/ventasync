<nav class="lsm" aria-label="Filters" data-lsm>
    @if(!empty($menu['everything']))
        <div class="lsm-group">
            <a href="{{ $menu['everything']['url'] }}" class="lsm-item{{ $menu['everything']['active'] ? ' is-active' : '' }}"
               @if($menu['everything']['active']) aria-current="true" @endif>
                <span class="lsm-item__label">{{ $menu['everything']['label'] }}</span>
                <span class="lsm-n">{{ number_format($menu['everything']['count']) }}</span>
            </a>
        </div>
    @endif

    <div class="lsm-group" role="group" aria-labelledby="lsm-filters">
        <span class="lsm-group__k" id="lsm-filters">Filters</span>
        @foreach($menu['flags'] as $flag)
            <a href="{{ $flag['url'] }}" class="lsm-item lsm-flag{{ $flag['on'] ? ' is-on' : '' }}" data-lsm-flag="{{ $flag['key'] }}"
               @if($flag['on']) aria-current="true" @endif>
                <span class="lsm-item__label" title="{{ $flag['label'] }}">{{ $flag['label'] }}<span class="sr-only">, {{ $flag['on'] ? 'on' : 'off' }}</span></span>
                @if($flag['unchecked'] ?? false)
                    <span class="lsm-n lsm-n--muted" title="not checked yet">Check<span class="sr-only">, not checked yet</span></span>
                @else
                    <span class="lsm-n{{ $flag['tone'] && $flag['count'] > 0 ? ' lsm-n--' . $flag['tone'] : '' }}">{{ number_format($flag['count']) }}</span>
                @endif
            </a>
        @endforeach
    </div>

    @foreach($menu['picks'] ?? [] as $group)
        @php
            $folds = $group['key'] !== 'markup' && count($group['items']) > \App\Channels\Listings\StatusMenu::SHOWN_PICKS;
        @endphp
        <div class="lsm-group" role="group" aria-labelledby="lsm-{{ $group['key'] }}" data-lsm-pick="{{ $group['key'] }}"
             @if($folds) x-data="{ all: false }" @endif>
            <span class="lsm-group__k" id="lsm-{{ $group['key'] }}">{{ $group['label'] }}</span>
            @foreach($group['items'] as $i => $item)
                <a href="{{ $item['url'] }}" class="lsm-item{{ $item['on'] ? ' is-active' : '' }}"
                   @if($folds && $i >= \App\Channels\Listings\StatusMenu::SHOWN_PICKS && ! $item['on']) x-show="all" x-cloak data-lsm-more @endif
                   @if($item['on']) aria-current="true" @endif>
                    <span class="lsm-item__label" title="{{ $item['label'] }}">{{ $item['label'] }}</span>
                    <span class="lsm-n">{{ number_format($item['count']) }}</span>
                </a>
            @endforeach
            @if($folds)
                <button type="button" class="lsm-more" x-show="!all" @click="all = true" data-lsm-show-all>Show all {{ number_format(count($group['items'])) }}</button>
            @endif
        </div>
    @endforeach
</nav>
