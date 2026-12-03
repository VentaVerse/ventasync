@php $canManage = $canManage ?? false; @endphp
<x-ui.settings-sheet title="Connecting this store" id="connect-flow">
    <ol class="ch-flow">
        @foreach($steps as $i => $step)
            @php
                $button = $step['button'] ?? null;
                $tone = $step['tone'] ?? 'todo';
            @endphp
            <li class="ch-flow__step" data-state="{{ $tone }}"
                @if(!empty($step['key'])) data-flow-step="{{ $step['key'] }}" @endif>
                <span class="ch-flow__n mono" aria-hidden="true">@if($tone === 'done')<x-ui.icon name="check" />@else{{ $i + 1 }}@endif</span>
                <div class="ch-flow__body">
                    <span class="ch-flow__title">{{ $step['title'] }}
                        @if(!empty($step['hint']))
                            <button type="button" class="help" data-tip="{{ $step['hint'] }}" aria-label="About this step: {{ $step['hint'] }}">?</button>
                        @endif
                    </span>
                    <span class="ch-flow__state" @if(!empty($step['key'])) data-flow-state="{{ $step['key'] }}" @endif>{{ $step['state'] }}</span>
                </div>
                @if($canManage && $button)
                    <div class="ch-flow__act">
                        @php $variant = ($button['variant'] ?? 'secondary') === 'primary' ? 'primary' : 'secondary'; @endphp
                        @if(isset($button['href']))
                            <x-ui.button size="row" :variant="$variant" :href="$button['href']" :target="($button['newTab'] ?? false) ? '_blank' : null" :rel="($button['newTab'] ?? false) ? 'noopener' : null">{{ $button['label'] }}</x-ui.button>
                        @elseif(isset($button['post']))
                            <form method="POST" action="{{ $button['post'] }}">
                                @csrf
                                @foreach(($button['fields'] ?? []) as $name => $value)
                                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                @endforeach
                                <x-ui.button type="submit" size="row" :variant="$variant">{{ $button['label'] }}</x-ui.button>
                            </form>
                        @else
                            <button type="button" class="btn btn--{{ $variant }} btn--row" {{ $button['attr'] ?? '' }}>{{ $button['label'] }}</button>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
</x-ui.settings-sheet>
