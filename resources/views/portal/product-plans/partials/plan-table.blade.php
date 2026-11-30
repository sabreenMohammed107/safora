{{--
    A branch's product plan as one table: a row per hazard at a stage (S, L, S×L, class, control measure,
    default critical limit, monitoring). With $canEdit, ✏️ opens a dialog that saves the hazard and its
    default limit together into the branch's copy. Expects $product, $plan (PlanSlice), $hazardName,
    $riskClasses and $canEdit.
--}}
@php
    use App\Enums\StageHazardClass;
    use App\Models\StageCriticalLimit;
    use App\Services\Haccp\PlanSlice;

    $rows = [];
    foreach ($plan->stages() as $stage) {
        foreach ($plan->hazards($stage['code']) as $hazard) {
            $limit = $plan->defaultLimit($stage['code'], $hazard['hazard']);
            $rows[$stage['code'].'|'.$hazard['hazard']] = [
                'stage' => $stage['code'],
                'hazard' => $hazard['hazard'],
                'stageLabel' => $stage['seq'].'. '.PlanSlice::text($stage['name']),
                'hazardLabel' => $hazard['hazard'].' · '.$hazardName($hazard['hazard']),
                'severity' => $hazard['s'],
                'likelihood' => $hazard['l'],
                'plan_class' => $hazard['cls'] ?? '',
                'control_measure' => ['ar' => $hazard['measure']['ar'] ?? '', 'en' => $hazard['measure']['en'] ?? ''],
                'limit' => [
                    'code' => $limit['code'] ?? null,
                    'operator' => $limit['op'] ?? '',
                    'target_value' => PlanSlice::number($limit['v1'] ?? null),
                    'value2' => PlanSlice::number($limit['v2'] ?? null),
                    'unit' => $limit['unit'] ?? '',
                    'time_operator' => $limit['top'] ?? '',
                    'time_value' => PlanSlice::number($limit['tv'] ?? null),
                    'time_unit' => $limit['tu'] ?? '',
                    'limit_text' => ['ar' => $limit['text']['ar'] ?? '', 'en' => $limit['text']['en'] ?? ''],
                    'monitoring' => ['ar' => $limit['mon']['ar'] ?? '', 'en' => $limit['mon']['en'] ?? ''],
                ],
            ];
        }
    }

    // After a failed save, reopen the dialog with what was typed.
    $reopen = old('_row') !== null && isset($rows[old('_row')])
        ? [...$rows[old('_row')], ...collect(old())->only(['severity', 'likelihood', 'plan_class', 'control_measure', 'limit'])->all()]
        : null;
    $action = route('portal.product-plans.rows.update', [$product->code, '__STAGE__', '__HAZARD__']);
@endphp

<section class="card" x-data="{
    rows: @js((object) $rows),
    row: @js($reopen),
    key: @js(old('_row')),
    open(key) { this.key = key; this.row = JSON.parse(JSON.stringify(this.rows[key])); },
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
        <table class="w-full text-[12.5px] min-w-[960px]">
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
                <th class="px-2 py-2"><span class="sr-only">{{ __('common.edit') }}</span></th>
            </tr></thead>
            <tbody>
                @foreach ($plan->stages() as $stage)
                    @php($hazards = $plan->hazards($stage['code']))
                    @forelse ($hazards as $hazard)
                        @php($limit = $plan->defaultLimit($stage['code'], $hazard['hazard']))
                        @php($score = $hazard['s'] !== null && $hazard['l'] !== null ? $hazard['s'] * $hazard['l'] : null)
                        <tr id="row-{{ $stage['code'] }}-{{ $hazard['hazard'] }}" @class(['align-top scroll-mt-24 target:bg-brand-soft target:outline-2 target:outline-brand/50 target:-outline-offset-2', 'border-t-2 border-black/10' => $loop->first, 'border-t border-black/5' => ! $loop->first])>
                            @if ($loop->first)
                                <td rowspan="{{ count($hazards) }}" class="px-3 py-2.5 bg-canvas/40">
                                    <span class="inline-flex w-7 h-7 rounded-lg bg-ink text-white items-center justify-center font-mono font-extrabold text-[12px]">{{ $stage['seq'] }}</span>
                                    <span class="block font-extrabold mt-1.5 leading-snug">{{ PlanSlice::text($stage['name']) }}</span>
                                    @if ($stage['cond'])<span class="pill bg-white text-ink/60 text-[10px] mt-1">{{ __('reference.stages.conditional') }}</span>@endif
                                </td>
                            @endif
                            <td class="px-3 py-2.5">
                                <span class="font-mono text-[10.5px] font-bold text-ink/50" dir="ltr">{{ $hazard['hazard'] }}</span>
                                <span class="block font-bold leading-snug">{{ $hazardName($hazard['hazard']) }}</span>
                            </td>
                            <td class="px-2 py-2.5 text-center font-mono">{{ $hazard['s'] ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center font-mono">{{ $hazard['l'] ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center font-mono font-extrabold">{{ $score ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center">@if ($hazard['cls'])<span class="pill {{ StageHazardClass::from($hazard['cls'])->badgeClasses() }}">{{ $hazard['cls'] }}</span>@endif</td>
                            <td class="px-3 py-2.5 text-ink/75 leading-relaxed">{{ PlanSlice::text($hazard['measure']) }}</td>
                            <td class="px-3 py-2.5">
                                @if ($limit)
                                    <span @class(['font-mono font-bold' => PlanSlice::hasValue($limit), 'text-ink/45' => ! PlanSlice::hasValue($limit)]) dir="auto">{{ PlanSlice::hasValue($limit) ? PlanSlice::summarize($limit) : __('reference.limits.no_value') }}</span>
                                    @php($alternatives = count($plan->limits($stage['code'], $hazard['hazard'])))
                                    @if ($alternatives > 1)<span class="block text-[11px] text-ink/50 mt-0.5">{{ __('reference.plan.alternatives', ['count' => $alternatives - 1]) }}</span>@endif
                                @else<span class="text-ink/35">{{ __('reference.plan.no_limit') }}</span>@endif
                            </td>
                            <td class="px-3 py-2.5 text-ink/70 leading-relaxed">{{ $limit ? (PlanSlice::text($limit['mon']) ?: '—') : '—' }}</td>
                            <td class="px-2 py-2.5 text-end">
                                @if ($canEdit)
                                    <button type="button" @click="open(@js($stage['code'].'|'.$hazard['hazard']))" class="btn-ghost px-2.5!" title="{{ __('reference.plan.edit') }}"
                                            aria-label="{{ __('reference.plan.edit') }}: {{ PlanSlice::text($stage['name']) }} — {{ $hazard['hazard'] }}"><i class="fa-solid fa-pen"></i></button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="border-t-2 border-black/10">
                            <td class="px-3 py-2.5 bg-canvas/40">
                                <span class="inline-flex w-7 h-7 rounded-lg bg-ink text-white items-center justify-center font-mono font-extrabold text-[12px]">{{ $stage['seq'] }}</span>
                                <span class="block font-extrabold mt-1.5">{{ PlanSlice::text($stage['name']) }}</span>
                            </td>
                            <td colspan="9" class="px-3 py-2.5 text-ink/40">{{ __('reference.plan.no_hazards') }}</td>
                        </tr>
                    @endforelse
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($canEdit)
        {{-- Edit dialog: the hazard and its default critical limit, saved together into the branch copy --}}
        <div x-show="row" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-ink/40" @keydown.escape.window="row = null" role="dialog" aria-modal="true" aria-labelledby="plan-row-title">
            <form x-show="row" method="POST" :action="row ? @js($action).replace('__STAGE__', encodeURIComponent(row.stage)).replace('__HAZARD__', encodeURIComponent(row.hazard)) : ''" @click.outside="row = null"
                  class="bg-white rounded-2xl shadow-card w-full max-w-2xl max-h-[90vh] overflow-y-auto p-5 space-y-4">
                @csrf
                @method('PUT')
                <template x-if="row">
                    <div class="space-y-4">
                        <input type="hidden" name="_row" :value="key">
                        <div class="flex items-start gap-2">
                            <div class="min-w-0">
                                <h3 id="plan-row-title" class="font-extrabold text-lg">{{ __('reference.plan.edit_title') }}</h3>
                                <p class="text-[12.5px] text-ink/60 mt-0.5"><span class="font-bold" x-text="row.stageLabel"></span> · <span x-text="row.hazardLabel"></span></p>
                            </div>
                            <button type="button" @click="row = null" class="ms-auto btn-ghost px-2.5!" aria-label="{{ __('common.close') }}"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                        @if ($reopen && $errors->any())
                            <div class="rounded-lg bg-rose-soft text-rose-deep text-[12.5px] px-3 py-2">
                                <p class="font-bold">{{ __('reference.plan.errors') }}</p>
                                <ul class="list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                            </div>
                        @endif

                        <fieldset class="space-y-3">
                            <legend class="font-extrabold text-[13px] mb-1"><i class="fa-solid fa-triangle-exclamation text-brand-deep"></i> {{ __('reference.plan.hazard_section') }}</legend>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <label class="block"><span class="lbl">{{ __('reference.fields.severity') }}</span><input type="number" min="1" max="5" name="severity" x-model="row.severity" class="fld font-mono" dir="ltr"></label>
                                <label class="block"><span class="lbl">{{ __('reference.fields.likelihood') }}</span><input type="number" min="1" max="5" name="likelihood" x-model="row.likelihood" class="fld font-mono" dir="ltr"></label>
                                <div class="block"><span class="lbl">S×L</span><p class="fld font-mono font-extrabold bg-canvas/60 text-center" dir="ltr" x-text="score()" aria-live="polite"></p></div>
                                <div class="block"><span class="lbl">{{ __('reference.fields.plan_class') }}</span>
                                    <template x-if="autoClass() !== null">
                                        <p class="fld bg-canvas/60 text-center" aria-live="polite"><span class="pill" :class="riskOptions[autoClass()].style" x-text="riskOptions[autoClass()].label"></span></p>
                                    </template>
                                    <template x-if="autoClass() === null">
                                        <select name="plan_class" x-model="row.plan_class" class="fld" aria-label="{{ __('reference.fields.plan_class') }}"><option value="">—</option>@foreach (StageHazardClass::cases() as $class)<option value="{{ $class->value }}">{{ $class->label() }}</option>@endforeach</select>
                                    </template>
                                </div>
                            </div>
                            <p class="text-[11.5px] text-ink/55" x-show="autoClass() !== null"><i class="fa-solid fa-wand-magic-sparkles text-brand-deep"></i> {{ __('reference.risk_classes.auto_hint') }}</p>
                            <p class="text-[11.5px] text-amber-deep" x-show="autoClass() === null && typeof score() === 'number' && Object.keys(riskMap).length > 0"><i class="fa-solid fa-circle-exclamation"></i> {{ __('reference.risk_classes.manual_hint') }}</p>
                            <div>
                                <span class="lbl">{{ __('reference.fields.control_measure') }}</span>
                                <div class="grid sm:grid-cols-2 gap-2 mt-1">
                                    <textarea name="control_measure[ar]" x-model="row.control_measure.ar" rows="2" class="fld mt-0! text-[13px]" lang="ar" placeholder="{{ __('library.common.arabic') }}"></textarea>
                                    <textarea name="control_measure[en]" x-model="row.control_measure.en" rows="2" class="fld mt-0! text-[13px]" dir="ltr" lang="en" placeholder="{{ __('library.common.english') }}"></textarea>
                                </div>
                            </div>
                        </fieldset>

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
    @endif
</section>
