{{--
    The HACCP plan as one table: a row per hazard at a stage (S, L, S×L, class, control measure, critical
    limit, monitoring) with an edit dialog that saves the hazard and its default limit together.
    Expects $product with stages.hazards.generalHazard and stages.hazards.criticalLimits loaded.
--}}
@php
    use App\Enums\StageHazardClass;
    use App\Models\StageCriticalLimit;

    $defaultLimit = fn ($stageHazard): ?StageCriticalLimit => $stageHazard->criticalLimits->firstWhere('is_default', true) ?? $stageHazard->criticalLimits->first();
    $number = fn (?float $value): ?string => $value === null ? null : rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');

    $rows = [];
    foreach ($product->stages as $stage) {
        foreach ($stage->hazards as $stageHazard) {
            $limit = $defaultLimit($stageHazard);
            $rows[$stageHazard->id] = [
                'id' => $stageHazard->id,
                'stage' => $stage->sequence.'. '.$stage->name,
                'hazard' => $stageHazard->generalHazard->code.' · '.$stageHazard->generalHazard->name,
                'severity' => $stageHazard->severity,
                'likelihood' => $stageHazard->likelihood,
                'plan_class' => $stageHazard->plan_class?->value ?? '',
                'control_measure' => ['ar' => $stageHazard->getTranslation('control_measure', 'ar', false), 'en' => $stageHazard->getTranslation('control_measure', 'en', false)],
                'limit' => [
                    'code' => $limit?->code,
                    'operator' => $limit?->operator ?? '',
                    'target_value' => $number($limit?->target_value),
                    'value2' => $number($limit?->value2),
                    'unit' => $limit?->unit ?? '',
                    'time_operator' => $limit?->time_operator ?? '',
                    'time_value' => $number($limit?->time_value),
                    'time_unit' => $limit?->time_unit ?? '',
                    'limit_text' => ['ar' => $limit?->getTranslation('limit_text', 'ar', false) ?? '', 'en' => $limit?->getTranslation('limit_text', 'en', false) ?? ''],
                    'monitoring' => ['ar' => $limit?->getTranslation('monitoring', 'ar', false) ?? '', 'en' => $limit?->getTranslation('monitoring', 'en', false) ?? ''],
                ],
            ];
        }
    }

    // After a failed save, reopen the dialog with what was typed.
    $reopen = old('_row') !== null && isset($rows[(int) old('_row')]) ? [...$rows[(int) old('_row')], ...collect(old())->only(['severity', 'likelihood', 'plan_class', 'control_measure', 'limit'])->all()] : null;
    $action = route('admin.reference.products.plan-rows.update', [$product, '__ROW__']);
@endphp

<section class="card" x-data="{
    rows: @js($rows),
    row: @js($reopen),
    open(id) { this.row = JSON.parse(JSON.stringify(this.rows[id])); },
    score() { return this.row && this.row.severity && this.row.likelihood ? this.row.severity * this.row.likelihood : '—'; },
    riskMap: @js((object) $riskClasses['map']),
    riskOptions: @js($riskClasses['options']),
    autoClass() { const score = this.score(); return typeof score === 'number' ? (this.riskMap[score] ?? null) : null; },
}">
    <div class="p-5 border-b border-black/5">
        <h2 class="font-extrabold"><i class="fa-solid fa-table-list text-brand-deep"></i> {{ __('reference.plan.title') }}</h2>
        <p class="text-[12.5px] text-ink/60 mt-1">{{ __('reference.plan.intro') }}</p>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-[12.5px]">
            <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                <th class="px-3 py-2 text-start w-44">{{ __('reference.plan.stage') }}</th>
                <th class="px-3 py-2 text-start">{{ __('reference.fields.hazard') }}</th>
                <th class="px-2 py-2 text-center">S</th>
                <th class="px-2 py-2 text-center">L</th>
                <th class="px-2 py-2 text-center">S×L</th>
                <th class="px-2 py-2 text-center">{{ __('reference.fields.plan_class') }}</th>
                <th class="px-3 py-2 text-start">{{ __('reference.fields.control_measure') }}</th>
                <th class="px-3 py-2 text-start">{{ __('reference.plan.limit') }}</th>
                <th class="px-3 py-2 text-start">{{ __('reference.plan.monitoring') }}</th>
                <th class="px-2 py-2"></th>
            </tr></thead>
            <tbody>
                @foreach ($product->stages as $stage)
                    @php($count = max(1, $stage->hazards->count()))
                    @forelse ($stage->hazards as $stageHazard)
                        @php($limit = $defaultLimit($stageHazard))
                        <tr id="row-{{ $stageHazard->id }}" @class(['align-top scroll-mt-24', 'border-t-2 border-black/10' => $loop->first, 'border-t border-black/5' => ! $loop->first])>
                            @if ($loop->first)
                                <td rowspan="{{ $count }}" id="stage-{{ $stage->id }}" class="px-3 py-2.5 bg-canvas/40 scroll-mt-24">
                                    <span class="inline-flex w-7 h-7 rounded-lg bg-ink text-white items-center justify-center font-mono font-extrabold text-[12px]">{{ $stage->sequence }}</span>
                                    <span class="block font-extrabold mt-1.5 leading-snug">{{ $stage->name }}</span>
                                    @if ($stage->is_conditional)<span class="pill bg-white text-ink/60 text-[10px] mt-1">{{ __('reference.stages.conditional') }}</span>@endif
                                </td>
                            @endif
                            <td class="px-3 py-2.5">
                                <span class="font-mono text-[10.5px] font-bold text-ink/50" dir="ltr">{{ $stageHazard->generalHazard->code }}</span>
                                <span class="block font-bold leading-snug">{{ $stageHazard->generalHazard->name }}</span>
                            </td>
                            <td class="px-2 py-2.5 text-center font-mono">{{ $stageHazard->severity ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center font-mono">{{ $stageHazard->likelihood ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center font-mono font-extrabold">{{ $stageHazard->score() ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center">@if ($stageHazard->plan_class)<span class="pill {{ $stageHazard->plan_class->badgeClasses() }}">{{ $stageHazard->plan_class->value }}</span>@endif</td>
                            <td class="px-3 py-2.5 text-ink/75 leading-relaxed">{{ $stageHazard->control_measure }}</td>
                            <td class="px-3 py-2.5">
                                @if ($limit)
                                    <span @class(['font-mono font-bold' => $limit->hasValue(), 'text-ink/45' => ! $limit->hasValue()]) dir="auto">{{ $limit->hasValue() ? $limit->summary() : __('reference.limits.no_value') }}</span>
                                    @if ($stageHazard->criticalLimits->count() > 1)<span class="block text-[11px] text-ink/50 mt-0.5">{{ __('reference.plan.alternatives', ['count' => $stageHazard->criticalLimits->count() - 1]) }}</span>@endif
                                @else<span class="text-ink/35">{{ __('reference.plan.no_limit') }}</span>@endif
                            </td>
                            <td class="px-3 py-2.5 text-ink/70 leading-relaxed">{{ $limit?->monitoring ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-end">
                                <button type="button" @click="open({{ $stageHazard->id }})" class="btn-ghost px-2.5!" title="{{ __('reference.plan.edit') }}" aria-label="{{ __('reference.plan.edit') }}: {{ $stage->name }} — {{ $stageHazard->generalHazard->code }}"><i class="fa-solid fa-pen"></i></button>
                            </td>
                        </tr>
                    @empty
                        <tr class="border-t-2 border-black/10">
                            <td class="px-3 py-2.5 bg-canvas/40" id="stage-{{ $stage->id }}">
                                <span class="inline-flex w-7 h-7 rounded-lg bg-ink text-white items-center justify-center font-mono font-extrabold text-[12px]">{{ $stage->sequence }}</span>
                                <span class="block font-extrabold mt-1.5">{{ $stage->name }}</span>
                            </td>
                            <td colspan="9" class="px-3 py-2.5 text-ink/40">{{ __('reference.plan.no_hazards') }}</td>
                        </tr>
                    @endforelse
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Edit dialog: the hazard and its default critical limit, saved together --}}
    <div x-show="row" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/40" @keydown.escape.window="row = null" role="dialog" aria-modal="true" aria-labelledby="plan-row-title">
        <form x-show="row" method="POST" :action="row ? @js($action).replace('__ROW__', row.id) : ''" @click.outside="row = null"
              class="bg-white rounded-2xl shadow-card w-full max-w-2xl max-h-[90vh] overflow-y-auto p-5 space-y-4">
            @csrf
            @method('PUT')
            <template x-if="row">
                <div class="space-y-4">
                    <input type="hidden" name="_row" :value="row.id">
                    <div class="flex items-start gap-2">
                        <div class="min-w-0">
                            <h3 id="plan-row-title" class="font-extrabold text-lg">{{ __('reference.plan.edit_title') }}</h3>
                            <p class="text-[12.5px] text-ink/60 mt-0.5"><span class="font-bold" x-text="row.stage"></span> · <span x-text="row.hazard"></span></p>
                        </div>
                        <button type="button" @click="row = null" class="ms-auto btn-ghost px-2.5!" aria-label="{{ __('common.close') }}"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                    @if ($reopen && $errors->any())
                        <div class="rounded-lg bg-rose-soft text-rose-deep text-[12.5px] px-3 py-2">
                            <p class="font-bold">{{ __('reference.plan.errors') }}</p>
                            <ul class="list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif

                    {{-- Hazard --}}
                    <fieldset class="space-y-3">
                        <legend class="font-extrabold text-[13px] mb-1"><i class="fa-solid fa-triangle-exclamation text-brand-deep"></i> {{ __('reference.plan.hazard_section') }}</legend>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <label class="block"><span class="lbl">{{ __('reference.fields.severity') }}</span><input type="number" min="1" max="5" name="severity" x-model="row.severity" class="fld font-mono" dir="ltr"></label>
                            <label class="block"><span class="lbl">{{ __('reference.fields.likelihood') }}</span><input type="number" min="1" max="5" name="likelihood" x-model="row.likelihood" class="fld font-mono" dir="ltr"></label>
                            <div class="block"><span class="lbl">S×L</span><p class="fld font-mono font-extrabold bg-canvas/60 text-center" dir="ltr" x-text="score()" aria-live="polite"></p></div>
                            <div class="block"><span class="lbl">{{ __('reference.fields.plan_class') }}</span>
                                {{-- Classified from S×L by the bands when one covers the score (saved server-side), else by hand --}}
                                <template x-if="autoClass() !== null">
                                    <p class="fld bg-canvas/60 text-center" aria-live="polite"><span class="pill" :class="riskOptions[autoClass()].style" x-text="riskOptions[autoClass()].label"></span></p>
                                </template>
                                <template x-if="autoClass() === null">
                                    <select name="plan_class" x-model="row.plan_class" class="fld" aria-label="{{ __('reference.fields.plan_class') }}"><option value="">—</option>@foreach (StageHazardClass::cases() as $class)<option value="{{ $class->value }}">{{ $class->label() }}</option>@endforeach</select>
                                </template>
                            </div>
                        </div>
                        <p class="text-[11.5px] text-ink/55" x-show="autoClass() !== null">
                            <i class="fa-solid fa-wand-magic-sparkles text-brand-deep"></i> {{ __('reference.risk_classes.auto_hint') }}
                            <a href="{{ route('admin.reference.risk-classes.index') }}" class="text-brand-deep hover:underline font-bold">{{ __('reference.risk_classes.rules_link') }}</a>
                        </p>
                        <p class="text-[11.5px] text-amber-deep" x-show="autoClass() === null && typeof score() === 'number' && Object.keys(riskMap).length > 0">
                            <i class="fa-solid fa-circle-exclamation"></i> {{ __('reference.risk_classes.manual_hint') }}
                        </p>
                        <div>
                            <span class="lbl">{{ __('reference.fields.control_measure') }}</span>
                            <div class="grid sm:grid-cols-2 gap-2 mt-1">
                                <textarea name="control_measure[ar]" x-model="row.control_measure.ar" rows="2" class="fld mt-0! text-[13px]" lang="ar" placeholder="{{ __('library.common.arabic') }}"></textarea>
                                <textarea name="control_measure[en]" x-model="row.control_measure.en" rows="2" class="fld mt-0! text-[13px]" dir="ltr" lang="en" placeholder="{{ __('library.common.english') }}"></textarea>
                            </div>
                        </div>
                    </fieldset>

                    {{-- Critical limit --}}
                    <fieldset class="space-y-3 rounded-xl bg-canvas/60 p-3">
                        <legend class="font-extrabold text-[13px]"><i class="fa-solid fa-temperature-half text-brand-deep"></i> {{ __('reference.plan.limit_section') }} <span class="font-mono text-[11px] text-ink/45" dir="ltr" x-text="row.limit.code || ''"></span></legend>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
                            <label class="block"><span class="lbl">{{ __('reference.limits.fields.operator') }}</span>
                                <select name="limit[operator]" x-model="row.limit.operator" class="fld">
                                    <option value="">{{ __('reference.limits.operators.none') }}</option>
                                    @foreach (StageCriticalLimit::OPERATORS as $operator)<option value="{{ $operator }}">{{ __('reference.limits.operators.'.$operator) }}</option>@endforeach
                                </select>
                            </label>
                            <label class="block" x-show="['>=', '<=', 'range'].includes(row.limit.operator)"><span class="lbl">{{ __('reference.limits.fields.target_value') }}</span><input type="number" step="any" name="limit[target_value]" x-model="row.limit.target_value" class="fld font-mono" dir="ltr"></label>
                            <label class="block" x-show="row.limit.operator === 'range'"><span class="lbl">{{ __('reference.limits.fields.value2') }}</span><input type="number" step="any" name="limit[value2]" x-model="row.limit.value2" class="fld font-mono" dir="ltr"></label>
                            <label class="block" x-show="['>=', '<=', 'range'].includes(row.limit.operator)"><span class="lbl">{{ __('reference.limits.fields.unit') }}</span><input name="limit[unit]" x-model="row.limit.unit" maxlength="32" class="fld font-mono" dir="ltr" placeholder="°C"></label>
                        </div>
                        <div class="grid grid-cols-3 gap-3 items-end">
                            <label class="block"><span class="lbl">{{ __('reference.limits.fields.time_operator') }}</span>
                                <select name="limit[time_operator]" x-model="row.limit.time_operator" class="fld"><option value="">—</option><option value=">=">≥</option><option value="<=">≤</option><option value="<">&lt;</option><option value=">">&gt;</option></select>
                            </label>
                            <label class="block" x-show="row.limit.time_operator"><span class="lbl">{{ __('reference.limits.fields.time_value') }}</span><input type="number" step="any" min="0" name="limit[time_value]" x-model="row.limit.time_value" class="fld font-mono" dir="ltr"></label>
                            <label class="block" x-show="row.limit.time_operator"><span class="lbl">{{ __('reference.limits.fields.time_unit') }}</span><input name="limit[time_unit]" x-model="row.limit.time_unit" maxlength="16" class="fld font-mono" dir="ltr" placeholder="s"></label>
                        </div>
                        @foreach (['limit_text', 'monitoring'] as $field)
                            <div>
                                <span class="lbl">{{ __('reference.limits.fields.'.$field) }}</span>
                                <div class="grid sm:grid-cols-2 gap-2 mt-1">
                                    <input name="limit[{{ $field }}][ar]" x-model="row.limit.{{ $field }}.ar" maxlength="1000" class="fld mt-0! text-[13px]" lang="ar" placeholder="{{ __('library.common.arabic') }}">
                                    <input name="limit[{{ $field }}][en]" x-model="row.limit.{{ $field }}.en" maxlength="1000" class="fld mt-0! text-[13px]" dir="ltr" lang="en" placeholder="{{ __('library.common.english') }}">
                                </div>
                            </div>
                        @endforeach
                        <p class="text-[11.5px] text-ink/55">{{ __('reference.plan.limit_hint') }} <a href="#stages" @click="row = null" class="font-bold text-brand-deep hover:underline">{{ __('reference.plan.stages_link') }}</a></p>
                    </fieldset>

                    <div class="flex justify-end gap-2">
                        <button type="button" @click="row = null" class="btn-ghost">{{ __('library.common.cancel') }}</button>
                        <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
                    </div>
                </div>
            </template>
        </form>
    </div>
</section>
