@php($editing = $product->exists)

<x-layouts.admin :title="$editing ? $product->code : __('reference.products.new')" :eyebrow="__('reference.eyebrow').' · '.($product->code ?? __('reference.code_auto'))" :heading="$editing ? $product->name : __('reference.products.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.reference.products.index') }}" class="hover:text-ink">{{ __('reference.nav.products') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink font-mono">{{ $product->code ?? __('reference.products.new') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ $editing ? route('admin.reference.products.update', $product) : route('admin.reference.products.store') }}" class="space-y-5 max-w-4xl">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card p-5 space-y-4">
            <div class="grid sm:grid-cols-3 gap-4 items-end">
                <div class="block">
                    <span class="lbl">{{ __('reference.fields.code') }}</span>
                    <p class="fld font-mono bg-canvas/60" dir="ltr">{{ $product->code ?? __('reference.code_auto') }}</p>
                </div>
                <label class="block">
                    <span class="lbl">{{ __('reference.fields.batch_code') }}</span>
                    <input name="batch_code" value="{{ old('batch_code', $product->batch_code) }}" maxlength="8" class="fld font-mono uppercase" dir="ltr" placeholder="WTR">
                    @error('batch_code')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <div class="pb-2">@include('admin.reference.partials.active-toggle', ['model' => $product])</div>
            </div>

            @include('admin.haccp.library.translated-field', ['name' => 'name', 'label' => __('reference.fields.name'), 'model' => $product, 'required' => true, 'max' => 200])

            <div class="grid sm:grid-cols-2 gap-4">
                <label class="block">
                    <span class="lbl">{{ __('reference.fields.sector') }} *</span>
                    <select name="sector_id" class="fld" required>
                        <option value="">{{ __('reference.products.none') }}</option>
                        @foreach ($sectors as $sector)<option value="{{ $sector->id }}" @selected((int) old('sector_id', $product->sector_id) === $sector->id)>{{ $sector->key }} · {{ $sector->name }}</option>@endforeach
                    </select>
                    @error('sector_id')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('reference.fields.storage_type') }} *</span>
                    <select name="storage_type_id" class="fld" required>
                        <option value="">{{ __('reference.products.none') }}</option>
                        @foreach ($storageTypes as $storageType)<option value="{{ $storageType->id }}" @selected((int) old('storage_type_id', $product->storage_type_id) === $storageType->id)>{{ $storageType->name }}</option>@endforeach
                    </select>
                    @error('storage_type_id')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
            </div>

            @include('admin.haccp.library.translated-field', ['name' => 'activity', 'label' => __('reference.fields.activity'), 'model' => $product, 'max' => 120])
            @include('admin.haccp.library.translated-field', ['name' => 'recall_example', 'label' => __('reference.fields.recall_example'), 'model' => $product, 'long' => true, 'max' => 500])
        </section>

        <div class="flex items-center gap-2 justify-end">
            @if ($editing)
                <a href="{{ route('admin.reference.products.show', $product) }}" class="btn-ghost me-auto"><i class="fa-solid fa-diagram-project"></i> {{ __('reference.products.view_plan') }}</a>
            @endif
            <a href="{{ route('admin.reference.products.index') }}" class="btn-ghost">{{ __('library.common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
        </div>
    </form>
</x-layouts.admin>
