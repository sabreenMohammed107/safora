{{-- Columns / fields with label (ar/en), type, required, unit and options. Expects $list, $types (list<FieldType>), $label, $add. --}}
<div>
    <p class="lbl">{{ $label }}</p>
    <ol class="mt-1 space-y-2">
        <template x-for="(column, ci) in {{ $list }}" :key="ci">
            <li class="rounded-xl border border-black/10 p-3 space-y-2">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="font-mono text-[10.5px] text-ink/45 w-14 shrink-0" x-text="column.id || '+'"></span>
                    <input x-model="column.label.ar" dir="rtl" lang="ar" required class="fld mt-0! flex-1 min-w-36" placeholder="{{ __('forms.editor.arabic') }}" aria-label="{{ __('forms.editor.label') }} — {{ __('forms.editor.arabic') }}">
                    <input x-model="column.label.en" dir="ltr" lang="en" class="fld mt-0! flex-1 min-w-36" placeholder="{{ __('forms.editor.english') }}" aria-label="{{ __('forms.editor.label') }} — {{ __('forms.editor.english') }}">
                    @include('admin.haccp.forms.editors.row-actions', ['list' => $list, 'index' => 'ci'])
                </div>
                <div class="flex flex-wrap items-center gap-3 ps-14 text-[12px]">
                    <select x-model="column.type" class="fld mt-0! w-auto py-1.5!" aria-label="{{ __('forms.editor.type') }}">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    <label class="inline-flex items-center gap-1.5 font-bold"><input type="checkbox" x-model="column.required" class="accent-brand"> {{ __('forms.editor.required') }}</label>
                    <input x-show="column.type === 'number'" x-model="column.unit" maxlength="16" dir="ltr" class="fld mt-0! w-24 py-1.5!" placeholder="{{ __('forms.editor.unit') }}" aria-label="{{ __('forms.editor.unit') }}">
                </div>
                <div x-show="column.type === 'select'" class="ps-14 space-y-1.5">
                    <p class="text-[11px] font-bold text-ink/60">{{ __('forms.editor.options') }}</p>
                    <template x-for="(option, oi) in column.options" :key="oi">
                        <div class="flex items-center gap-1.5">
                            <input x-model="option.value" dir="ltr" maxlength="32" pattern="[a-z0-9_]*" class="fld mt-0! w-28 font-mono text-[12px]" placeholder="{{ __('forms.editor.option_value') }}" title="{{ __('forms.editor.option_value') }}" aria-label="{{ __('forms.editor.option_value') }}">
                            <input x-model="option.ar" dir="rtl" lang="ar" :required="column.type === 'select'" class="fld mt-0! flex-1" placeholder="{{ __('forms.editor.arabic') }}" aria-label="{{ __('forms.editor.options') }} — {{ __('forms.editor.arabic') }}">
                            <input x-model="option.en" dir="ltr" lang="en" class="fld mt-0! flex-1" placeholder="{{ __('forms.editor.english') }}" aria-label="{{ __('forms.editor.options') }} — {{ __('forms.editor.english') }}">
                            <button type="button" @click="column.options.splice(oi, 1)" class="w-7 h-7 rounded-md text-rose-deep/70 hover:bg-rose-soft" aria-label="{{ __('forms.editor.remove') }}"><i class="fa-solid fa-xmark text-[12px]"></i></button>
                        </div>
                    </template>
                    <button type="button" @click="column.options.push(option())" class="btn-ghost text-[12px]"><i class="fa-solid fa-plus"></i> {{ __('forms.editor.add_option') }}</button>
                </div>
            </li>
        </template>
    </ol>
    <button type="button" @click="{{ $list }}.push(column())" class="mt-2 btn-ghost text-[12px]"><i class="fa-solid fa-plus"></i> {{ $add }}</button>
</div>
