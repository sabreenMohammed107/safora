{{-- One-click activate/deactivate for a branch or account; deactivating asks for confirmation. Expects $action, $active, $confirm. --}}
<form method="POST" action="{{ $action }}" class="inline" @if ($active) onsubmit="return confirm(@js($confirm))" @endif>
    @csrf
    @method('PATCH')
    <input type="hidden" name="active" value="{{ $active ? 0 : 1 }}">
    @if ($active)
        <button type="submit" class="btn-ghost px-2.5! text-rose-deep!" title="{{ __('accounts.status.deactivate') }}" aria-label="{{ __('accounts.status.deactivate') }}"><i class="fa-solid fa-power-off"></i></button>
    @else
        <button type="submit" class="btn-ghost px-2.5! text-emerald-deep!" title="{{ __('accounts.status.activate') }}" aria-label="{{ __('accounts.status.activate') }}"><i class="fa-solid fa-rotate-left"></i></button>
    @endif
</form>
