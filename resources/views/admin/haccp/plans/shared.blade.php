@php use App\Services\Haccp\LibrarySchema; @endphp

<x-layouts.admin :title="__('library.plans.shared')" eyebrow="HACCP PLAN TEMPLATES · SHARED" :heading="__('library.plans.shared')" :intro="__('library.plans.shared_intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.plans.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_plans') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('library.plans.shared') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ route('admin.haccp.plans.shared.update') }}" class="space-y-5"
          x-data="{ dirty: false }" @input="dirty = true" @change="dirty = true" @submit="dirty = false"
          x-init="window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } })">
        @csrf
        @method('PUT')

        @if ($errors->any())
            <div class="rounded-xl bg-rose-soft px-4 py-3 text-[12.5px] font-bold text-rose-deep space-y-1" role="alert">
                @foreach ($errors->all() as $message)<p><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</p>@endforeach
            </div>
        @endif

        @foreach ($tables as $key => $columns)
            @php($position = array_search($key, array_keys(LibrarySchema::PLAN_SECTIONS), true) + 1)
            <details id="{{ $key }}" class="card group" @if ($loop->first || $errors->has($key)) open @endif>
                <summary class="px-5 py-4 flex items-center gap-2 cursor-pointer font-extrabold">
                    <span class="font-mono text-[11px] text-ink/45">{{ $position }}</span>
                    <i class="fa-solid {{ LibrarySchema::PLAN_SECTIONS[$key]['icon'] }} text-brand-deep"></i> {{ __('library.plans.sections.'.$key) }}
                    <span class="font-mono text-[11px] text-ink/45">({{ count($refs[$key] ?? []) }})</span>
                    <i class="fa-solid fa-chevron-down ms-auto text-xs text-ink/40 group-open:rotate-180 transition"></i>
                </summary>
                <div class="px-5 pb-5">
                    @php($rows = old($key) ? (json_decode(old($key), true) ?: []) : ($refs[$key] ?? []))
                    @include('admin.haccp.library.table-editor', ['name' => $key, 'columns' => $columns, 'rows' => $rows, 'compact' => count($columns) <= 2])
                </div>
            </details>
        @endforeach

        <div class="sticky bottom-0 z-10 flex flex-wrap items-center gap-3 px-5 py-3 rounded-2xl border border-black/5 bg-white/95 backdrop-blur shadow-sm">
            <p x-show="dirty" x-cloak class="text-[12px] font-bold text-amber-deep"><i class="fa-solid fa-circle-dot text-[9px]"></i> {{ __('library.common.unsaved') }}</p>
            <div class="ms-auto flex gap-2">
                <a href="{{ route('admin.haccp.plans.index') }}" class="btn-ghost" @click="dirty = false">{{ __('library.common.cancel') }}</a>
                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
            </div>
        </div>
    </form>
</x-layouts.admin>
