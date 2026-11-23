@php
    use App\Enums\StageHazardClass;
    use App\Models\StageCriticalLimit;
    use App\Models\StageHazard;

    $stages = $product->stages;
    $hazards = $stages->flatMap(fn ($stage) => $stage->hazards);
    $openForm = old('_form');
@endphp

<x-layouts.admin :title="$product->code" :eyebrow="'HACCP PLAN · '.$product->code" :heading="$product->name" :intro="$product->activity">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.reference.products.index') }}" class="hover:text-ink">{{ __('reference.nav.products') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink font-mono">{{ $product->code }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="#stages" class="btn-ghost"><i class="fa-solid fa-list-ol"></i> {{ __('reference.stages.title') }}</a>
        <a href="{{ route('admin.reference.products.edit', $product) }}" class="btn-dark"><i class="fa-solid fa-pen"></i> {{ __('reference.products.edit') }}</a>
    </x-slot:actions>

    {{-- Product details --}}
    <section class="card p-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-4 text-[13px]">
        <div>
            <span class="lbl">{{ __('reference.fields.sector') }}</span>
            <p class="font-bold mt-1">{{ $product->sector?->name }} <span class="font-mono text-[11px] text-ink/45" dir="ltr">{{ $product->sector?->key }}</span></p>
        </div>
        <div>
            <span class="lbl">{{ __('reference.fields.storage_type') }}</span>
            <p class="mt-1">@if ($product->storageType)<span class="pill bg-teal-soft text-teal-deep">{{ $product->storageType->name }}</span>@else<span class="text-ink/40">—</span>@endif</p>
        </div>
        <div>
            <span class="lbl">{{ __('reference.fields.batch_code') }}</span>
            <p class="font-mono font-bold mt-1" dir="ltr">{{ $product->batch_code ?? '—' }}</p>
        </div>
        @if ($product->recall_example)
            <div class="sm:col-span-2 lg:col-span-3">
                <span class="lbl">{{ __('reference.fields.recall_example') }}</span>
                <p class="mt-1 text-ink/75">{{ $product->recall_example }}</p>
            </div>
        @endif
    </section>

    {{-- Plan summary --}}
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach ([
            ['stages', $stages->count(), 'fa-list-ol', 'bg-brand-soft text-brand-deep'],
            ['hazards', $hazards->count(), 'fa-triangle-exclamation', 'bg-canvas text-ink/70'],
            ['ccp', $hazards->where('plan_class', StageHazardClass::Ccp)->count(), 'fa-crosshairs', 'bg-rose-soft text-rose-deep'],
            ['oprp', $hazards->where('plan_class', StageHazardClass::Oprp)->count(), 'fa-shield-halved', 'bg-amber-soft text-amber-deep'],
        ] as [$key, $count, $icon, $tone])
            <div class="card p-4 flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl flex items-center justify-center {{ $tone }}"><i class="fa-solid {{ $icon }}"></i></span>
                <span><span class="block font-mono font-extrabold text-xl leading-none">{{ $count }}</span><span class="text-[12px] text-ink/55">{{ __('reference.products.summary.'.$key) }}</span></span>
            </div>
        @endforeach
    </section>

    @if ($stages->isEmpty())
        <p class="card p-8 text-center text-ink/55">{{ __('reference.products.no_stages') }}</p>
    @else
        {{-- The plan as one table, editable row by row (✏️) --}}
        @include('admin.reference.products.partials.plan-table')

        {{-- Flow diagram from the product's stages --}}
        <section class="card p-5">
            <h2 class="font-extrabold"><i class="fa-solid fa-diagram-project text-brand-deep"></i> {{ __('reference.products.flow') }}</h2>
            <p class="text-[12.5px] text-ink/60 mt-1 mb-4">{{ __('reference.products.flow_intro') }}</p>
            <div class="max-w-xl mx-auto">
                @include('admin.reference.products.partials.flow-diagram')
            </div>
        </section>
    @endif

    {{-- Stage editor: add, reorder, delete stages; hazards per stage; critical-limit alternatives --}}
    <div class="max-w-5xl">
        {{-- Stages and their hazards --}}
        <section id="stages" class="space-y-3 scroll-mt-24">
            <div class="px-1">
                <h2 class="font-extrabold text-lg"><i class="fa-solid fa-list-ol text-brand-deep"></i> {{ __('reference.stages.title') }}
                    <span class="text-ink/50 font-bold text-[12.5px]">· {{ trans_choice('reference.stages.count', $stages->count(), ['count' => $stages->count()]) }}</span>
                </h2>
                <p class="text-[12.5px] text-ink/60 mt-1">{{ __('reference.stages.intro') }}</p>
            </div>

            @foreach ($stages as $stage)
                @php($stageForm = 'stage-'.$stage->id)
                <details id="stage-card-{{ $stage->id }}" class="card group scroll-mt-24" @if (str_starts_with((string) $openForm, $stageForm)) open @endif>
                    <summary class="flex items-center gap-3 p-4 cursor-pointer list-none">
                        <span class="shrink-0 w-9 h-9 rounded-xl bg-ink text-white flex items-center justify-center font-mono font-extrabold text-[13px]">{{ $stage->sequence }}</span>
                        <span class="flex-1 min-w-0">
                            <span class="block font-extrabold leading-snug">{{ $stage->name }}</span>
                            <span class="flex flex-wrap items-center gap-1 mt-1 text-[11px]">
                                <span class="font-mono text-ink/45" dir="ltr">{{ $stage->code }}</span>
                                @if ($stage->is_conditional)<span class="pill bg-canvas text-ink/60">{{ __('reference.stages.conditional') }}</span>@endif
                                @foreach ($stage->hazards as $stageHazard)
                                    <span class="pill {{ $stageHazard->plan_class?->badgeClasses() ?? 'bg-canvas text-ink/60' }}" title="{{ $stageHazard->generalHazard->name }}">{{ $stageHazard->generalHazard->code }}@if ($stageHazard->plan_class) · {{ $stageHazard->plan_class->value }}@endif</span>
                                @endforeach
                            </span>
                        </span>
                        <span class="shrink-0 flex items-center gap-0.5">
                            @foreach (['up' => 'fa-arrow-up', 'down' => 'fa-arrow-down'] as $direction => $icon)
                                <form method="POST" action="{{ route('admin.reference.products.stages.move', [$product, $stage]) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="{{ $direction }}">
                                    <button type="submit" class="w-8 h-8 rounded-lg text-ink/60 hover:bg-canvas disabled:opacity-25"
                                            @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))
                                            aria-label="{{ __('library.common.move_'.$direction) }}: {{ $stage->name }}"><i class="fa-solid {{ $icon }} text-[12px]"></i></button>
                                </form>
                            @endforeach
                            <i class="fa-solid fa-chevron-down text-ink/35 text-[12px] ms-1 transition group-open:rotate-180"></i>
                        </span>
                    </summary>

                    <div class="border-t border-black/5 p-4 space-y-5">
                        {{-- Rename / conditional --}}
                        @php($useOld = $openForm === $stageForm)
                        <form method="POST" action="{{ route('admin.reference.products.stages.update', [$product, $stage]) }}" class="space-y-3">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_form" value="{{ $stageForm }}">
                            <div>
                                <span class="lbl">{{ __('reference.fields.stage_name') }} *</span>
                                <div class="grid sm:grid-cols-2 gap-2 mt-1">
                                    @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
                                        <input name="name[{{ $locale }}]" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="200" class="fld mt-0!" @if ($locale === 'ar') required @endif
                                               value="{{ $useOld ? old('name.'.$locale) : $stage->getTranslation('name', $locale, false) }}"
                                               placeholder="{{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}"
                                               aria-label="{{ __('reference.fields.stage_name') }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}">
                                    @endforeach
                                </div>
                                @if ($useOld)@error('name.ar')<p class="fld-error">{{ $message }}</p>@enderror @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <label class="inline-flex items-center gap-2 text-[13px] font-bold cursor-pointer select-none">
                                    <input type="hidden" name="is_conditional" value="0">
                                    <input type="checkbox" name="is_conditional" value="1" class="w-4 h-4 accent-brand" @checked($useOld ? old('is_conditional') : $stage->is_conditional)>
                                    {{ __('reference.fields.conditional') }}
                                </label>
                                <button type="submit" class="btn-primary ms-auto"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('admin.reference.products.stages.destroy', [$product, $stage]) }}" class="flex justify-end -mt-3"
                              onsubmit="return confirm(@js(__('reference.delete_confirm', ['name' => $stage->name])))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
                        </form>

                        {{-- Hazards at this stage --}}
                        <div>
                            <h3 class="font-extrabold text-[13.5px] mb-2"><i class="fa-solid fa-triangle-exclamation text-brand-deep"></i> {{ __('reference.stages.stage_hazards') }}</h3>
                            <div class="rounded-xl border border-black/10 divide-y divide-black/5">
                                @forelse ($stage->hazards as $stageHazard)
                                    @php($hazardForm = $stageForm.'-hazard-'.$stageHazard->id)
                                    <details class="group/hazard" @if (str_starts_with((string) $openForm, $hazardForm)) open @endif>
                                        <summary class="flex flex-wrap items-center gap-2 px-3 py-2.5 cursor-pointer text-[13px] list-none">
                                            <span class="font-mono text-[12px] font-bold" dir="ltr">{{ $stageHazard->generalHazard->code }}</span>
                                            <span class="font-bold flex-1 min-w-0">{{ $stageHazard->generalHazard->name }}</span>
                                            @if ($stageHazard->score())<span class="font-mono text-[12px] text-ink/60">S×L = {{ $stageHazard->score() }}</span>@endif
                                            @if ($stageHazard->plan_class)<span class="pill {{ $stageHazard->plan_class->badgeClasses() }}">{{ $stageHazard->plan_class->label() }}</span>@endif
                                            @if ($stageHazard->ccp_candidate)<span class="pill bg-rose-soft text-rose-deep"><i class="fa-solid fa-star text-[9px]"></i> CCP?</span>@endif
                                            @if ($stageHazard->criticalLimits->isNotEmpty())<span class="pill bg-white border border-black/10 text-ink/60"><i class="fa-solid fa-temperature-half text-[10px]"></i> {{ trans_choice('reference.limits.count', $stageHazard->criticalLimits->count(), ['count' => $stageHazard->criticalLimits->count()]) }}</span>@endif
                                        </summary>
                                        <div class="px-3 pb-3">
                                            @if ($stageHazard->control_measure)<p class="text-[12.5px] text-ink/70 mb-3">{{ $stageHazard->control_measure }}</p>@endif
                                            <form method="POST" action="{{ route('admin.reference.products.stages.hazards.update', [$product, $stage, $stageHazard]) }}">
                                                @csrf
                                                @method('PUT')
                                                @include('admin.reference.products.partials.stage-hazard-fields', ['formKey' => $hazardForm])
                                                <div class="flex justify-end mt-3">
                                                    <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
                                                </div>
                                            </form>
                                            <form method="POST" action="{{ route('admin.reference.products.stages.hazards.destroy', [$product, $stage, $stageHazard]) }}" class="flex justify-end mt-2"
                                                  onsubmit="return confirm(@js(__('reference.delete_confirm', ['name' => $stageHazard->generalHazard->code])))">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
                                            </form>

                                            {{-- Critical limits of this hazard at this stage --}}
                                            <div class="mt-3 rounded-xl bg-canvas/60 p-3">
                                                <h4 class="font-extrabold text-[13px]"><i class="fa-solid fa-temperature-half text-brand-deep"></i> {{ __('reference.limits.title') }}</h4>
                                                <p class="text-[11.5px] text-ink/55 mb-2">{{ __('reference.limits.intro') }}</p>
                                                <div class="space-y-2">
                                                    @forelse ($stageHazard->criticalLimits as $limit)
                                                        @php($limitForm = $hazardForm.'-limit-'.$limit->id)
                                                        <details class="rounded-lg bg-white border border-black/10" @if ($openForm === $limitForm) open @endif>
                                                            <summary class="flex flex-wrap items-center gap-2 px-3 py-2 cursor-pointer text-[12.5px] list-none">
                                                                <span class="font-mono text-[11px] font-bold text-ink/60" dir="ltr">{{ $limit->code }}</span>
                                                                @if ($limit->option_label)<span class="font-bold">{{ $limit->option_label }}</span>@endif
                                                                <span @class(['font-mono font-bold' => $limit->hasValue(), 'text-ink/45' => ! $limit->hasValue()]) dir="auto">{{ $limit->hasValue() ? $limit->summary() : __('reference.limits.no_value') }}</span>
                                                                @if ($limit->is_default)<span class="pill bg-emerald-soft text-emerald-deep">{{ __('reference.limits.default') }}</span>@endif
                                                                @if ($limit->control_class)<span class="ms-auto pill {{ $limit->control_class->badgeClasses() }}">{{ $limit->control_class->value }}</span>@endif
                                                            </summary>
                                                            <div class="px-3 pb-3">
                                                                <form method="POST" action="{{ route('admin.reference.products.stages.hazards.limits.update', [$product, $stage, $stageHazard, $limit]) }}">
                                                                    @csrf
                                                                    @method('PUT')
                                                                    @include('admin.reference.products.partials.limit-fields', ['formKey' => $limitForm])
                                                                    <div class="flex justify-end mt-3"><button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button></div>
                                                                </form>
                                                                <form method="POST" action="{{ route('admin.reference.products.stages.hazards.limits.destroy', [$product, $stage, $stageHazard, $limit]) }}" class="flex justify-end mt-2"
                                                                      onsubmit="return confirm(@js(__('reference.delete_confirm', ['name' => $limit->code])))">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
                                                                </form>
                                                            </div>
                                                        </details>
                                                    @empty
                                                        <p class="text-[12px] text-ink/50">{{ __('reference.limits.empty') }}</p>
                                                    @endforelse
                                                </div>
                                                @php($newLimitForm = $hazardForm.'-limit-new')
                                                <details class="mt-2" @if ($openForm === $newLimitForm) open @endif>
                                                    <summary class="cursor-pointer text-[12.5px] font-extrabold text-brand-deep list-none"><i class="fa-solid fa-plus"></i> {{ __('reference.limits.add') }}</summary>
                                                    <form method="POST" action="{{ route('admin.reference.products.stages.hazards.limits.store', [$product, $stage, $stageHazard]) }}" class="mt-2 rounded-lg bg-white border border-black/10 p-3">
                                                        @csrf
                                                        @include('admin.reference.products.partials.limit-fields', ['limit' => new StageCriticalLimit(['control_class' => $stageHazard->plan_class, 'is_default' => $stageHazard->criticalLimits->isEmpty()]), 'formKey' => $newLimitForm])
                                                        <div class="flex justify-end mt-3"><button type="submit" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.limits.add') }}</button></div>
                                                    </form>
                                                </details>
                                            </div>
                                        </div>
                                    </details>
                                @empty
                                    <p class="px-3 py-4 text-center text-[12.5px] text-ink/55">{{ __('reference.stages.no_stage_hazards') }}</p>
                                @endforelse
                            </div>

                            @php($newHazardForm = $stageForm.'-hazard-new')
                            <details class="mt-3 rounded-xl border-2 border-dashed border-brand/40" @if ($openForm === $newHazardForm) open @endif>
                                <summary class="px-3 py-2.5 cursor-pointer text-[13px] font-extrabold text-brand-deep list-none"><i class="fa-solid fa-plus"></i> {{ __('reference.stages.add_hazard') }}</summary>
                                <form method="POST" action="{{ route('admin.reference.products.stages.hazards.store', [$product, $stage]) }}" class="px-3 pb-3">
                                    @csrf
                                    @include('admin.reference.products.partials.stage-hazard-fields', ['stageHazard' => new StageHazard, 'formKey' => $newHazardForm])
                                    <div class="flex justify-end mt-3">
                                        <button type="submit" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.stages.add_hazard') }}</button>
                                    </div>
                                </form>
                            </details>
                        </div>
                    </div>
                </details>
            @endforeach

            {{-- Add a stage --}}
            @php($useOld = $openForm === 'stage-new')
            <form method="POST" action="{{ route('admin.reference.products.stages.store', $product) }}" class="card p-4 space-y-3 border-2 border-dashed border-brand/40">
                @csrf
                <input type="hidden" name="_form" value="stage-new">
                <h3 class="font-extrabold text-brand-deep"><i class="fa-solid fa-plus"></i> {{ __('reference.stages.add_stage') }}</h3>
                <div>
                    <span class="lbl">{{ __('reference.fields.stage_name') }} *</span>
                    <div class="grid sm:grid-cols-2 gap-2 mt-1">
                        @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
                            <input name="name[{{ $locale }}]" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="200" class="fld mt-0!" @if ($locale === 'ar') required @endif
                                   value="{{ $useOld ? old('name.'.$locale) : '' }}"
                                   placeholder="{{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}"
                                   aria-label="{{ __('reference.fields.stage_name') }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}">
                        @endforeach
                    </div>
                    @if ($useOld)@error('name.ar')<p class="fld-error">{{ $message }}</p>@enderror @endif
                </div>
                <div class="grid sm:grid-cols-2 gap-3 items-end">
                    <label class="block">
                        <span class="lbl">{{ __('reference.stages.insert_after') }}</span>
                        <select name="after_stage_id" class="fld">
                            <option value="">{{ __('reference.stages.at_start') }}</option>
                            @foreach ($stages as $stage)
                                <option value="{{ $stage->id }}" @selected($loop->last)>{{ $stage->sequence }}. {{ $stage->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="inline-flex items-center gap-2 text-[13px] font-bold cursor-pointer select-none pb-2">
                        <input type="hidden" name="is_conditional" value="0">
                        <input type="checkbox" name="is_conditional" value="1" class="w-4 h-4 accent-brand" @checked($useOld && old('is_conditional'))>
                        {{ __('reference.fields.conditional') }}
                    </label>
                </div>
                <input type="hidden" name="position" value="start">
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.stages.add_stage') }}</button>
                </div>
            </form>
        </section>
    </div>
</x-layouts.admin>
