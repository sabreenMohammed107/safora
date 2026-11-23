@php
    use App\Enums\ProgramStatus;
    use App\Services\Haccp\LibrarySchema;

    $editing = $template->exists;
    $value = fn (string $table): array => old($table) ? (json_decode(old($table), true) ?: []) : $template->table($table);
    // CCP/OPRP rows name the flow step they control; the flow editor marks matching steps with these badges.
    $flowBadges = collect(['CCP' => 'ccps', 'OPRP' => 'oprps'])
        ->flatMap(fn (string $table, string $class) => collect($value($table))->map(fn (array $row, int $index) => [
            'ar' => is_array($row['step'] ?? null) ? ($row['step']['ar'] ?? '') : (string) ($row['step'] ?? ''),
            'en' => is_array($row['step'] ?? null) ? ($row['step']['en'] ?? '') : '',
            'label' => filled($row['id'] ?? null) ? (string) $row['id'] : $class.'-'.($index + 1),
            'class' => $class,
        ]))
        ->values()
        ->all();
@endphp

<x-layouts.admin :title="$editing ? $template->name : __('library.plans.new')" eyebrow="HACCP PLAN TEMPLATE" :heading="$editing ? $template->name : __('library.plans.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.plans.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_plans') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ $editing ? $template->name : __('library.plans.new') }}</span>
    </x-slot:breadcrumbs>

    @if ($editing)
        <x-slot:actions>
            <a href="{{ route('admin.haccp.plans.show', $template) }}" target="_blank" rel="noopener" class="btn-ghost"><i class="fa-solid fa-print"></i> {{ __('library.common.preview') }}</a>
        </x-slot:actions>
    @endif

    <form method="POST" action="{{ $editing ? route('admin.haccp.plans.update', $template) : route('admin.haccp.plans.store') }}"
          class="space-y-5" x-data="{ tab: 'doc', dirty: false }" @input="dirty = true" @change="dirty = true" @submit="dirty = false"
          x-init="window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } })">
        @csrf
        @if ($editing) @method('PUT') @endif

        @if ($errors->any())
            <div class="rounded-xl bg-rose-soft px-4 py-3 text-[12.5px] font-bold text-rose-deep space-y-1" role="alert">
                @foreach ($errors->all() as $message)<p><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</p>@endforeach
            </div>
        @endif

        {{-- 13 sections: per-product ones edit here, shared ones link to the shared page --}}
        <nav class="card p-2 flex flex-wrap gap-1" aria-label="{{ __('library.plans.title') }}">
            @foreach (LibrarySchema::PLAN_SECTIONS as $section => $meta)
                @if ($meta['source'] === 'template')
                    <button type="button" @click="tab = '{{ $section }}'" :aria-current="tab === '{{ $section }}' ? 'true' : null"
                            class="px-3 py-1.5 rounded-lg text-[12.5px] font-bold flex items-center gap-1.5" :class="tab === '{{ $section }}' ? 'bg-ink text-white' : 'hover:bg-canvas'">
                        <span class="font-mono text-[10px] opacity-60">{{ $loop->iteration }}</span><i class="fa-solid {{ $meta['icon'] }} text-[11px]"></i> {{ __('library.plans.sections.'.$section) }}
                    </button>
                @else
                    <a href="{{ route('admin.haccp.plans.shared') }}#{{ $section }}" class="px-3 py-1.5 rounded-lg text-[12.5px] font-bold flex items-center gap-1.5 text-ink/45 hover:bg-canvas" title="{{ __('library.plans.shared_intro') }}">
                        <span class="font-mono text-[10px] opacity-60">{{ $loop->iteration }}</span><i class="fa-solid {{ $meta['icon'] }} text-[11px]"></i> {{ __('library.plans.sections.'.$section) }}
                        <span class="pill bg-canvas text-ink/50 text-[9.5px]">{{ __('library.plans.shared_badge') }}</span>
                    </a>
                @endif
            @endforeach
        </nav>

        {{-- 1. Document data --}}
        <section class="card p-5 space-y-4" x-show="tab === 'doc'">
            <div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <label class="block">
                    <span class="lbl">{{ __('library.plans.fields.key') }} *</span>
                    @if ($editing)
                        <input value="{{ $template->key }}" disabled class="fld font-mono" dir="ltr">
                    @else
                        <input name="key" value="{{ old('key') }}" required maxlength="32" pattern="[a-z0-9][a-z0-9\-]{1,31}" class="fld font-mono" dir="ltr">
                        <span class="mt-1 block text-[11px] text-ink/50">{{ __('library.plans.key_hint') }}</span>
                    @endif
                </label>
                @foreach (['icon' => 64, 'doc_no' => 32, 'version' => 8] as $field => $max)
                    <label class="block">
                        <span class="lbl">{{ __('library.plans.fields.'.$field) }} *</span>
                        <input name="{{ $field }}" value="{{ old($field, $template->{$field}) }}" required maxlength="{{ $max }}" class="fld font-mono" dir="ltr">
                    </label>
                @endforeach
                <label class="block">
                    <span class="lbl">{{ __('library.plans.fields.issue_date') }}</span>
                    <input type="date" name="issue_date" value="{{ old('issue_date', $template->issue_date?->toDateString()) }}" class="fld font-mono" dir="ltr">
                </label>
            </div>
            @include('admin.haccp.library.translated-field', ['name' => 'name', 'label' => __('library.plans.fields.name'), 'model' => $template, 'required' => true, 'max' => 120])
            <fieldset>
                <legend class="lbl">{{ __('library.plans.fields.sectors') }} *</legend>
                <p class="text-[11px] text-ink/50">{{ __('library.plans.sectors_hint') }}</p>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($sectors as $sector)
                        <label class="inline-flex items-center gap-1.5 rounded-lg border border-black/10 px-2.5 py-1 text-[12px] cursor-pointer has-checked:bg-teal-soft has-checked:border-teal/40">
                            <input type="checkbox" name="sectors[]" value="{{ $sector->key }}" @checked(in_array($sector->key, old('sectors', $template->sectors ?? []), true)) class="accent-teal-deep"> {{ $sector->name }}
                        </label>
                    @endforeach
                </div>
                @error('sectors')<p class="fld-error">{{ $message }}</p>@enderror
            </fieldset>
            @foreach (['scope', 'review_cycle', 'doc_status'] as $field)
                @include('admin.haccp.library.translated-field', ['name' => $field, 'label' => __('library.plans.fields.'.$field), 'model' => $template, 'max' => 500])
            @endforeach
            <label class="block w-48">
                <span class="lbl">{{ __('library.common.status') }} *</span>
                <select name="status" class="fld">
                    @foreach (ProgramStatus::cases() as $status)<option value="{{ $status->value }}" @selected(old('status', $template->status?->value) === $status->value)>{{ $status->label() }}</option>@endforeach
                </select>
            </label>
        </section>

        {{-- Per-product tables --}}
        @foreach (['product' => 'product', 'flow' => 'flow', 'hazards' => 'hazards', 'ccp' => 'ccps', 'oprp' => 'oprps'] as $section => $table)
            <section class="card p-5" x-show="tab === '{{ $section }}'" x-cloak>
                <h2 class="font-extrabold mb-3">{{ __('library.plans.sections.'.$section) }}</h2>
                @if ($table === 'flow')
                    @include('admin.haccp.library.flow-editor', ['name' => $table, 'columns' => $tables[$table], 'rows' => $value($table), 'badges' => $flowBadges])
                @else
                    @include('admin.haccp.library.table-editor', ['name' => $table, 'columns' => $tables[$table], 'rows' => $value($table), 'compact' => $table === 'product'])
                @endif
            </section>
        @endforeach

        <div class="sticky bottom-0 z-10 flex flex-wrap items-center gap-3 px-5 py-3 rounded-2xl border border-black/5 bg-white/95 backdrop-blur shadow-sm">
            <p x-show="dirty" x-cloak class="text-[12px] font-bold text-amber-deep"><i class="fa-solid fa-circle-dot text-[9px]"></i> {{ __('library.common.unsaved') }}</p>
            <div class="ms-auto flex gap-2">
                <a href="{{ route('admin.haccp.plans.index') }}" class="btn-ghost" @click="dirty = false">{{ __('library.common.cancel') }}</a>
                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form method="POST" action="{{ route('admin.haccp.plans.destroy', $template) }}" class="flex justify-end" onsubmit="return confirm(@js(__('library.common.delete_confirm', ['name' => $template->name])))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
        </form>
    @endif
</x-layouts.admin>
