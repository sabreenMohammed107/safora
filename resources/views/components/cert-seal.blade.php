@props(['kind' => 'haccp'])

{{-- A certificate seal for a plan: HACCP (emerald) or ISO 22000:2018 (navy with an orange ring). --}}
@php
    $iso = $kind === 'iso';
@endphp
<svg viewBox="0 0 72 84" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="{{ $iso ? 'ISO 22000:2018' : 'HACCP' }}" {{ $attributes->class(['shrink-0', 'text-ink' => $iso, 'text-emerald-deep' => ! $iso]) }}>
    <path d="M22 58 L14 82 L24 76 L30 84 L34 62 Z" class="{{ $iso ? 'fill-brand' : 'fill-emerald' }}" />
    <path d="M50 58 L58 82 L48 76 L42 84 L38 62 Z" class="{{ $iso ? 'fill-brand' : 'fill-emerald' }}" />
    <circle cx="36" cy="36" r="34" fill="currentColor" />
    <circle cx="36" cy="36" r="29.5" fill="none" stroke-width="2" class="{{ $iso ? 'stroke-brand' : 'stroke-white/80' }}" />
    <circle cx="36" cy="36" r="25" fill="none" stroke="white" stroke-opacity=".45" stroke-width="1" stroke-dasharray="2 2.5" />
    @if ($iso)
        <text x="36" y="33" text-anchor="middle" fill="white" font-size="13" font-weight="800" font-family="inherit" letter-spacing=".5">ISO</text>
        <text x="36" y="45" text-anchor="middle" fill="white" font-size="9.5" font-weight="700" font-family="inherit">22000</text>
        <text x="36" y="54" text-anchor="middle" font-size="6" font-weight="700" font-family="inherit" class="fill-brand">2018</text>
    @else
        <path d="M30 22 l4.5 4.5 l8 -8" fill="none" stroke="white" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" />
        <text x="36" y="44" text-anchor="middle" fill="white" font-size="11.5" font-weight="800" font-family="inherit" letter-spacing=".4">HACCP</text>
        <text x="36" y="53" text-anchor="middle" fill="white" fill-opacity=".8" font-size="5.5" font-weight="700" font-family="inherit" letter-spacing=".6">CERTIFIED</text>
    @endif
</svg>
