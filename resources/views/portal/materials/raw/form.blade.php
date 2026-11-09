@php
    use App\Enums\Allergen;

    $editing = $material->exists;
    $selected = array_map('strval', (array) old('allergens', $material->allergens?->map(fn (Allergen $allergen): string => $allergen->value)->all() ?? []));
@endphp

<x-layouts.portal :title="$editing ? $material->code : __('materials.raw.new')">
    <div>
        <a href="{{ route('portal.raw-materials.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ __('materials.raw.title') }}</a>
        <h1 class="text-2xl font-extrabold mt-1">{{ $editing ? $material->code.' · '.$material->name : __('materials.raw.new') }}</h1>
    </div>

    <form method="POST" action="{{ $editing ? route('portal.raw-materials.update', $material) : route('portal.raw-materials.store') }}" class="card p-5 max-w-3xl grid sm:grid-cols-2 gap-4">
        @csrf
        @if ($editing) @method('PUT') @endif

        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('materials.fields.name') }} *</span>
            <input name="name" value="{{ old('name', $material->name) }}" required maxlength="150" class="fld">
            @error('name')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('materials.fields.supplier') }}</span>
            <input name="supplier" value="{{ old('supplier', $material->supplier) }}" maxlength="150" class="fld">
        </label>
        <label class="block">
            <span class="lbl">{{ __('materials.fields.origin') }}</span>
            <input name="origin" value="{{ old('origin', $material->origin) }}" maxlength="100" class="fld">
        </label>

        <fieldset class="sm:col-span-2">
            <legend class="lbl">{{ __('materials.fields.allergens') }}</legend>
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-1.5 mt-1">
                @foreach (Allergen::cases() as $allergen)
                    <label class="flex items-center gap-2 text-[12.5px] rounded-lg border border-black/5 px-2.5 py-1.5 has-checked:bg-amber-soft">
                        <input type="checkbox" name="allergens[]" value="{{ $allergen->value }}" @checked(in_array($allergen->value, $selected, true)) class="accent-amber-deep">
                        {{ $allergen->label() }}
                    </label>
                @endforeach
            </div>
            @error('allergens.*')<p class="fld-error">{{ $message }}</p>@enderror
        </fieldset>

        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('materials.fields.storage_conditions') }}</span>
            <input name="storage_conditions" value="{{ old('storage_conditions', $material->storage_conditions) }}" maxlength="255" class="fld">
        </label>
        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('materials.fields.specification') }}</span>
            <textarea name="specification" rows="3" maxlength="2000" class="fld">{{ old('specification', $material->specification) }}</textarea>
        </label>
        <label class="flex items-center gap-2 text-[13px] font-bold">
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" @checked(old('active', $material->active)) class="accent-teal-deep">
            {{ __('materials.fields.active') }}
        </label>

        <div class="sm:col-span-2 flex justify-end gap-2 pt-2 border-t border-black/5">
            <a href="{{ route('portal.raw-materials.index') }}" class="btn-ghost">{{ __('common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('common.save') }}</button>
        </div>
    </form>

    @if ($editing)
        @can('records.delete')
            <form method="POST" action="{{ route('portal.raw-materials.destroy', $material) }}" class="max-w-3xl flex justify-end" onsubmit="return confirm(@js(__('materials.delete_confirm', ['code' => $material->code])))">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
            </form>
        @endcan
    @endif
</x-layouts.portal>
