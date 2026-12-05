{{-- Shown above a channel's order list while its Needs attention tab is open: why each status is here, and where to fix it. --}}
@if(($activeTab ?? '') === \App\Support\OrderAttention::TAB && !empty($attention))
    <x-ui.banner state="warn" class="fq-attention">
        <ul class="fq-attention__list">
            @foreach($attention as $status => $reason)
                <li @class(['is-bad' => $reason === \App\Support\OrderAttention::NOT_MAPPED])>
                    <code class="mono">{{ $status }}</code>
                    @if($reason === \App\Support\OrderAttention::NOT_MAPPED)
                        <span>isn't mapped.</span>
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
