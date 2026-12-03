@props(['rating' => 0])
<span class="ch-stars" role="img" aria-label="{{ (int) $rating }} out of 5">@for($i = 1; $i <= 5; $i++)<span @class(['ch-stars__star', 'is-on' => $i <= (int) $rating]) aria-hidden="true">&#9733;</span>@endfor</span>
