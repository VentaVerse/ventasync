{{-- A status: a square dot and the word, both in the state color. state: good, warn, bad, info
     or neutral (Draft, Canceled). Sentence case. --}}
@props(['state' => 'neutral'])
<span {{ $attributes->class(['badge', 'badge--'.$state]) }}>{{ $slot }}</span>
