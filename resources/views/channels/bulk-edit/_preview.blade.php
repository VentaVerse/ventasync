@php
    $money = fn (array $r) => abs($r['min'] - $r['max']) < 0.005
        ? \App\Support\Money::base((float) $r['min'])
        : \App\Support\Money::base((float) $r['min']) . ' to ' . \App\Support\Money::base((float) $r['max']);
@endphp
<div class="sheet__head be-preview__head">
    <h2 class="sheet__title be-preview__title">Preview</h2>
    @if($preview !== null)
        @php
            $n = (int) $preview['changes'];
            $already = (int) $preview['already'];
        @endphp
        <p class="sheet__meta be-preview__sum" data-be-sum>
            <span class="mono">{{ number_format($n) }}</span> {{ $n === 1 ? 'listing changes' : 'listings change' }}@if($already > 0), <span class="mono">{{ number_format($already) }}</span> already {{ $already === 1 ? 'has' : 'have' }} it @endif
        </p>
    @endif
</div>

@if($preview === null)
    <p class="note be-preview__empty">Tick a field to see what changes.</p>
@else
    @php $below = count($preview['below_cost']); @endphp
    @if($below > 0)
        <div class="banner banner--bad be-warn be-warn--bad" data-be-below-warn>
            <x-ui.icon name="alert" />
            <span>{{ number_format($below) }} {{ $below === 1 ? 'listing would sell' : 'listings would sell' }} under cost at the new store price.</span>
        </div>
        <label class="checkline be-check be-check--below">
            <input type="checkbox" class="check" name="accept_below_cost" value="1" data-be-below-tick data-below="{{ $below }}">
            <span>Save the {{ number_format($below) }} under cost too</span>
        </label>
        @error('accept_below_cost')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
    @endif
    @if($droppedTotal > 0)
        @php $hit = count($preview['answers_dropped']); @endphp
        <div class="banner banner--warn be-warn">
            <x-ui.icon name="alert" />
            <span>{{ number_format($droppedTotal) }} {{ $droppedTotal === 1 ? 'answer is' : 'answers are' }} dropped on {{ number_format($hit) }} {{ $hit === 1 ? 'listing' : 'listings' }}: the new category does not ask for {{ $droppedTotal === 1 ? 'it' : 'them' }}.</span>
        </div>
    @endif
    @foreach($warnings as $warning)
        <div class="banner banner--warn be-warn">
            <x-ui.icon name="alert" />
            <span>{{ $warning }}</span>
        </div>
    @endforeach
    @if($answerCount > 0)
        <p class="note be-preview__note">{{ number_format($answerCount) }} {{ $answerCount === 1 ? 'answer is' : 'answers are' }} set on every listing.</p>
    @endif

    @if($previewRows !== [])
        <div class="tscroll be-rows-wrap">
            <table class="table be-rows">
                <caption class="sr-only">What changes on each listing</caption>
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col" class="num be-rows__n">Store price</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($previewRows as $r)
                        <tr class="{{ $r['below_cost'] ? 'is-low' : '' }}{{ $r['changed'] ? '' : ' is-same' }}">
                            <td>
                                <span class="be-rows__name" title="{{ $r['name'] }}">{{ $r['name'] }}</span>
                                @if($r['below_cost'])<x-ui.badge state="bad">Under cost</x-ui.badge>@endif
                                @if(! $r['changed'])<x-ui.badge state="neutral">Already has it</x-ui.badge>@endif
                                @foreach($changedKeys as $k)
                                    @if($k !== 'markup' && isset($r[$k]) && $r[$k][0] !== $r[$k][1])
                                        <span class="be-rows__what">{{ $labels[$k] ?? $k }}: {{ $r[$k][0] }} <span aria-hidden="true">&rarr;</span><span class="sr-only">to</span> {{ $r[$k][1] }}</span>
                                    @endif
                                @endforeach
                                @if($r['answers_dropped'] > 0)
                                    <span class="be-rows__what">{{ $r['answers_dropped'] }} {{ $r['answers_dropped'] === 1 ? 'answer' : 'answers' }} dropped</span>
                                @endif
                            </td>
                            <td class="num be-rows__n be-rows__money">
                                @if($r['price_before'] == $r['price_after'])
                                    <span class="be-rows__now">{{ $money($r['price_after']) }}</span>
                                @else
                                    <span class="be-rows__was"><span class="sr-only">Now </span>{{ $money($r['price_before']) }}</span>
                                    <span class="be-rows__now"><span class="sr-only">After </span>{{ $money($r['price_after']) }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @php $total = count($preview['rows']); @endphp
        @if($total > count($previewRows))
            <p class="note be-preview__note">Showing {{ number_format(count($previewRows)) }} of {{ number_format($total) }}. Under cost first, then the ones that change.</p>
        @endif
    @endif
@endif
