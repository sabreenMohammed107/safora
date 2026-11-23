{{-- A min–max range of ratings, e.g. "3–5", one number when equal, a dash when unrated. Expects $min, $max. --}}
@if ($min === null)
    <span class="text-ink/35">—</span>
@elseif ($min === $max)
    {{ $min }}
@else
    {{ $min }}<span class="text-ink/35">–</span>{{ $max }}
@endif
