{{-- One block of settings in the settings shell's pane: a small title and an optional line over a
     card of rows. Put fields (<x-ui.input>, <x-ui.select>, <x-ui.field>), switches (<x-ui.switch>),
     tables (in a .tscroll) or rows of your own straight in it:
     - .set-sheet__row: a line of content, its parts spread across the row;
     - .set-sheet__pad: free content, padded, such as a note or a .set-code line to copy.
     Each row is ruled off from the one above it. The tools slot sits on the right of the title,
     for a button or two that act on the whole block. id names the sheet's title, for links. --}}
@props(['title', 'line' => null, 'id' => null])
@php
    $id ??= 'sheet-'.\Illuminate\Support\Str::slug($title);
@endphp
<section {{ $attributes->class('set-sheet') }} aria-labelledby="{{ $id }}">
    <div class="set-sheet__head">
        <div class="set-sheet__about">
            <h2 class="set-sheet__title" id="{{ $id }}">{{ $title }}</h2>
            @if (filled($line))<p class="set-sheet__line">{{ $line }}</p>@endif
        </div>
        @isset($tools)
            <div class="set-sheet__tools">{{ $tools }}</div>
        @endisset
    </div>
    <div class="set-sheet__body">
        {{ $slot }}
    </div>
</section>
