@php
    use App\Enums\StageHazardClass;
    use App\Services\Haccp\PlanSlice;

    $openForm = (string) old('_form');
    $summary = $plan->summary();
    $stages = $plan->stages();
@endphp

<x-layouts.portal :title="$product->code.' · '.$product->name">
    <div id="plan-top" class="space-y-4 scroll-mt-4">
        {{-- [data-live] regions are re-read after an AJAX save (window.refreshLiveRegions in resources/js/app.js). --}}
        <div data-live="plan-state" class="space-y-4">
        {{-- Header: product, document number, copy state --}}
        <div class="card p-4 flex flex-wrap items-center gap-3">
            <a href="{{ route('portal.product-plans.index') }}" class="w-9 h-9 rounded-lg border border-black/10 text-ink/60 hover:bg-canvas flex items-center justify-center" aria-label="{{ __('product_plans.back') }}">
                <i class="fa-solid fa-arrow-right ltr:rotate-180"></i>
            </a>
            <div class="min-w-0">
                <p class="font-mono text-[11px] font-bold tracking-[.12em] text-teal-deep" dir="ltr">{{ __('product_plans.show.eyebrow') }} · {{ $product->code }} · {{ $document }}</p>
                <h1 class="font-extrabold text-xl">{{ $product->name }}</h1>
                @if ($product->getTranslation('name', 'en', false) && app()->getLocale() !== 'en')
                    <p class="text-[12px] text-ink/55" dir="ltr">{{ $product->getTranslation('name', 'en', false) }}</p>
                @endif
            </div>
            <div class="ms-auto flex flex-wrap items-center gap-2">
                @if ($copy)
                    <span class="pill bg-brand-soft text-brand-deep" title="{{ __('product_plans.show.last_edit', ['date' => $copy->updated_at?->format('Y-m-d H:i'), 'name' => $copy->editor?->name ?? '—']) }}">
                        <i class="fa-solid fa-code-branch text-[10px]"></i> {{ __('product_plans.show.branch_copy', ['branch' => $branch->name]) }}
                    </span>
                @else
                    <span class="pill bg-teal-soft text-teal-deep"><i class="fa-solid fa-shield-heart text-[10px]"></i> {{ __('product_plans.show.safora_plan') }}</span>
                @endif
                <a href="{{ route('portal.product-plans.document', $product->code) }}" class="btn-dark"><i class="fa-solid fa-table-cells text-[10px]"></i> {{ __('product_plans.document.open') }}</a>
                @if ($copy && $canEdit)
                    <form method="POST" action="{{ route('portal.product-plans.restore', $product->code) }}" onsubmit="return confirm(@js(__('product_plans.show.restore_confirm', ['branch' => $branch->name, 'code' => $product->code])))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-ghost"><i class="fa-solid fa-rotate-left"></i> {{ __('product_plans.show.restore') }}</button>
                    </form>
                @endif
            </div>
        </div>

        {{-- Copy state: all branches (read-only) · SAFORA plan · branch copy · updated by SAFORA after copying --}}
        @if (! $branch)
            <p class="rounded-xl bg-teal-soft px-4 py-2.5 text-[12.5px] font-bold text-teal-deep"><i class="fa-solid fa-layer-group"></i> {{ __('product_plans.show.all_branches_note') }}</p>
        @elseif (! $copy)
            <p class="card px-4 py-2.5 text-[12.5px] text-ink/70"><i class="fa-solid fa-circle-info text-teal-deep"></i> {{ __('product_plans.show.safora_note') }}
                @if ($canEdit) {{ __('product_plans.show.safora_note_edit', ['branch' => $branch->name]) }} @endif</p>
        @else
            <p class="card px-4 py-2.5 text-[12.5px] text-ink/70"><i class="fa-solid fa-code-branch text-brand-deep"></i> {{ __('product_plans.show.copy_note', ['branch' => $branch->name]) }}</p>
        @endif
        @if ($outdated)
            <div class="rounded-xl bg-amber-soft border border-amber/30 px-4 py-2.5 text-[12.5px] font-bold text-amber-deep flex flex-wrap items-center gap-2">
                <i class="fa-solid fa-bell"></i> {{ __('product_plans.show.outdated') }}
                @if ($canEdit)
                    <form method="POST" action="{{ route('portal.product-plans.restore', $product->code) }}" class="ms-auto" onsubmit="return confirm(@js(__('product_plans.show.restore_confirm', ['branch' => $branch->name, 'code' => $product->code])))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-white border border-amber/40 text-[11.5px]">{{ __('product_plans.show.restore_updated') }}</button>
                    </form>
                @endif
            </div>
        @endif
        @if ($branch && ! $canEdit)
            <p class="text-[12px] text-ink/55 px-1"><i class="fa-solid fa-lock text-[10px]"></i> {{ __('product_plans.show.read_only') }}</p>
        @endif
        </div>

        {{-- Product details --}}
        <section class="card p-5 grid sm:grid-cols-2 lg:grid-cols-4 gap-4 text-[13px]">
            <div><span class="lbl">{{ __('reference.fields.sector') }}</span><p class="font-bold mt-1">{{ $product->sector?->name }} <span class="font-mono text-[11px] text-ink/45" dir="ltr">{{ $product->sector?->key }}</span></p></div>
            <div><span class="lbl">{{ __('reference.fields.storage_type') }}</span><p class="mt-1">@if ($product->storageType)<span class="pill bg-teal-soft text-teal-deep">{{ $product->storageType->name }}</span>@else<span class="text-ink/40">—</span>@endif</p></div>
            <div><span class="lbl">{{ __('reference.fields.batch_code') }}</span><p class="font-mono font-bold mt-1" dir="ltr">{{ $product->batch_code ?? '—' }}</p></div>
            <div><span class="lbl">{{ __('product_plans.show.document') }}</span><p class="font-mono font-bold mt-1" dir="ltr">{{ $document }}</p></div>
            <div class="sm:col-span-2"><span class="lbl">{{ __('reference.fields.activity') }}</span><p class="mt-1 text-ink/75">{{ $product->activity ?: '—' }}</p></div>
            <div class="sm:col-span-2"><span class="lbl">{{ __('reference.fields.recall_example') }}</span><p class="mt-1 text-ink/75">{{ $product->recall_example ?: '—' }}</p></div>
        </section>

        {{-- Plan summary --}}
        <section class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ([
                ['stages', 'fa-list-ol', 'bg-brand-soft text-brand-deep'],
                ['hazards', 'fa-triangle-exclamation', 'bg-canvas text-ink/70'],
                ['ccp', 'fa-crosshairs', 'bg-rose-soft text-rose-deep'],
                ['oprp', 'fa-shield-halved', 'bg-amber-soft text-amber-deep'],
            ] as [$key, $icon, $tone])
                <div class="card p-4 flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl flex items-center justify-center {{ $tone }}"><i class="fa-solid {{ $icon }}"></i></span>
                    <span><span class="block font-mono font-extrabold text-xl leading-none">{{ $summary[$key] }}</span><span class="text-[12px] text-ink/55">{{ __('reference.products.summary.'.$key) }}</span></span>
                </div>
            @endforeach
        </section>

        {{-- The plan as one table, a row per hazard at a stage (✏️ edits the branch copy) --}}
        <div data-live="plan-table">
            @include('portal.product-plans.partials.plan-table')
        </div>

        <div class="grid gap-5 items-start xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
            {{-- Flow diagram from the stages --}}
            <section class="card p-5 xl:sticky xl:top-20">
                <div class="flex items-center gap-2">
                    <h2 class="font-extrabold"><i class="fa-solid fa-diagram-project text-brand-deep"></i> {{ __('reference.products.flow') }}</h2>
                    @if ($canEdit)<a href="#stages" class="ms-auto text-[12px] font-bold text-ink/55 hover:text-brand-deep"><i class="fa-solid fa-pen"></i> {{ __('reference.stages.title') }}</a>@endif
                </div>
                <p class="text-[12.5px] text-ink/60 mt-1 mb-4">{{ __('reference.products.flow_intro') }}</p>
                <div data-live="flow-diagram">
                    @include('portal.product-plans.partials.flow-diagram')
                </div>
            </section>

            {{-- Stages with their hazards and critical-limit alternatives --}}
            <section id="stages" class="space-y-3 scroll-mt-24">
                <div class="px-1">
                    <h2 class="font-extrabold"><i class="fa-solid fa-list-ol text-brand-deep"></i> {{ __('reference.stages.title') }}
                        <span class="text-ink/50 text-[12.5px]">· {{ trans_choice('reference.stages.count', count($stages), ['count' => count($stages)]) }}</span></h2>
                    <p class="text-[12.5px] text-ink/60 mt-1">{{ __('reference.stages.intro') }}</p>
                </div>

                @foreach ($stages as $stage)
                    @php($stageForm = 'stage-'.$stage['code'])
                    @php($stageName = PlanSlice::text($stage['name']))
                    <details id="stage-{{ $stage['code'] }}" class="card group scroll-mt-24" @if (str_starts_with($openForm, $stageForm)) open @endif>
                        <summary class="flex items-center gap-3 p-4 cursor-pointer list-none" data-live="stage-summary-{{ $stage['code'] }}">
                            <span class="shrink-0 w-9 h-9 rounded-xl bg-ink text-white flex items-center justify-center font-mono font-extrabold text-[13px]">{{ $stage['seq'] }}</span>
                            <span class="flex-1 min-w-0">
                                <span class="block font-extrabold leading-snug">{{ $stageName }}</span>
                                <span class="flex flex-wrap items-center gap-1 mt-1 text-[11px]">
                                    <span class="font-mono text-ink/45" dir="ltr">{{ $stage['code'] }}</span>
                                    @if ($stage['cond'])<span class="pill bg-canvas text-ink/60">{{ __('reference.stages.conditional') }}</span>@endif
                                    @foreach ($plan->hazards($stage['code']) as $hazard)
                                        <span class="pill {{ $hazard['cls'] ? StageHazardClass::from($hazard['cls'])->badgeClasses() : 'bg-canvas text-ink/60' }}" title="{{ $hazardName($hazard['hazard']) }}">{{ $hazard['hazard'] }}@if ($hazard['cls']) · {{ $hazard['cls'] }}@endif</span>
                                    @endforeach
                                </span>
                            </span>
                            @if ($canEdit)
                                <span class="shrink-0 flex items-center gap-0.5">
                                    @foreach (['up' => 'fa-arrow-up', 'down' => 'fa-arrow-down'] as $direction => $icon)
                                        <form method="POST" action="{{ route('portal.product-plans.stages.move', [$product->code, $stage['code']]) }}">
                                            @csrf
                                            <input type="hidden" name="direction" value="{{ $direction }}">
                                            <button type="submit" class="w-8 h-8 rounded-lg text-ink/60 hover:bg-canvas disabled:opacity-25"
                                                    @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))
                                                    aria-label="{{ __('library.common.move_'.$direction) }}: {{ $stageName }}"><i class="fa-solid {{ $icon }} text-[12px]"></i></button>
                                        </form>
                                    @endforeach
                                </span>
                            @endif
                            <i class="fa-solid fa-chevron-down text-ink/35 text-[12px] ms-1 transition group-open:rotate-180"></i>
                        </summary>

                        <div class="border-t border-black/5 p-4 space-y-5">
                            @if ($canEdit)
                                @php($useOld = $openForm === $stageForm)
                                {{-- Saved over AJAX (liveForm): the stage name updates in the table, diagram and header without a reload. --}}
                                <form method="POST" action="{{ route('portal.product-plans.stages.update', [$product->code, $stage['code']]) }}" class="space-y-3"
                                      x-data="liveForm({ failed: @js(__('product_plans.stages.save_failed')) })" @submit.prevent="submit()">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="_form" value="{{ $stageForm }}">
                                    <div>
                                        <span class="lbl">{{ __('reference.fields.stage_name') }} *</span>
                                        <div class="grid sm:grid-cols-2 gap-2 mt-1">
                                            @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
                                                <input name="name[{{ $locale }}]" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="200" class="fld mt-0!" @if ($locale === 'ar') required @endif
                                                       value="{{ $useOld ? old('name.'.$locale) : ($stage['name'][$locale] ?? '') }}"
                                                       placeholder="{{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}"
                                                       aria-label="{{ __('reference.fields.stage_name') }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}">
                                            @endforeach
                                        </div>
                                        @if ($useOld)@error('name.ar')<p class="fld-error">{{ $message }}</p>@enderror @endif
                                        <p x-show="error('name.ar') || error('name.en')" x-cloak class="fld-error" x-text="error('name.ar') || error('name.en')"></p>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <label class="inline-flex items-center gap-2 text-[13px] font-bold cursor-pointer select-none">
                                            <input type="hidden" name="is_conditional" value="0">
                                            <input type="checkbox" name="is_conditional" value="1" class="w-4 h-4 accent-brand" @checked($useOld ? old('is_conditional') : $stage['cond'])>
                                            {{ __('reference.fields.conditional') }}
                                        </label>
                                        <span x-show="message" x-cloak role="status" class="ms-auto text-[12px] font-bold" :class="ok ? 'text-emerald-deep' : 'text-rose-deep'">
                                            <i class="fa-solid" :class="ok ? 'fa-circle-check' : 'fa-circle-exclamation'"></i> <span x-text="message"></span>
                                        </span>
                                        <button type="submit" class="btn-primary ms-auto" :disabled="saving" :aria-busy="saving.toString()">
                                            <i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> {{ __('product_plans.stages.save') }}
                                        </button>
                                    </div>
                                </form>
                                <form method="POST" action="{{ route('portal.product-plans.stages.destroy', [$product->code, $stage['code']]) }}" class="flex justify-end -mt-3"
                                      onsubmit="return confirm(@js(__('product_plans.stages.delete_confirm', ['name' => $stageName, 'code' => $product->code, 'branch' => $branch->name])))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
                                </form>
                            @endif

                            {{-- Hazards at this stage --}}
                            <div>
                                <h3 class="font-extrabold text-[13.5px] mb-2"><i class="fa-solid fa-triangle-exclamation text-brand-deep"></i> {{ __('reference.stages.stage_hazards') }}</h3>
                                <div class="rounded-xl border border-black/10 divide-y divide-black/5">
                                    @forelse ($plan->hazards($stage['code']) as $hazard)
                                        @php($hazardForm = $stageForm.'-hazard-'.$hazard['hazard'])
                                        @php($limits = $plan->limits($stage['code'], $hazard['hazard']))
                                        @php($score = $hazard['s'] !== null && $hazard['l'] !== null ? $hazard['s'] * $hazard['l'] : null)
                                        <details class="group/hazard" @if (str_starts_with($openForm, $hazardForm)) open @endif>
                                            <summary class="flex flex-wrap items-center gap-2 px-3 py-2.5 cursor-pointer text-[13px] list-none">
                                                <span class="font-mono text-[12px] font-bold" dir="ltr">{{ $hazard['hazard'] }}</span>
                                                <span class="font-bold flex-1 min-w-0">{{ $hazardName($hazard['hazard']) }}</span>
                                                @if ($score)<span class="font-mono text-[12px] text-ink/60">S×L = {{ $score }}</span>@endif
                                                @if ($hazard['cls'])<span class="pill {{ StageHazardClass::from($hazard['cls'])->badgeClasses() }}">{{ $hazard['cls'] }}</span>@endif
                                                @if ($hazard['cand'])<span class="pill bg-rose-soft text-rose-deep"><i class="fa-solid fa-star text-[9px]"></i> CCP?</span>@endif
                                                @if ($limits !== [])<span class="pill bg-white border border-black/10 text-ink/60"><i class="fa-solid fa-temperature-half text-[10px]"></i> {{ trans_choice('reference.limits.count', count($limits), ['count' => count($limits)]) }}</span>@endif
                                            </summary>
                                            <div class="px-3 pb-3">
                                                @if (PlanSlice::text($hazard['measure']))<p class="text-[12.5px] text-ink/70 mb-3">{{ PlanSlice::text($hazard['measure']) }}</p>@endif
                                                @if ($canEdit)
                                                    <form method="POST" action="{{ route('portal.product-plans.hazards.update', [$product->code, $stage['code'], $hazard['hazard']]) }}">
                                                        @csrf
                                                        @method('PUT')
                                                        @include('portal.product-plans.partials.hazard-fields', ['formKey' => $hazardForm])
                                                        <div class="flex justify-end mt-3"><button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button></div>
                                                    </form>
                                                    <form method="POST" action="{{ route('portal.product-plans.hazards.destroy', [$product->code, $stage['code'], $hazard['hazard']]) }}" class="flex justify-end mt-2"
                                                          onsubmit="return confirm(@js(__('product_plans.hazards.delete_confirm', ['name' => $hazard['hazard'], 'branch' => $branch->name])))">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
                                                    </form>
                                                @endif

                                                {{-- Critical limits of this hazard at this stage --}}
                                                <div class="mt-3 rounded-xl bg-canvas/60 p-3">
                                                    <h4 class="font-extrabold text-[13px]"><i class="fa-solid fa-temperature-half text-brand-deep"></i> {{ __('reference.limits.title') }}</h4>
                                                    <p class="text-[11.5px] text-ink/55 mb-2">{{ __('reference.limits.intro') }}</p>
                                                    <div class="space-y-2">
                                                        @forelse ($limits as $limit)
                                                            @php($limitForm = $hazardForm.'-limit-'.$limit['code'])
                                                            <details class="rounded-lg bg-white border border-black/10" @if ($openForm === $limitForm) open @endif>
                                                                <summary class="flex flex-wrap items-center gap-2 px-3 py-2 cursor-pointer text-[12.5px] list-none">
                                                                    <span class="font-mono text-[11px] font-bold text-ink/60" dir="ltr">{{ $limit['code'] }}</span>
                                                                    @if (PlanSlice::text($limit['label']))<span class="font-bold">{{ PlanSlice::text($limit['label']) }}</span>@endif
                                                                    <span @class(['font-mono font-bold' => PlanSlice::hasValue($limit), 'text-ink/45' => ! PlanSlice::hasValue($limit)]) dir="auto">{{ PlanSlice::hasValue($limit) ? PlanSlice::summarize($limit) : __('reference.limits.no_value') }}</span>
                                                                    @if ($limit['def'])<span class="pill bg-emerald-soft text-emerald-deep">{{ __('reference.limits.default') }}</span>@endif
                                                                    @if ($limit['cls'])<span class="ms-auto pill {{ StageHazardClass::from($limit['cls'])->badgeClasses() }}">{{ $limit['cls'] }}</span>@endif
                                                                </summary>
                                                                <div class="px-3 pb-3">
                                                                    @if ($canEdit)
                                                                        <form method="POST" action="{{ route('portal.product-plans.limits.update', [$product->code, $limit['code']]) }}">
                                                                            @csrf
                                                                            @method('PUT')
                                                                            @include('portal.product-plans.partials.limit-fields', ['formKey' => $limitForm])
                                                                            <div class="flex justify-end mt-3"><button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button></div>
                                                                        </form>
                                                                        <form method="POST" action="{{ route('portal.product-plans.limits.destroy', [$product->code, $limit['code']]) }}" class="flex justify-end mt-2"
                                                                              onsubmit="return confirm(@js(__('product_plans.limits.delete_confirm', ['name' => $limit['code']])))">
                                                                            @csrf
                                                                            @method('DELETE')
                                                                            <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
                                                                        </form>
                                                                    @else
                                                                        <dl class="grid sm:grid-cols-2 gap-2 text-[12.5px]">
                                                                            @foreach (['mon' => 'monitoring', 'resp' => 'responsible', 'corr' => 'correction', 'ver' => 'verification'] as $key => $field)
                                                                                @if (PlanSlice::text($limit[$key]))
                                                                                    <div><dt class="lbl">{{ __('reference.limits.fields.'.$field) }}</dt><dd class="text-ink/75">{{ PlanSlice::text($limit[$key]) }}</dd></div>
                                                                                @endif
                                                                            @endforeach
                                                                        </dl>
                                                                    @endif
                                                                </div>
                                                            </details>
                                                        @empty
                                                            <p class="text-[12px] text-ink/50">{{ __('reference.limits.empty') }}</p>
                                                        @endforelse
                                                    </div>
                                                    @if ($canEdit)
                                                        @php($newLimitForm = $hazardForm.'-limit-new')
                                                        <details class="mt-2" @if ($openForm === $newLimitForm) open @endif>
                                                            <summary class="cursor-pointer text-[12.5px] font-extrabold text-brand-deep list-none"><i class="fa-solid fa-plus"></i> {{ __('reference.limits.add') }}</summary>
                                                            <form method="POST" action="{{ route('portal.product-plans.limits.store', [$product->code, $stage['code'], $hazard['hazard']]) }}" class="mt-2 rounded-lg bg-white border border-black/10 p-3">
                                                                @csrf
                                                                @include('portal.product-plans.partials.limit-fields', ['limit' => [...PlanSlice::blankLimit(), 'cls' => $hazard['cls'], 'def' => $limits === []], 'formKey' => $newLimitForm])
                                                                <div class="flex justify-end mt-3"><button type="submit" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.limits.add') }}</button></div>
                                                            </form>
                                                        </details>
                                                    @endif
                                                </div>
                                            </div>
                                        </details>
                                    @empty
                                        <p class="px-3 py-4 text-center text-[12.5px] text-ink/55">{{ __('reference.stages.no_stage_hazards') }}</p>
                                    @endforelse
                                </div>

                                @if ($canEdit)
                                    @php($newHazardForm = $stageForm.'-hazard-new')
                                    <details class="mt-3 rounded-xl border-2 border-dashed border-brand/40" @if ($openForm === $newHazardForm) open @endif>
                                        <summary class="px-3 py-2.5 cursor-pointer text-[13px] font-extrabold text-brand-deep list-none"><i class="fa-solid fa-plus"></i> {{ __('reference.stages.add_hazard') }}</summary>
                                        <form method="POST" action="{{ route('portal.product-plans.hazards.store', [$product->code, $stage['code']]) }}" class="px-3 pb-3">
                                            @csrf
                                            @include('portal.product-plans.partials.hazard-fields', ['hazard' => null, 'formKey' => $newHazardForm])
                                            <div class="flex justify-end mt-3"><button type="submit" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.stages.add_hazard') }}</button></div>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        </div>
                    </details>
                @endforeach

                @if ($stages === [])
                    <p class="card p-8 text-center text-ink/55">{{ __('reference.products.no_stages') }}</p>
                @endif

                @if ($canEdit)
                    {{-- Add a stage --}}
                    @php($useOld = $openForm === 'stage-new')
                    <form method="POST" action="{{ route('portal.product-plans.stages.store', $product->code) }}" class="card p-4 space-y-3 border-2 border-dashed border-brand/40">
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
                                <span class="lbl">{{ __('product_plans.stages.add_after') }}</span>
                                <select name="after" class="fld">
                                    <option value="">{{ __('reference.stages.at_start') }}</option>
                                    @foreach ($stages as $stage)
                                        <option value="{{ $stage['code'] }}" @selected($loop->last)>{{ $stage['seq'] }}. {{ PlanSlice::text($stage['name']) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="inline-flex items-center gap-2 text-[13px] font-bold cursor-pointer select-none pb-2">
                                <input type="hidden" name="is_conditional" value="0">
                                <input type="checkbox" name="is_conditional" value="1" class="w-4 h-4 accent-brand" @checked($useOld && old('is_conditional'))>
                                {{ __('reference.fields.conditional') }}
                            </label>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.stages.add_stage') }}</button>
                        </div>
                    </form>
                @endif
            </section>
        </div>
    </div>

    {{-- After a save the page returns to #stage-…: open that stage card (and follow later in-page links). --}}
    <script>
        (() => {
            const openFromHash = () => {
                const target = location.hash ? document.getElementById(decodeURIComponent(location.hash.slice(1))) : null;
                if (target instanceof HTMLDetailsElement) {
                    target.open = true;
                }
            };
            openFromHash();
            window.addEventListener('hashchange', openFromHash);
        })();
    </script>
</x-layouts.portal>
