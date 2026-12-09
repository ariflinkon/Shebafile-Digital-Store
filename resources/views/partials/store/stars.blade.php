{{-- Five stars, filled to the rounded rating. Expects $rating (0–5). --}}
<span class="stars" role="img" aria-label="{{ bn_digits(number_format($rating, 1)) }} / {{ bn_digits(5) }}">@for ($i = 1; $i <= 5; $i++)<x-ico n="starf" :class="$i > round($rating) ? 'dim' : ''"/>@endfor</span>
