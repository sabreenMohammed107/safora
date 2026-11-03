{{-- Move up / down / remove buttons for an item of an Alpine list. Expects $list, $index. --}}
<span class="flex shrink-0">
    <button type="button" @click="move({{ $list }}, {{ $index }}, -1)" :disabled="{{ $index }} === 0" class="w-7 h-7 rounded-md text-ink/50 hover:bg-canvas disabled:opacity-30" title="{{ __('forms.editor.move_up') }}" aria-label="{{ __('forms.editor.move_up') }}"><i class="fa-solid fa-arrow-up text-[11px]"></i></button>
    <button type="button" @click="move({{ $list }}, {{ $index }}, 1)" :disabled="{{ $index }} === {{ $list }}.length - 1" class="w-7 h-7 rounded-md text-ink/50 hover:bg-canvas disabled:opacity-30" title="{{ __('forms.editor.move_down') }}" aria-label="{{ __('forms.editor.move_down') }}"><i class="fa-solid fa-arrow-down text-[11px]"></i></button>
    <button type="button" @click="{{ $list }}.splice({{ $index }}, 1)" class="w-7 h-7 rounded-md text-rose-deep/70 hover:bg-rose-soft" title="{{ __('forms.editor.remove') }}" aria-label="{{ __('forms.editor.remove') }}"><i class="fa-solid fa-xmark text-[12px]"></i></button>
</span>
