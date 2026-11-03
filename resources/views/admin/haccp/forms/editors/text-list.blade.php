{{-- An ordered list of bilingual texts. Expects $list (JS array path), $item and $index (unique loop names), $label, $add. --}}
<div>
    <p class="lbl">{{ $label }}</p>
    <ol class="mt-1 space-y-1.5">
        <template x-for="({{ $item }}, {{ $index }}) in {{ $list }}" :key="{{ $index }}">
            <li class="flex items-center gap-1.5">
                <span class="w-6 shrink-0 text-center font-mono text-[11px] text-ink/45" x-text="{{ $index }} + 1"></span>
                <input x-model="{{ $item }}.ar" dir="rtl" lang="ar" required class="fld mt-0! flex-1" placeholder="{{ __('forms.editor.arabic') }}" aria-label="{{ $label }} — {{ __('forms.editor.arabic') }}">
                <input x-model="{{ $item }}.en" dir="ltr" lang="en" class="fld mt-0! flex-1" placeholder="{{ __('forms.editor.english') }}" aria-label="{{ $label }} — {{ __('forms.editor.english') }}">
                @include('admin.haccp.forms.editors.row-actions', ['list' => $list, 'index' => $index])
            </li>
        </template>
    </ol>
    <button type="button" @click="{{ $list }}.push(text())" class="mt-2 btn-ghost text-[12px]"><i class="fa-solid fa-plus"></i> {{ $add }}</button>
</div>
