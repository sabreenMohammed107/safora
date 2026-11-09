@php
    use App\Enums\PackagingType;

    $editing = $material->exists;
@endphp

<x-layouts.portal :title="$editing ? $material->code : __('materials.packaging.new')">
    <div>
        <a href="{{ route('portal.packaging-materials.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ __('materials.packaging.title') }}</a>
        <h1 class="text-2xl font-extrabold mt-1">{{ $editing ? $material->code.' · '.$material->name : __('materials.packaging.new') }}</h1>
    </div>

    <form method="POST" action="{{ $editing ? route('portal.packaging-materials.update', $material) : route('portal.packaging-materials.store') }}" class="card p-5 max-w-3xl grid sm:grid-cols-2 gap-4">
        @csrf
        @if ($editing) @method('PUT') @endif

        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('materials.fields.name') }} *</span>
            <input name="name" value="{{ old('name', $material->name) }}" required maxlength="150" class="fld">
            @error('name')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('materials.fields.material_type') }} *</span>
            <select name="material_type" class="fld">
                @foreach (PackagingType::cases() as $type)<option value="{{ $type->value }}" @selected(old('material_type', $material->material_type?->value) === $type->value)>{{ $type->label() }}</option>@endforeach
            </select>
            @error('material_type')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('materials.fields.closure_system') }}</span>
            <input name="closure_system" value="{{ old('closure_system', $material->closure_system) }}" maxlength="150" class="fld">
        </label>
        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('materials.fields.supplier') }}</span>
            <input name="supplier" value="{{ old('supplier', $material->supplier) }}" maxlength="150" class="fld">
        </label>
        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('materials.fields.specification') }}</span>
            <textarea name="specification" rows="3" maxlength="2000" class="fld">{{ old('specification', $material->specification) }}</textarea>
        </label>
        <label class="flex items-center gap-2 text-[13px] font-bold">
            <input type="hidden" name="food_contact" value="0">
            <input type="checkbox" name="food_contact" value="1" @checked(old('food_contact', $material->food_contact)) class="accent-teal-deep">
            {{ __('materials.fields.food_contact') }}
        </label>
        <label class="flex items-center gap-2 text-[13px] font-bold">
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" @checked(old('active', $material->active)) class="accent-teal-deep">
            {{ __('materials.fields.active') }}
        </label>

        <div class="sm:col-span-2 flex justify-end gap-2 pt-2 border-t border-black/5">
            <a href="{{ route('portal.packaging-materials.index') }}" class="btn-ghost">{{ __('common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('common.save') }}</button>
        </div>
    </form>

    @if ($editing)
        @can('records.delete')
            <form method="POST" action="{{ route('portal.packaging-materials.destroy', $material) }}" class="max-w-3xl flex justify-end" onsubmit="return confirm(@js(__('materials.delete_confirm', ['code' => $material->code])))">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
            </form>
        @endcan
    @endif
</x-layouts.portal>
