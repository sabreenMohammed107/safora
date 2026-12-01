{{-- Removes an item from an open draft: $draft, $key. --}}
@if ($draft->isOpen())
    <form method="POST" action="{{ route('admin.reference.plan-drafts.remove', $draft) }}" class="inline">
        @csrf
        <input type="hidden" name="key" value="{{ $key }}">
        <button type="submit" class="btn-ghost px-2! py-1! text-[11.5px]" title="{{ __('assistant.drafts.remove') }}" aria-label="{{ __('assistant.drafts.remove') }}"><i class="fa-solid fa-trash-can text-ink/50"></i></button>
    </form>
@endif
