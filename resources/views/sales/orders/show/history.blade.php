<section class="sheet card" aria-labelledby="order-history-title" data-panel="history">
    <div class="sheet__head"><h2 class="sheet__title" id="order-history-title">History</h2></div>
    @if ($history->count())
        <ol class="hist" aria-label="History">
            @foreach ($history as $h)
                <li class="hist__item">
                    <div class="hist__head">
                        <strong>{{ $h->status->name ?? '-' }}</strong>
                        <span class="mono hist__date">{{ \Illuminate\Support\Carbon::parse($h->date_added)->format('Y-m-d H:i') }}</span>
                    </div>
                    @if ($h->note)<p class="prewrap hist__note">{{ $h->note }}</p>@endif
                    @if ($h->user_name)<span class="note">by {{ $h->user_name }}</span>@endif
                </li>
            @endforeach
        </ol>
    @else
        <p class="note">No history records.</p>
    @endif
</section>
