{{-- Where content would be: an icon, a title, one line, and one action. On first use the action
     is the primary that creates one; when filters match nothing, a secondary "Clear filters". --}}
@props(['title', 'line' => null, 'icon' => 'inbox'])
<div {{ $attributes->class('empty') }}>
    <x-ui.icon :name="$icon" />
    <p class="empty__title">{{ $title }}</p>
    @if ($line !== null)<p class="empty__line">{{ $line }}</p>@endif
    @if ($slot->isNotEmpty())<div class="empty__act">{{ $slot }}</div>@endif
</div>
