{{-- The status of a draft item and, on an open draft, accept / reject for any item (from the file, the library,
     the admin or the assistant): $draft, $key, $status. --}}
@php
    $styles = [
        'accepted' => 'bg-emerald-soft text-emerald-deep',
        'suggested' => 'bg-brand-soft text-brand-deep',
        'rejected' => 'bg-canvas text-ink/45 line-through',
    ];
@endphp
<span class="inline-flex items-center gap-1">
    <span class="pill text-[11px] {{ $styles[$status] ?? '' }}">{{ __('assistant.drafts.statuses_item.'.$status) }}</span>
    @if ($draft->isOpen() && $status !== 'accepted')
        <form method="POST" action="{{ route('admin.reference.plan-drafts.decide', $draft) }}" class="inline">
            @csrf
            <input type="hidden" name="key" value="{{ $key }}">
            <input type="hidden" name="decision" value="accept">
            <button type="submit" class="btn-ghost px-2! py-1! text-[11.5px] text-emerald-deep" title="{{ __('assistant.drafts.accept') }}"><i class="fa-solid fa-check"></i> {{ __('assistant.drafts.accept') }}</button>
        </form>
    @endif
    @if ($draft->isOpen() && $status !== 'rejected')
        <form method="POST" action="{{ route('admin.reference.plan-drafts.decide', $draft) }}" class="inline">
            @csrf
            <input type="hidden" name="key" value="{{ $key }}">
            <input type="hidden" name="decision" value="reject">
            <button type="submit" class="btn-ghost px-2! py-1! text-[11.5px] text-rose-deep" title="{{ __('assistant.drafts.reject') }}"><i class="fa-solid fa-xmark"></i> {{ __('assistant.drafts.reject') }}</button>
        </form>
    @endif
</span>
