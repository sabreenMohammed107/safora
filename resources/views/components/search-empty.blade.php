{{-- "No results" line for a listSearch() Alpine component; shows only when the query matches nothing. --}}
@props(['dark' => false])

<p x-show="noMatch" x-cloak role="status" {{ $attributes->class(['text-center text-[12.5px] font-bold py-4', 'text-ink/55' => ! $dark, 'text-white/55' => $dark]) }}>
    <i class="fa-solid fa-magnifying-glass-minus"></i> {{ __('common.no_results') }}
</p>
