{{-- Shown above the table while rows are selected (sticky at the bottom on a phone): the count,
     the bulk actions with destructive ones last, and Clear. --}}
<div {{ $attributes->class('bulk')->merge(['data-bulk' => '', 'hidden' => true, 'role' => 'region', 'aria-label' => 'Selected rows']) }}>
    <span class="bulk__count" aria-live="polite"><span data-bulk-n>0</span> selected</span>
    {{ $slot }}
    <x-ui.button variant="ghost" size="row" class="bulk__clear" data-bulk-clear>Clear</x-ui.button>
</div>
