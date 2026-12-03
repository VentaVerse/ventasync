{{-- Shown above a channel's order list while its Needs attention tab is open: why each status is here, and where to fix it. --}}
@if(($activeTab ?? '') === \App\Support\OrderAttention::TAB && !empty($attention))
    <x-ui.banner state="warn" class="fq-attention">
        <p class="fq-attention__lead">These orders have no queue until you decide. Nothing about them changes in the meantime.</p>
        <ul class="fq-attention__list">
            @foreach($attention as $status => $reason)
                <li @class(['is-bad' => $reason === \App\Support\OrderAttention::NOT_MAPPED])>
                    <code class="mono">{{ $status }}</code>
                    @if($reason === \App\Support\OrderAttention::NOT_MAPPED)
                        <span>isn't mapped, so stock and revenue for these orders are undecided.</span>
                    @else
                        <span>is mapped, but no tab lists it yet.</span>
                    @endif
                </li>
            @endforeach
        </ul>
        @if(!empty($mappingUrl))
            <x-slot:action><x-ui.button :href="$mappingUrl">Open status mapping</x-ui.button></x-slot:action>
        @endif
    </x-ui.banner>
@endif
