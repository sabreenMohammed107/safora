{{-- Live search box for a listSearch() Alpine component (resources/js/app.js): binds `q`, Escape clears it. --}}
@props(['placeholder' => null, 'dark' => false])

@php
    $placeholder ??= __('common.search');
@endphp

<label {{ $attributes->class(['flex items-center gap-2 rounded-lg px-3 py-2', 'bg-canvas border border-black/5' => ! $dark, 'bg-white/10 border border-white/15 focus-within:border-brand' => $dark]) }}>
    <i @class(['fa-solid fa-magnifying-glass text-xs shrink-0', 'text-ink/40' => ! $dark, 'text-white/50' => $dark])></i>
    <input type="search" x-model="q" @keydown.escape.stop="q = ''" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" autocomplete="off"
           @class(['bg-transparent outline-none text-[13px] w-full min-w-0', 'placeholder:text-ink/40' => ! $dark, 'text-white placeholder:text-white/40' => $dark])>
</label>
