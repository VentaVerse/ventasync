{{-- A status: a square dot and the word, both in the state color. state: good, warn, bad, info
     or neutral (Draft, Canceled). Sentence case. state count draws a number in a pill instead,
     for how many are waiting; the caller gives it an accessible label. --}}
@props(['state' => 'neutral'])
<span {{ $attributes->class(['badge', 'badge--'.$state]) }}>{{ $slot }}</span>
