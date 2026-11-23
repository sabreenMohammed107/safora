@php
    use App\Enums\HazardGroup;

    $editing = $hazard->exists;
    $selected = collect(old('saudi_hazards', $hazard->saudiHazards->pluck('id')->all()))->map(fn ($id): int => (int) $id)->all();
@endphp

<x-layouts.admin :title="$editing ? $hazard->code : __('reference.hazards.new')" :eyebrow="__('reference.eyebrow').' · '.($hazard->code ?? __('reference.code_auto'))" :heading="$editing ? $hazard->name : __('reference.hazards.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.reference.general-hazards.index') }}" class="hover:text-ink">{{ __('reference.nav.hazards') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink font-mono">{{ $hazard->code ?? __('reference.hazards.new') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ $editing ? route('admin.reference.general-hazards.update', $hazard) : route('admin.reference.general-hazards.store') }}" class="space-y-5 max-w-4xl">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card p-5 space-y-4">
            <div class="grid sm:grid-cols-3 gap-4 items-end">
                <div class="block">
                    <span class="lbl">{{ __('reference.fields.code') }}</span>
                    <p class="fld font-mono bg-canvas/60" dir="ltr">{{ $hazard->code ?? __('reference.code_auto') }}</p>
                </div>
                <label class="block">
                    <span class="lbl">{{ __('reference.fields.group') }}</span>
                    <select name="group" class="fld">
                        @foreach ([HazardGroup::Biological, HazardGroup::Chemical, HazardGroup::Physical, HazardGroup::Allergen] as $group)
                            <option value="{{ $group->value }}" @selected(old('group', $hazard->group?->value) === $group->value)>{{ $group->label() }}</option>
                        @endforeach
                        <option value="" @selected(old('group', $hazard->group?->value) === null)>{{ __('reference.hazards.mixed_group') }}</option>
                    </select>
                    @error('group')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <div class="pb-2">@include('admin.reference.partials.active-toggle', ['model' => $hazard])</div>
            </div>

            @include('admin.haccp.library.translated-field', ['name' => 'name', 'label' => __('reference.fields.name'), 'model' => $hazard, 'required' => true, 'max' => 200])

            <div x-data="{ filter: '' }">
                <span class="lbl">{{ __('reference.fields.saudi_hazards') }}</span>
                <p class="text-[12px] text-ink/55 mb-2">{{ __('reference.hazards.saudi_hint') }}</p>
                <input type="search" x-model="filter" placeholder="{{ __('library.common.search') }}" class="fld mt-0! mb-2" aria-label="{{ __('library.common.search') }}">
                <div class="max-h-72 overflow-y-auto rounded-xl border border-black/10 divide-y divide-black/5">
                    @foreach ($saudiHazards as $saudi)
                        @php($label = $saudi->code.' '.$saudi->getTranslation('name', 'ar', false).' '.$saudi->getTranslation('name', 'en', false))
                        <label class="flex items-center gap-3 px-3 py-2 text-[13px] cursor-pointer hover:bg-canvas/60"
                               x-show="filter === '' || @js(mb_strtolower($label)).includes(filter.toLowerCase())">
                            <input type="checkbox" name="saudi_hazards[]" value="{{ $saudi->id }}" class="w-4 h-4 accent-brand" @checked(in_array($saudi->id, $selected, true))>
                            <span class="font-mono text-[12px] font-bold w-24 shrink-0" dir="ltr">{{ $saudi->code }}</span>
                            <span>{{ $saudi->name }}</span>
                            <span class="ms-auto pill bg-canvas text-ink/60">{{ $saudi->group->label() }}</span>
                        </label>
                    @endforeach
                </div>
                @error('saudi_hazards')<p class="fld-error">{{ $message }}</p>@enderror
                @error('saudi_hazards.*')<p class="fld-error">{{ $message }}</p>@enderror
            </div>
        </section>

        <div class="flex items-center gap-2 justify-end">
            <a href="{{ route('admin.reference.general-hazards.index') }}" class="btn-ghost">{{ __('library.common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
        </div>
    </form>

    @if ($editing)
        <section id="used-at" class="card max-w-4xl scroll-mt-24">
            <div class="p-5 border-b border-black/5">
                <h2 class="font-extrabold"><i class="fa-solid fa-diagram-project text-brand-deep"></i> {{ __('reference.fields.used_at') }}</h2>
            </div>
            @php($byProduct = $hazard->stageHazards->groupBy(fn ($stageHazard) => $stageHazard->stage->product_id))
            <div class="p-5">
                @if ($byProduct->isEmpty())
                    <p class="text-center text-[13px] text-ink/55">{{ __('reference.hazards.used_at_empty') }}</p>
                @else
                    <p class="text-[12.5px] text-ink/60 mb-3">{{ trans_choice('reference.hazards.used_in_products', $byProduct->count(), ['count' => $byProduct->count(), 'stages' => $hazard->stageHazards->count()]) }}</p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($byProduct as $rows)
                            @php($product = $rows->first()->stage->product)
                            <a href="{{ route('admin.reference.products.show', $product).'#row-'.$rows->first()->id }}" class="pill bg-canvas text-ink/75 hover:bg-brand-soft hover:text-brand-deep" title="{{ $rows->map(fn ($row) => $row->stage->name)->join('، ') }}">
                                <span class="font-mono text-[10.5px]" dir="ltr">{{ $product->code }}</span> {{ $product->name }} <span class="font-mono text-ink/45">×{{ $rows->count() }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif
</x-layouts.admin>
