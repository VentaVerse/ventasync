{{-- The strip over a queue's orders: the step being shown and the one box that picks every order
     on the page. It sits in the table's bulk slot, so the kit's bulk select drives it. --}}
@props(['step' => null])
<div class="fqt-selectbar">
    @if($step)<span class="fqt-selectbar__step">{{ $step }}</span>@endif
    <label class="fqt-selectbar__pick"><x-ui.checkbox bare label="Select every order on this page" data-all-check /><span aria-hidden="true">Select all on this page</span></label>
</div>
