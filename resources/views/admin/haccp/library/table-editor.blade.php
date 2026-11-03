{{--
    Editor for one library JSON table (LibrarySchema): a card per row, bilingual cells edited one language
    at a time, posted as JSON in a hidden input and re-validated by TableNormalizer.
    Expects $name (input name), $columns (schema), $rows; optional $compact (narrow grid).
--}}
@php
    $compact ??= false;
    $hasTranslatable = collect($columns)->contains('translatable', true);
@endphp

@once
    <script>
        window.libraryTable = (rows, columns) => ({
            columns,
            lang: 'ar',
            rows: rows.map(row => Object.fromEntries(columns.map(column => {
                const value = row[column.key];
                return [column.key, column.translatable
                    ? (value && typeof value === 'object' ? { ar: value.ar ?? '', en: value.en ?? '' } : { ar: String(value ?? ''), en: '' })
                    : (value ?? '')];
            }))),
            blank() {
                return Object.fromEntries(this.columns.map(column => [column.key, column.translatable ? { ar: '', en: '' } : '']));
            },
            add() { this.rows.push(this.blank()); },
            move(index, step) {
                const target = index + step;
                if (target < 0 || target >= this.rows.length) return;
                this.rows.splice(target, 0, this.rows.splice(index, 1)[0]);
            },
            missingEnglish() {
                return this.rows.some(row => this.columns.some(column => column.translatable && row[column.key].ar && ! row[column.key].en));
            },
        });
    </script>
@endonce

<div x-data="libraryTable(@js(array_values($rows)), @js($columns))" class="space-y-2">
    <input type="hidden" name="{{ $name }}" :value="JSON.stringify(rows)">

    <div class="flex flex-wrap items-center gap-3">
        <p class="text-[12px] text-ink/60 font-bold"><i class="fa-solid fa-table-list text-[10px]"></i> <span class="font-mono" x-text="rows.length"></span></p>
        @if ($hasTranslatable)
            <div class="ms-auto inline-flex p-1 rounded-lg bg-canvas" role="tablist" aria-label="{{ __('library.common.language') }}">
                @foreach (['ar', 'en'] as $code)
                    <button type="button" role="tab" @click="lang = '{{ $code }}'" :aria-selected="(lang === '{{ $code }}').toString()"
                            class="px-3 py-1 rounded-md text-[11.5px] font-bold" :class="lang === '{{ $code }}' ? 'bg-white shadow-sm' : 'text-ink/60'">
                        {{ __('library.common.'.($code === 'ar' ? 'arabic' : 'english')) }}
                        @if ($code === 'en')<span x-show="missingEnglish()" class="text-amber-deep" title="{{ __('library.common.untranslated') }}">•</span>@endif
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    <template x-for="(row, ri) in rows" :key="ri">
        <div class="rounded-xl border border-black/10 p-3">
            <div class="flex items-center gap-2 mb-2">
                <span class="w-6 h-6 rounded-md bg-canvas font-mono text-[11px] flex items-center justify-center" x-text="ri + 1"></span>
                <span class="ms-auto flex">
                    <button type="button" @click="move(ri, -1)" :disabled="ri === 0" class="w-7 h-7 rounded-md text-ink/50 hover:bg-canvas disabled:opacity-30" aria-label="{{ __('library.common.move_up') }}"><i class="fa-solid fa-arrow-up text-[11px]"></i></button>
                    <button type="button" @click="move(ri, 1)" :disabled="ri === rows.length - 1" class="w-7 h-7 rounded-md text-ink/50 hover:bg-canvas disabled:opacity-30" aria-label="{{ __('library.common.move_down') }}"><i class="fa-solid fa-arrow-down text-[11px]"></i></button>
                    <button type="button" @click="rows.splice(ri, 1)" class="w-7 h-7 rounded-md text-rose-deep/70 hover:bg-rose-soft" aria-label="{{ __('library.common.remove_row') }}"><i class="fa-solid fa-xmark text-[12px]"></i></button>
                </span>
            </div>
            <div @class(['grid gap-2', 'sm:grid-cols-2' => $compact, 'sm:grid-cols-2 lg:grid-cols-4' => ! $compact])>
                @foreach ($columns as $column)
                    @php
                        $key = $column['key'];
                        $wide = $column['type'] === 'textarea' && ! $compact;
                        $label = __('library.columns.'.$key);
                    @endphp
                    <label @class(['block min-w-0', 'sm:col-span-2' => $wide])>
                        <span class="lbl">{{ $label }}</span>
                        @if ($column['translatable'])
                            @if ($column['type'] === 'textarea')
                                <textarea x-model="row['{{ $key }}'][lang]" rows="2" :dir="lang === 'ar' ? 'rtl' : 'ltr'" :lang="lang" maxlength="2000" class="fld leading-relaxed" aria-label="{{ $label }}"
                                          :placeholder="lang === 'en' ? row['{{ $key }}'].ar : ''"></textarea>
                            @else
                                <input x-model="row['{{ $key }}'][lang]" :dir="lang === 'ar' ? 'rtl' : 'ltr'" :lang="lang" maxlength="2000" class="fld" aria-label="{{ $label }}"
                                       :placeholder="lang === 'en' ? row['{{ $key }}'].ar : ''">
                            @endif
                        @elseif ($column['type'] === 'select')
                            <select x-model="row['{{ $key }}']" class="fld" aria-label="{{ $label }}">
                                <option value="">—</option>
                                @foreach ($column['options'] as $option)
                                    <option value="{{ $option }}">{{ __('library.options.'.$option) }}</option>
                                @endforeach
                            </select>
                        @elseif ($column['type'] === 'number')
                            <input type="number" step="any" x-model="row['{{ $key }}']" class="fld font-mono" dir="ltr" aria-label="{{ $label }}">
                        @elseif ($column['type'] === 'date')
                            <input type="date" x-model="row['{{ $key }}']" class="fld font-mono" dir="ltr" aria-label="{{ $label }}">
                        @elseif ($column['type'] === 'textarea')
                            <textarea x-model="row['{{ $key }}']" rows="2" maxlength="2000" class="fld" aria-label="{{ $label }}"></textarea>
                        @else
                            <input x-model="row['{{ $key }}']" maxlength="2000" class="fld" aria-label="{{ $label }}">
                        @endif
                    </label>
                @endforeach
            </div>
        </div>
    </template>

    <button type="button" @click="add()" class="btn-ghost text-[12px]"><i class="fa-solid fa-plus"></i> {{ __('library.common.add_row') }}</button>
</div>
