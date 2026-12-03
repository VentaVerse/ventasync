@if(!empty($href))
    <a class="btn btn--secondary btn--row lcx-btn" href="{{ $href }}"><span class="lcx-btn__dot" aria-hidden="true"></span>Master Catalog change</a>
@else
    <button type="button" class="btn btn--secondary btn--row lcx-btn" data-lcx-open aria-haspopup="dialog" aria-controls="lcx-panel"><span class="lcx-btn__dot" aria-hidden="true"></span>Master Catalog change</button>
@endif
