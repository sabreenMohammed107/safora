@php($editing = $sector->exists)

<x-layouts.admin :title="$editing ? $sector->key : __('reference.sectors.new')" :eyebrow="__('reference.eyebrow').' · '.($sector->key ?? __('reference.code_auto'))" :heading="$editing ? $sector->name : __('reference.sectors.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.reference.sectors.index') }}" class="hover:text-ink">{{ __('reference.nav.sectors') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink font-mono">{{ $sector->key ?? __('reference.sectors.new') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ $editing ? route('admin.reference.sectors.update', $sector) : route('admin.reference.sectors.store') }}" class="space-y-5 max-w-3xl">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card p-5 space-y-4">
            <div class="grid sm:grid-cols-2 gap-4 items-end">
                <div class="block">
                    <span class="lbl">{{ __('reference.fields.code') }}</span>
                    <p class="fld font-mono bg-canvas/60" dir="ltr">{{ $sector->key ?? __('reference.code_auto') }}</p>
                </div>
                <div class="pb-2">@include('admin.reference.partials.active-toggle', ['model' => $sector])</div>
            </div>
            @include('admin.haccp.library.translated-field', ['name' => 'name', 'label' => __('reference.fields.name'), 'model' => $sector, 'required' => true, 'max' => 120])
        </section>

        <div class="flex items-center gap-2 justify-end">
            <a href="{{ route('admin.reference.sectors.index') }}" class="btn-ghost">{{ __('library.common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
        </div>
    </form>
</x-layouts.admin>
