@php
    $canEdit = auth('client')->user()->can('records.edit');
    $rows = collect(old('raw_materials', $description->rawMaterials->map(fn ($material): array => [
        'id' => $material->id,
        'percentage' => $material->pivot->percentage,
    ])->all()))->map(fn (array $row): array => ['id' => (string) ($row['id'] ?? ''), 'percentage' => isset($row['percentage']) ? (string) (float) $row['percentage'] : ''])->values();
    $packagingSelected = array_map('strval', (array) old('packaging_materials', $description->packagingMaterials->pluck('id')->all()));
    $text = fn (string $key) => old($key, $description->{$key});
@endphp

<x-layouts.portal :title="$product->name">
    <div>
        <a href="{{ route('portal.product-descriptions.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ __('materials.description.title') }}</a>
        <h1 class="text-2xl font-extrabold mt-1">{{ $product->name }}</h1>
        <p class="text-[12.5px] text-ink/60 mt-1">{{ $branch->name }} · {{ $product->sector->name }}
            @if ($description->exists) · {{ __('materials.description.version', ['version' => $description->version]) }}@endif</p>
    </div>

    <form method="POST" action="{{ route('portal.product-descriptions.update', $product) }}" class="space-y-4 max-w-5xl">
        @csrf
        @method('PUT')

        <section class="card p-5" x-data="{ rows: @js($rows), add() { this.rows.push({ id: '', percentage: '' }) }, remove(index) { this.rows.splice(index, 1) } }">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-extrabold flex-1"><i class="fa-solid fa-wheat-awn text-brand-deep"></i> {{ __('materials.description.composition') }}</h2>
                <a href="{{ route('portal.raw-materials.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline">{{ __('materials.description.manage_raw') }}</a>
            </div>
            <p class="text-[12px] text-ink/60 mt-1">{{ __('materials.description.composition_hint') }}</p>
            @error('raw_materials')<p class="fld-error">{{ $message }}</p>@enderror
            @error('raw_materials.*.id')<p class="fld-error">{{ $message }}</p>@enderror
            @error('raw_materials.*.percentage')<p class="fld-error">{{ $message }}</p>@enderror

            @if ($rawMaterials->isEmpty())
                <p class="mt-3 text-[12.5px] text-ink/60">{{ __('materials.description.no_raw_materials') }}</p>
            @else
                <div class="mt-3 space-y-2">
                    <template x-for="(row, index) in rows" :key="index">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-[11px] text-ink/50 w-6" x-text="index + 1"></span>
                            <select :name="`raw_materials[${index}][id]`" x-model="row.id" required class="fld mt-0! flex-1 min-w-56" aria-label="{{ __('materials.raw.title') }}" @disabled(! $canEdit)>
                                <option value="">—</option>
                                @foreach ($rawMaterials as $material)
                                    <option value="{{ $material->id }}">{{ $material->code }} · {{ $material->name }}@if ($material->allergens->isNotEmpty()) ({{ $material->allergens->map->label()->join(__('common.list_separator')) }})@endif</option>
                                @endforeach
                            </select>
                            <input type="number" step="0.01" min="0" max="100" :name="`raw_materials[${index}][percentage]`" x-model="row.percentage" class="fld mt-0! w-28 font-mono" dir="ltr"
                                   placeholder="{{ __('materials.description.fields.percentage') }}" aria-label="{{ __('materials.description.fields.percentage') }}" @disabled(! $canEdit)>
                            @if ($canEdit)
                                <button type="button" @click="remove(index)" class="btn-ghost px-2.5! text-rose-deep!" title="{{ __('materials.description.remove') }}" aria-label="{{ __('materials.description.remove') }}"><i class="fa-solid fa-xmark"></i></button>
                            @endif
                        </div>
                    </template>
                </div>
                @if ($canEdit)
                    <button type="button" @click="add()" class="btn-ghost mt-3"><i class="fa-solid fa-plus"></i> {{ __('materials.description.add_material') }}</button>
                @endif
            @endif

            @if ($description->exists)
                <div class="mt-4 pt-3 border-t border-black/5">
                    <p class="lbl">{{ __('materials.description.derived_allergens') }}</p>
                    <div class="flex flex-wrap gap-1 mt-1">
                        @forelse ($description->allergens() as $allergen)
                            <span class="pill bg-amber-soft text-amber-deep">{{ $allergen->label() }}</span>
                        @empty
                            <span class="text-[12px] text-ink/45">{{ __('materials.no_allergens') }}</span>
                        @endforelse
                    </div>
                </div>
            @endif
        </section>

        <section class="card p-5">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-extrabold flex-1"><i class="fa-solid fa-box text-brand-deep"></i> {{ __('materials.packaging.title') }}</h2>
                <a href="{{ route('portal.packaging-materials.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline">{{ __('materials.description.manage_packaging') }}</a>
            </div>
            @error('packaging_materials.*')<p class="fld-error">{{ $message }}</p>@enderror
            @if ($packagingMaterials->isEmpty())
                <p class="mt-3 text-[12.5px] text-ink/60">{{ __('materials.description.no_packaging') }}</p>
            @else
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-1.5 mt-3">
                    @foreach ($packagingMaterials as $material)
                        <label class="flex items-center gap-2 text-[12.5px] rounded-lg border border-black/5 px-2.5 py-1.5 has-checked:bg-teal-soft">
                            <input type="checkbox" name="packaging_materials[]" value="{{ $material->id }}" @checked(in_array((string) $material->id, $packagingSelected, true)) @disabled(! $canEdit) class="accent-teal-deep">
                            <span><span class="font-mono text-[11px] text-ink/55">{{ $material->code }}</span> {{ $material->name }} · {{ $material->material_type->label() }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="card p-5 grid sm:grid-cols-3 gap-4">
            <h2 class="font-extrabold sm:col-span-3"><i class="fa-solid fa-flask text-brand-deep"></i> {{ __('materials.description.safety') }}</h2>
            @foreach (['ph' => ['0', '14', '0.01'], 'water_activity' => ['0', '1', '0.001'], 'moisture' => ['0', '100', '0.01']] as $field => [$min, $max, $step])
                <label class="block">
                    <span class="lbl">{{ __('materials.description.fields.'.$field) }}</span>
                    <input type="number" name="{{ $field }}" value="{{ $text($field) }}" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" class="fld font-mono" dir="ltr" @disabled(! $canEdit)>
                    @error($field)<p class="fld-error">{{ $message }}</p>@enderror
                </label>
            @endforeach
            <label class="block sm:col-span-3">
                <span class="lbl">{{ __('materials.description.fields.processing') }}</span>
                <textarea name="processing" rows="2" maxlength="2000" class="fld" @disabled(! $canEdit)>{{ $text('processing') }}</textarea>
            </label>
            <label class="block">
                <span class="lbl">{{ __('materials.description.fields.shelf_life') }}</span>
                <input name="shelf_life" value="{{ $text('shelf_life') }}" maxlength="120" class="fld" @disabled(! $canEdit)>
            </label>
            <label class="block sm:col-span-2">
                <span class="lbl">{{ __('materials.description.fields.storage_conditions') }}</span>
                <input name="storage_conditions" value="{{ $text('storage_conditions') }}" maxlength="255" class="fld" @disabled(! $canEdit)>
            </label>
        </section>

        <section class="card p-5 grid sm:grid-cols-2 gap-4">
            <h2 class="font-extrabold sm:col-span-2"><i class="fa-solid fa-truck text-brand-deep"></i> {{ __('materials.description.use_and_distribution') }}</h2>
            @foreach (['intended_use', 'target_consumers', 'labelling'] as $field)
                <label class="block @if ($field === 'labelling') sm:col-span-2 @endif">
                    <span class="lbl">{{ __('materials.description.fields.'.$field) }}</span>
                    <textarea name="{{ $field }}" rows="2" maxlength="2000" class="fld" @disabled(! $canEdit)>{{ $text($field) }}</textarea>
                </label>
            @endforeach
            <label class="block sm:col-span-2">
                <span class="lbl">{{ __('materials.description.fields.distribution') }}</span>
                <input name="distribution" value="{{ $text('distribution') }}" maxlength="255" class="fld" @disabled(! $canEdit)>
            </label>
        </section>

        @if ($canEdit)
            <div class="sticky bottom-0 z-10 flex justify-end gap-2 px-5 py-3 rounded-2xl border border-black/5 bg-white/95 backdrop-blur shadow-sm">
                <a href="{{ route('portal.product-descriptions.index') }}" class="btn-ghost">{{ __('common.cancel') }}</a>
                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('common.save') }}</button>
            </div>
        @endif
    </form>
</x-layouts.portal>
