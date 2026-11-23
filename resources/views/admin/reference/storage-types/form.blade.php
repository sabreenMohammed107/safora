@php($editing = $storageType->exists)

<x-layouts.admin :title="$editing ? $storageType->code : __('reference.storage_types.new')" :eyebrow="__('reference.eyebrow').' · '.($storageType->code ?? 'STORAGE')" :heading="$editing ? $storageType->name : __('reference.storage_types.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.reference.storage-types.index') }}" class="hover:text-ink">{{ __('reference.nav.storage_types') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink font-mono">{{ $storageType->code ?? __('reference.storage_types.new') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ $editing ? route('admin.reference.storage-types.update', $storageType) : route('admin.reference.storage-types.store') }}" class="space-y-5 max-w-3xl">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card p-5 space-y-4">
            <div class="grid sm:grid-cols-3 gap-4 items-end">
                <label class="block">
                    <span class="lbl">{{ __('reference.fields.code') }} @unless ($editing) * @endunless</span>
                    @if ($editing)
                        <p class="fld font-mono bg-canvas/60" dir="ltr">{{ $storageType->code }}</p>
                    @else
                        <input name="code" value="{{ old('code') }}" required maxlength="32" class="fld font-mono uppercase" dir="ltr" placeholder="CHILLED">
                        <span class="block text-[11.5px] text-ink/55 mt-1">{{ __('reference.storage_types.code_hint') }}</span>
                    @endif
                    @error('code')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('reference.fields.sort_order') }}</span>
                    <input type="number" name="sort_order" min="0" max="999" value="{{ old('sort_order', $storageType->sort_order) }}" class="fld font-mono" dir="ltr">
                    @error('sort_order')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <div class="pb-2">@include('admin.reference.partials.active-toggle', ['model' => $storageType])</div>
            </div>
            @include('admin.haccp.library.translated-field', ['name' => 'name', 'label' => __('reference.fields.name'), 'model' => $storageType, 'required' => true, 'max' => 120])
        </section>

        <div class="flex items-center gap-2 justify-end">
            <a href="{{ route('admin.reference.storage-types.index') }}" class="btn-ghost">{{ __('library.common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
        </div>
    </form>
</x-layouts.admin>
