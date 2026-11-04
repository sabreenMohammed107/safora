@php
    use App\Enums\ProgramStatus;

    $editing = $template->exists;
    $records = $template->sample_records ?? [];
    $rowsFor = fn (string $tab): array => old('records.'.$tab) ? (json_decode(old('records.'.$tab), true) ?: []) : ($records[$tab] ?? []);
@endphp

<x-layouts.admin :title="$editing ? $template->name : __('library.trace.new')" :eyebrow="'TRACEABILITY · '.($template->code ?? '')" :heading="$editing ? $template->name : __('library.trace.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.trace.index') }}" class="hover:text-ink">{{ __('admin.nav.traceability') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ $editing ? $template->code : __('library.trace.new') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ $editing ? route('admin.haccp.trace.update', $template) : route('admin.haccp.trace.store') }}"
          class="space-y-5" x-data="{ tab: 'tr01', dirty: false }" @input="dirty = true" @change="dirty = true" @submit="dirty = false"
          x-init="window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } })">
        @csrf
        @if ($editing) @method('PUT') @endif

        @if ($errors->any())
            <div class="rounded-xl bg-rose-soft px-4 py-3 text-[12.5px] font-bold text-rose-deep space-y-1" role="alert">
                @foreach ($errors->all() as $message)<p><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</p>@endforeach
            </div>
        @endif

        <section class="card p-5 space-y-4">
            <div class="grid sm:grid-cols-3 gap-4">
                <label class="block">
                    <span class="lbl">{{ __('library.trace.fields.code') }} *</span>
                    @if ($editing)
                        <input value="{{ $template->code }}" disabled class="fld font-mono" dir="ltr">
                    @else
                        <input name="code" value="{{ old('code') }}" required maxlength="24" pattern="[A-Z0-9][A-Z0-9\-]{2,23}" placeholder="TR-XXX-001" class="fld font-mono" dir="ltr">
                    @endif
                    @error('code')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('library.common.status') }} *</span>
                    <select name="status" class="fld">
                        @foreach (ProgramStatus::cases() as $status)<option value="{{ $status->value }}" @selected(old('status', $template->status?->value) === $status->value)>{{ $status->label() }}</option>@endforeach
                    </select>
                </label>
            </div>
            @include('admin.haccp.library.translated-field', ['name' => 'name', 'label' => __('library.trace.fields.name'), 'model' => $template, 'required' => true, 'max' => 160])
            <label class="block max-w-sm">
                <span class="lbl">{{ __('library.trace.fields.sector') }} *</span>
                <select name="sector" required class="fld">
                    <option value="">—</option>
                    @foreach ($sectors as $sector)
                        <option value="{{ $sector->key }}" @selected(old('sector', $template->sector) === $sector->key)>{{ $sector->name }}</option>
                    @endforeach
                </select>
                <span class="mt-1 block text-[11px] text-ink/50">{{ __('library.plans.sectors_hint') }}</span>
                @error('sector')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            @include('admin.haccp.library.translated-field', ['name' => 'category', 'label' => __('library.trace.fields.category'), 'model' => $template, 'max' => 120])
            @include('admin.haccp.library.translated-field', ['name' => 'notes', 'label' => __('library.trace.fields.notes'), 'model' => $template, 'long' => true, 'max' => 1000])
        </section>

        <nav class="card p-2 flex flex-wrap gap-1" aria-label="{{ __('library.trace.title') }}">
            @foreach ($tabs as $key => $tab)
                <button type="button" @click="tab = '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'true' : null"
                        class="px-3 py-1.5 rounded-lg text-[12px] font-bold flex items-center gap-1.5" :class="tab === '{{ $key }}' ? 'bg-ink text-white' : 'hover:bg-canvas'">
                    <i class="fa-solid {{ $tab['icon'] }} text-[11px]"></i> {{ __('library.trace.tabs.'.$key) }}
                    <span class="font-mono text-[10px] opacity-60">{{ count($records[$key] ?? []) }}</span>
                </button>
            @endforeach
        </nav>

        @foreach ($tabs as $key => $tab)
            <section class="card p-5" x-show="tab === '{{ $key }}'" @if (! $loop->first) x-cloak @endif>
                <h2 class="font-extrabold mb-3"><span class="font-mono text-[11px] text-ink/45">{{ $tab['code'] }}</span> {{ __('library.trace.tabs.'.$key) }}</h2>
                @include('admin.haccp.library.table-editor', ['name' => 'records['.$key.']', 'columns' => $tab['fields'], 'rows' => $rowsFor($key)])
            </section>
        @endforeach

        <div class="sticky bottom-0 z-10 flex flex-wrap items-center gap-3 px-5 py-3 rounded-2xl border border-black/5 bg-white/95 backdrop-blur shadow-sm">
            <p x-show="dirty" x-cloak class="text-[12px] font-bold text-amber-deep"><i class="fa-solid fa-circle-dot text-[9px]"></i> {{ __('library.common.unsaved') }}</p>
            <div class="ms-auto flex gap-2">
                <a href="{{ route('admin.haccp.trace.index') }}" class="btn-ghost" @click="dirty = false">{{ __('library.common.cancel') }}</a>
                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form method="POST" action="{{ route('admin.haccp.trace.destroy', $template) }}" class="flex justify-end" onsubmit="return confirm(@js(__('library.common.delete_confirm', ['name' => $template->code])))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
        </form>
    @endif
</x-layouts.admin>
