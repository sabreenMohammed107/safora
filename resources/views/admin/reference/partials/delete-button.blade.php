{{-- Icon delete button with a confirm. Expects $action (URL) and $name (shown in the confirm). --}}
<form method="POST" action="{{ $action }}" class="inline" onsubmit="return confirm(@js(__('reference.delete_confirm', ['name' => $name])))">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn-ghost px-2.5! text-rose-deep!" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}: {{ $name }}"><i class="fa-regular fa-trash-can"></i></button>
</form>
