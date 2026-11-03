{{-- A site-map legend symbol. Expects $entry with shape and color (validated #RRGGBB). --}}
<svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" class="inline-block">
    @switch($entry['shape'])
        @case('square')<rect x="3" y="3" width="14" height="14" fill="{{ $entry['color'] }}"/>@break
        @case('triangle')<polygon points="10,2 18,18 2,18" fill="{{ $entry['color'] }}"/>@break
        @case('diamond')<polygon points="10,1 19,10 10,19 1,10" fill="{{ $entry['color'] }}"/>@break
        @default<circle cx="10" cy="10" r="8" fill="{{ $entry['color'] }}"/>
    @endswitch
</svg>
