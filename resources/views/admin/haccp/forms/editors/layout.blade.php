{{-- The structure editor of each layout, bound to the Alpine `config`. Expects $layout (FormLayout), $mapUrl. --}}
@php
    use App\Enums\FormLayout;

    $types = $layout->fieldTypes();
    $number = fn (string $model, string $label, int $min, int $max): string => '<label class="block"><span class="lbl">'.e($label).'</span><input type="number" x-model.number="'.$model.'" min="'.$min.'" max="'.$max.'" class="fld font-mono w-32" dir="ltr"></label>';
    $toggle = fn (string $model, string $label): string => '<label class="inline-flex items-center gap-2 text-[13px] font-bold"><input type="checkbox" x-model="'.$model.'" class="accent-brand"> '.e($label).'</label>';
@endphp

<div class="space-y-5">
    @switch($layout)
        @case(FormLayout::EibLog)
            <div class="flex flex-wrap gap-4">
                <label class="block"><span class="lbl">{{ __('forms.editor.version') }}</span><input x-model="config.version" maxlength="8" class="fld font-mono w-24" dir="ltr"></label>
                {!! $number('config.rows', __('forms.editor.print_rows'), 1, 60) !!}
            </div>
            @include('admin.haccp.forms.editors.text', ['model' => 'config.dateLabel', 'label' => __('forms.editor.date_label')])
            @include('admin.haccp.forms.editors.text', ['model' => 'config.purpose', 'label' => __('forms.editor.purpose'), 'long' => true])
            @include('admin.haccp.forms.editors.text', ['model' => 'config.acceptance', 'label' => __('forms.editor.acceptance'), 'long' => true])
            @include('admin.haccp.forms.editors.columns', ['list' => 'config.columns', 'types' => $types, 'label' => __('forms.editor.columns'), 'add' => __('forms.editor.add_column')])
            @include('admin.haccp.forms.editors.text', ['model' => 'config.note', 'label' => __('forms.editor.note'), 'long' => true])
            @break

        @case(FormLayout::Simple)
            @include('admin.haccp.forms.editors.text', ['model' => 'config.dateLabel', 'label' => __('forms.editor.date_label')])
            @include('admin.haccp.forms.editors.columns', ['list' => 'config.fields', 'types' => $types, 'label' => __('forms.editor.fields'), 'add' => __('forms.editor.add_field')])
            @break

        @case(FormLayout::ReportEntry)
            @include('admin.haccp.forms.editors.text', ['model' => 'config.dateLabel', 'label' => __('forms.editor.date_label')])
            <div class="flex flex-wrap items-end gap-5">
                {!! $number('config.blankRows', __('forms.editor.blank_rows'), 1, 40) !!}
                {!! $toggle('config.hasTime', __('forms.editor.has_time')) !!}
                {!! $toggle('config.hasSignature', __('forms.editor.has_signature')) !!}
            </div>
            @include('admin.haccp.forms.editors.columns', ['list' => 'config.fields', 'types' => $types, 'label' => __('forms.editor.fields'), 'add' => __('forms.editor.add_field')])
            @break

        @case(FormLayout::DatedGrid)
            @include('admin.haccp.forms.editors.text', ['model' => 'config.dateLabel', 'label' => __('forms.editor.date_label')])
            {!! $number('config.rowCount', __('forms.editor.row_count'), 1, 62) !!}
            @include('admin.haccp.forms.editors.text-list', ['list' => 'config.metaFields', 'item' => 'meta', 'index' => 'mi', 'label' => __('forms.editor.meta_fields'), 'add' => __('forms.editor.add_meta')])
            {!! $toggle('config.multiSection', __('forms.editor.multi_section')) !!}
            <div x-show="config.multiSection">
                @include('admin.haccp.forms.editors.text-list', ['list' => 'config.sections', 'item' => 'section', 'index' => 'si', 'label' => __('forms.editor.sections'), 'add' => __('forms.editor.add_section')])
            </div>
            @include('admin.haccp.forms.editors.columns', ['list' => 'config.columns', 'types' => $types, 'label' => __('forms.editor.columns'), 'add' => __('forms.editor.add_column')])
            @break

        @case(FormLayout::MatrixMonth)
            @include('admin.haccp.forms.editors.text', ['model' => 'config.dateLabel', 'label' => __('forms.editor.date_label')])
            <div>
                <p class="lbl">{{ __('forms.editor.categories') }}</p>
                <template x-for="(category, gi) in config.categories" :key="gi">
                    <div class="mt-2 rounded-xl border border-black/10 p-3 space-y-3">
                        <div class="flex items-end gap-2">
                            <div class="flex-1">@include('admin.haccp.forms.editors.text', ['model' => 'category.name', 'label' => __('forms.editor.category'), 'required' => true])</div>
                            @include('admin.haccp.forms.editors.row-actions', ['list' => 'config.categories', 'index' => 'gi'])
                        </div>
                        @include('admin.haccp.forms.editors.text-list', ['list' => 'category.items', 'item' => 'entry', 'index' => 'ei', 'label' => __('forms.editor.items'), 'add' => __('forms.editor.add_item')])
                    </div>
                </template>
                <button type="button" @click="config.categories.push({ name: text(), items: [text()] })" class="mt-2 btn-ghost text-[12px]"><i class="fa-solid fa-plus"></i> {{ __('forms.editor.add_category') }}</button>
            </div>
            @break

        @case(FormLayout::AuditSections)
            @include('admin.haccp.forms.editors.text', ['model' => 'config.dateLabel', 'label' => __('forms.editor.date_label')])
            @include('admin.haccp.forms.editors.text-list', ['list' => 'config.metaFields', 'item' => 'meta', 'index' => 'mi', 'label' => __('forms.editor.meta_fields'), 'add' => __('forms.editor.add_meta')])
            <div>
                <p class="lbl">{{ __('forms.editor.sections') }}</p>
                <template x-for="(section, si) in config.sections" :key="si">
                    <div class="mt-2 rounded-xl border border-black/10 p-3 space-y-3">
                        <div class="flex items-end gap-2">
                            <div class="flex-1">@include('admin.haccp.forms.editors.text', ['model' => 'section.title', 'label' => __('forms.editor.section_title'), 'required' => true])</div>
                            @include('admin.haccp.forms.editors.row-actions', ['list' => 'config.sections', 'index' => 'si'])
                        </div>
                        @include('admin.haccp.forms.editors.text-list', ['list' => 'section.criteria', 'item' => 'criterion', 'index' => 'ci', 'label' => __('forms.editor.criteria'), 'add' => __('forms.editor.add_criterion')])
                    </div>
                </template>
                <button type="button" @click="config.sections.push({ title: text(), criteria: [text()] })" class="mt-2 btn-ghost text-[12px]"><i class="fa-solid fa-plus"></i> {{ __('forms.editor.add_section') }}</button>
            </div>
            @include('admin.haccp.forms.editors.text', ['model' => 'config.notesLabel', 'label' => __('forms.editor.notes_label')])
            @break

        @case(FormLayout::ReferenceTable)
            @include('admin.haccp.forms.editors.text-list', ['list' => 'config.columns', 'item' => 'heading', 'index' => 'hi', 'label' => __('forms.editor.reference_columns'), 'add' => __('forms.editor.add_column')])
            <div>
                <p class="lbl">{{ __('forms.editor.reference_rows') }}</p>
                <div class="mt-1 overflow-x-auto">
                    <table class="w-full text-[12.5px]">
                        <thead><tr class="bg-canvas/60">
                            <template x-for="(heading, hi) in config.columns" :key="hi"><th class="px-2 py-1.5 text-start font-extrabold" x-text="heading.ar"></th></template>
                            <th class="w-8"></th>
                        </tr></thead>
                        <tbody>
                            <template x-for="(row, ri) in config.rows" :key="ri">
                                <tr class="border-t border-black/5">
                                    <template x-for="(heading, hi) in config.columns" :key="hi">
                                        <td class="p-1"><input x-model="row[hi]" class="fld mt-0! py-1.5!" :aria-label="heading.ar"></td>
                                    </template>
                                    <td class="p-1"><button type="button" @click="config.rows.splice(ri, 1)" class="w-7 h-7 rounded-md text-rose-deep/70 hover:bg-rose-soft" aria-label="{{ __('forms.editor.remove') }}"><i class="fa-solid fa-xmark text-[12px]"></i></button></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <button type="button" @click="config.rows.push(config.columns.map(() => ''))" class="mt-2 btn-ghost text-[12px]"><i class="fa-solid fa-plus"></i> {{ __('forms.editor.add_row') }}</button>
            </div>
            @break

        @case(FormLayout::TagCard)
            @include('admin.haccp.forms.editors.text', ['model' => 'config.dateLabel', 'label' => __('forms.editor.date_label')])
            {!! $number('config.rows', __('forms.editor.card_rows'), 1, 40) !!}
            @include('admin.haccp.forms.editors.text-list', ['list' => 'config.fixedFields', 'item' => 'fixed', 'index' => 'fi', 'label' => __('forms.editor.fixed_fields'), 'add' => __('forms.editor.add_fixed')])
            @include('admin.haccp.forms.editors.columns', ['list' => 'config.columns', 'types' => $types, 'label' => __('forms.editor.visit_columns'), 'add' => __('forms.editor.add_column')])
            @break

        @case(FormLayout::SiteMap)
            <div class="space-y-2">
                <p class="lbl">{{ __('forms.editor.map_image') }}</p>
                @if ($mapUrl)
                    <img src="{{ $mapUrl }}" alt="{{ __('forms.editor.map_image') }}" class="max-h-64 rounded-xl border border-black/10">
                    <label class="inline-flex items-center gap-2 text-[12px] font-bold text-rose-deep"><input type="checkbox" name="remove_map" value="1" class="accent-rose"> {{ __('forms.editor.remove_image') }}</label>
                @endif
                <input type="file" name="map_image" accept="image/png,image/jpeg,image/webp" class="block text-[13px]">
                <p class="text-[11px] text-ink/50">{{ __('forms.editor.map_image_hint') }}</p>
                @error('map_image')<p class="fld-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <p class="lbl">{{ __('forms.editor.legend') }}</p>
                <template x-for="(entry, li) in config.legend" :key="li">
                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                        <select x-model="entry.shape" class="fld mt-0! w-28 py-1.5!" aria-label="{{ __('forms.editor.shape') }}">
                            @foreach (__('forms.editor.shapes') as $shape => $shapeLabel)
                                <option value="{{ $shape }}">{{ $shapeLabel }}</option>
                            @endforeach
                        </select>
                        <input type="color" x-model="entry.color" class="h-9 w-12 rounded-md border border-black/10" aria-label="{{ __('forms.editor.color') }}">
                        <input x-model="entry.label.ar" dir="rtl" lang="ar" required class="fld mt-0! flex-1 min-w-36" placeholder="{{ __('forms.editor.arabic') }}" aria-label="{{ __('forms.editor.legend') }} — {{ __('forms.editor.arabic') }}">
                        <input x-model="entry.label.en" dir="ltr" lang="en" class="fld mt-0! flex-1 min-w-36" placeholder="{{ __('forms.editor.english') }}" aria-label="{{ __('forms.editor.legend') }} — {{ __('forms.editor.english') }}">
                        @include('admin.haccp.forms.editors.row-actions', ['list' => 'config.legend', 'index' => 'li'])
                    </div>
                </template>
                <button type="button" @click="config.legend.push({ shape: 'circle', color: '#0E86B4', label: text() })" class="mt-2 btn-ghost text-[12px]"><i class="fa-solid fa-plus"></i> {{ __('forms.editor.add_legend') }}</button>
            </div>
            @break

        @case(FormLayout::TrendReport)
            @include('admin.haccp.forms.editors.text-list', ['list' => 'config.periods', 'item' => 'period', 'index' => 'pi', 'label' => __('forms.editor.periods'), 'add' => __('forms.editor.add_period')])
            @include('admin.haccp.forms.editors.text-list', ['list' => 'config.areas', 'item' => 'area', 'index' => 'ai', 'label' => __('forms.editor.areas'), 'add' => __('forms.editor.add_area')])
            @include('admin.haccp.forms.editors.text-list', ['list' => 'config.pests', 'item' => 'pest', 'index' => 'ti', 'label' => __('forms.editor.pests'), 'add' => __('forms.editor.add_pest')])
            @break
    @endswitch
</div>
