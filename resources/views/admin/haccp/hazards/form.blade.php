@php
    use App\Enums\HazardGroup;
    use App\Models\HazardAssociation;

    $editing = $hazard->exists;
@endphp

<x-layouts.admin :title="$editing ? $hazard->code : __('hazards.new')" :eyebrow="'HAZARD LIBRARY · '.($hazard->code ?? __('hazards.code_auto'))" :heading="$editing ? $hazard->name : __('hazards.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.hazards.index') }}" class="hover:text-ink">{{ __('admin.nav.hazards') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink font-mono">{{ $hazard->code ?? __('hazards.new') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ $editing ? route('admin.haccp.hazards.update', $hazard) : route('admin.haccp.hazards.store') }}" class="space-y-5 max-w-5xl">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card p-5 space-y-4">
            <div class="grid sm:grid-cols-3 gap-4">
                <div class="block">
                    <span class="lbl">{{ __('hazards.fields.code') }}</span>
                    <p class="fld font-mono bg-canvas/60" dir="ltr">{{ $hazard->code ?? __('hazards.code_auto') }}</p>
                </div>
                <label class="block">
                    <span class="lbl">{{ __('hazards.fields.group') }} *</span>
                    <select name="group" class="fld" @disabled($editing)>
                        @foreach (HazardGroup::cases() as $group)<option value="{{ $group->value }}" @selected(old('group', $hazard->group?->value) === $group->value)>{{ $group->label() }}</option>@endforeach
                    </select>
                    @if ($editing)<input type="hidden" name="group" value="{{ $hazard->group->value }}">@endif
                    @error('group')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('hazards.fields.typical_severity') }}</span>
                    <input type="number" min="1" max="5" name="typical_severity" value="{{ old('typical_severity', $hazard->typical_severity) }}" class="fld font-mono" dir="ltr">
                    @error('typical_severity')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
            </div>
            @include('admin.haccp.library.translated-field', ['name' => 'name', 'label' => __('hazards.fields.name'), 'model' => $hazard, 'required' => true, 'max' => 200])
            @include('admin.haccp.library.translated-field', ['name' => 'sub_type', 'label' => __('hazards.fields.sub_type'), 'model' => $hazard, 'max' => 120])
            <label class="block">
                <span class="lbl">{{ __('hazards.fields.source') }}</span>
                <input name="source" value="{{ old('source', $hazard->source) }}" maxlength="500" class="fld" dir="ltr">
                @error('source')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
        </section>

        <div class="flex items-center gap-2 justify-end">
            <a href="{{ route('admin.haccp.hazards.index') }}" class="btn-ghost">{{ __('library.common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
        </div>
    </form>

    @if ($editing)
        <section id="associations" class="card max-w-5xl">
            <div class="p-5 border-b border-black/5">
                <h2 class="font-extrabold"><i class="fa-solid fa-sitemap text-brand-deep"></i> {{ __('hazards.associations.title') }}</h2>
                <p class="text-[12.5px] text-ink/60 mt-1">{{ __('hazards.associations.intro') }}</p>
                @if ($errors->hasAny(['sector_id', 'product_id', 'step_type_id', 'default_severity', 'default_likelihood', 'typical_controls.ar', 'typical_controls.en', 'reference']))
                    <ul class="mt-3 text-[12.5px] text-rose-deep list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                @endif
            </div>

            <div class="divide-y divide-black/5">
                @forelse ($hazard->associations as $association)
                    <details class="px-5 py-3 group">
                        <summary class="flex flex-wrap items-center gap-2 cursor-pointer text-[13px]">
                            <span class="font-bold">{{ $association->sector->name }}</span>
                            <span class="pill bg-canvas text-ink/70">{{ $association->product?->name ?? __('hazards.associations.all_products') }}</span>
                            <span class="pill bg-teal-soft text-teal-deep">{{ $association->stepType?->name ?? __('hazards.associations.whole_process') }}</span>
                            @if ($association->default_score)<span class="ms-auto font-mono text-[12px]">S×L = {{ $association->default_score }}</span>@endif
                        </summary>
                        <form method="POST" action="{{ route('admin.haccp.hazards.associations.update', [$hazard, $association]) }}" class="mt-3">
                            @csrf
                            @method('PUT')
                            @include('admin.haccp.hazards.association-fields')
                            <div class="flex justify-end gap-2 mt-3">
                                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('admin.haccp.hazards.associations.destroy', [$hazard, $association]) }}" class="flex justify-end mt-2" onsubmit="return confirm(@js(__('library.common.delete_confirm', ['name' => $association->sector->name])))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
                        </form>
                    </details>
                @empty
                    <p class="px-5 py-6 text-center text-[13px] text-ink/55">{{ __('hazards.associations.empty') }}</p>
                @endforelse
            </div>

            <form method="POST" action="{{ route('admin.haccp.hazards.associations.store', $hazard) }}" class="p-5 border-t border-black/5 bg-canvas/40">
                @csrf
                <h3 class="font-extrabold text-[13px] mb-3"><i class="fa-solid fa-plus"></i> {{ __('hazards.associations.add') }}</h3>
                @include('admin.haccp.hazards.association-fields', ['association' => new HazardAssociation, 'useOld' => true])
                <div class="flex justify-end mt-3">
                    <button type="submit" class="btn-dark"><i class="fa-solid fa-plus"></i> {{ __('hazards.associations.add') }}</button>
                </div>
            </form>
        </section>

        <form method="POST" action="{{ route('admin.haccp.hazards.destroy', $hazard) }}" class="max-w-5xl flex justify-end" onsubmit="return confirm(@js(__('library.common.delete_confirm', ['name' => $hazard->code])))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
        </form>
    @endif
</x-layouts.admin>
