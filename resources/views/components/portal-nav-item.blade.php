@props(['item', 'small' => false])

@php
    $params = $item['params'] ?? [];
    $active = $item['route'] && request()->routeIs($item['route'], str_replace('.index', '.*', $item['route']), ...($item['also'] ?? []))
        && collect($params)->every(fn ($value, $key) => (($current = request()->route($key)) instanceof \BackedEnum ? $current->value : $current) === $value);
    $disabled = $item['locked'] || ! $item['route'];
    $classes = 'nav-link relative lg:collapsed:justify-center lg:collapsed:px-0'.($small ? ' py-2 text-[13px]' : '');
    $hint = $item['locked'] ? __('portal.nav.locked') : null;
    // Collapsed sidebar shows icons only: the label (and lock / soon state) moves to the tooltip.
    $collapsedHint = $item['label'].($item['locked'] ? ' · '.__('portal.nav.locked') : (! $item['route'] ? ' · '.__('common.soon') : ''));
@endphp

@if ($disabled)
    <span class="{{ $classes }}" aria-disabled="true" @if ($hint) title="{{ $hint }}" @endif :title="sidebarCollapsed ? @js($collapsedHint) : @js($hint)">
@else
    <a href="{{ route($item['route'], $params) }}" class="{{ $classes }}" @if ($active) aria-current="page" @endif :title="sidebarCollapsed ? @js($collapsedHint) : null">
@endif
        @if ($active)<span class="absolute start-0 top-2 bottom-2 w-[3px] rounded-full bg-brand"></span>@endif
        <i @class(['fa-solid w-5 text-center shrink-0', $item['icon'], 'text-[12px]' => $small, 'text-brand' => $active && ! isset($item['tone']), $item['tone'] ?? '' => isset($item['tone'])])></i>
        <span class="text-start leading-snug lg:collapsed:sr-only">{{ $item['label'] }}</span>
        @if ($item['locked'])
            <i class="fa-solid fa-lock ms-auto text-[10px] lg:collapsed:hidden"></i>
        @elseif (! $item['route'])
            <span class="ms-auto rounded bg-white/10 px-1.5 text-[9.5px] text-white/45 lg:collapsed:hidden">{{ __('common.soon') }}</span>
        @elseif ($item['badge'] ?? null)
            <span @class(['ms-auto font-mono text-[10.5px] px-1.5 rounded lg:collapsed:hidden', 'bg-rose text-white font-bold' => $item['alert'] ?? false, 'bg-white/10' => ! ($item['alert'] ?? false)])>{{ $item['badge'] }}</span>
        @endif
@if ($disabled)
    </span>
@else
    </a>
@endif
