{{--
    The S×L bands that classify product stage hazards (CCP / OPRP / PRP / none), edited as one set, with a
    live 5 × 5 matrix preview. Expects $rules (RiskClassRule, ordered), $options (class value → label and
    badge classes) and $ratedHazards.
--}}
@php
    use App\Models\RiskClassRule;

    $initial = old('rules') !== null
        ? array_values((array) old('rules'))
        : $rules->map(fn (RiskClassRule $rule): array => [
            'min_score' => $rule->min_score,
            'max_score' => $rule->max_score,
            'plan_class' => $rule->plan_class->value ?? RiskClassRule::NONE,
        ])->all();
@endphp

<x-layouts.admin :title="__('reference.risk_classes.title')" :eyebrow="__('reference.eyebrow').' · S×L'" :heading="__('reference.risk_classes.title')" :intro="__('reference.risk_classes.intro')">
    <x-slot:breadcrumbs>
        <span class="text-ink/60">{{ __('reference.nav.group') }}</span>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('reference.nav.risk_classes') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ route('admin.reference.risk-classes.update') }}"
          x-data="{
              next: 0,
              rules: [],
              options: @js($options),
              scores: [1, 2, 3, 4, 5, 6, 8, 9, 10, 12, 15, 16, 20, 25],
              init() { this.rules = @js($initial).map(rule => ({ ...rule, key: this.next++ })); },
              add() {
                  const last = this.rules[this.rules.length - 1];
                  const start = last ? Math.min(Number(last.max_score) + 1, {{ RiskClassRule::MAX_SCORE }}) : 1;
                  this.rules.push({ min_score: start, max_score: {{ RiskClassRule::MAX_SCORE }}, plan_class: 'PRP', key: this.next++ });
              },
              remove(index) { this.rules.splice(index, 1); },
              classFor(score) {
                  const rule = this.rules.find(rule => Number(rule.min_score) <= score && score <= Number(rule.max_score));
                  return rule ? rule.plan_class : null;
              },
              uncovered() { return this.scores.filter(score => this.classFor(score) === null); },
          }"
          class="grid xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] gap-5 items-start">
        @csrf
        @method('PUT')

        <section class="card">
            <div class="p-5 border-b border-black/5">
                <h2 class="font-extrabold"><i class="fa-solid fa-sliders text-brand-deep"></i> {{ __('reference.risk_classes.bands') }}</h2>
                <p class="text-[12.5px] text-ink/60 mt-1">{{ __('reference.risk_classes.bands_intro') }}</p>
            </div>

            @if ($errors->any())
                <div class="mx-5 mt-4 rounded-lg bg-rose-soft text-rose-deep text-[12.5px] px-3 py-2">
                    <ul class="list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full text-[13px] min-w-[420px]">
                    <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                        <th class="px-4 py-2 text-start">{{ __('reference.risk_classes.from') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('reference.risk_classes.to') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('reference.fields.plan_class') }}</th>
                        <th class="px-4 py-2"></th>
                    </tr></thead>
                    <tbody>
                        <template x-for="(rule, index) in rules" :key="rule.key">
                            <tr class="border-t border-black/5">
                                <td class="px-4 py-2"><input type="number" min="1" max="{{ RiskClassRule::MAX_SCORE }}" required :name="`rules[${index}][min_score]`" x-model="rule.min_score" class="fld font-mono w-24" dir="ltr" :aria-label="'{{ __('reference.risk_classes.from') }} ' + (index + 1)"></td>
                                <td class="px-4 py-2"><input type="number" min="1" max="{{ RiskClassRule::MAX_SCORE }}" required :name="`rules[${index}][max_score]`" x-model="rule.max_score" class="fld font-mono w-24" dir="ltr" :aria-label="'{{ __('reference.risk_classes.to') }} ' + (index + 1)"></td>
                                <td class="px-4 py-2">
                                    <select :name="`rules[${index}][plan_class]`" x-model="rule.plan_class" class="fld w-36 font-bold" :class="options[rule.plan_class]?.style" :aria-label="'{{ __('reference.fields.plan_class') }} ' + (index + 1)">
                                        @foreach ($options as $value => $option)
                                            <option value="{{ $value }}" class="bg-white text-ink">{{ $option['label'] }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-4 py-2 text-end">
                                    <button type="button" @click="remove(index)" class="btn-ghost px-2.5! text-rose-deep" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}"><i class="fa-solid fa-trash"></i></button>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="rules.length === 0" class="border-t border-black/5">
                            <td colspan="4" class="px-4 py-8 text-center text-ink/55">{{ __('reference.risk_classes.empty') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="p-5 border-t border-black/5 space-y-4">
                <button type="button" @click="add()" class="btn-ghost"><i class="fa-solid fa-plus"></i> {{ __('reference.risk_classes.add') }}</button>

                <p class="text-[12.5px]" aria-live="polite">
                    <template x-if="uncovered().length">
                        <span class="text-amber-deep"><i class="fa-solid fa-circle-exclamation"></i> {{ __('reference.risk_classes.uncovered') }} <span class="font-mono font-bold" dir="ltr" x-text="uncovered().join(', ')"></span></span>
                    </template>
                    <template x-if="! uncovered().length">
                        <span class="text-emerald-deep"><i class="fa-solid fa-circle-check"></i> {{ __('reference.risk_classes.all_covered') }}</span>
                    </template>
                </p>

                <label class="flex items-start gap-2 text-[13px] cursor-pointer select-none rounded-lg bg-canvas/60 p-3">
                    <input type="hidden" name="reclassify" value="0">
                    <input type="checkbox" name="reclassify" value="1" class="w-4 h-4 mt-0.5 accent-brand" @checked(old('reclassify'))>
                    <span>
                        <span class="font-bold">{{ __('reference.risk_classes.reclassify', ['count' => number_format($ratedHazards)]) }}</span>
                        <span class="block text-[12px] text-ink/60 mt-0.5">{{ __('reference.risk_classes.reclassify_hint') }}</span>
                    </span>
                </label>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
                </div>
            </div>
        </section>

        <section class="card p-5">
            <h2 class="font-extrabold"><i class="fa-solid fa-table-cells text-brand-deep"></i> {{ __('reference.risk_classes.matrix') }}</h2>
            <p class="text-[12.5px] text-ink/60 mt-1">{{ __('reference.risk_classes.matrix_intro') }}</p>

            <div class="mt-4 grid grid-cols-[auto_repeat(5,minmax(0,1fr))] gap-1 text-center" dir="ltr">
                <span class="text-[10.5px] font-extrabold text-ink/50 self-end pb-1">S \ L</span>
                @foreach (range(1, 5) as $likelihood)
                    <span class="text-[11px] font-extrabold text-ink/60 pb-1">{{ $likelihood }}</span>
                @endforeach
                @foreach (range(5, 1) as $severity)
                    <span class="text-[11px] font-extrabold text-ink/60 pe-2 self-center">{{ $severity }}</span>
                    @foreach (range(1, 5) as $likelihood)
                        @php($score = $severity * $likelihood)
                        <div class="rounded-lg py-2 leading-tight" :class="classFor({{ $score }}) ? options[classFor({{ $score }})].style : 'bg-white border border-dashed border-black/15 text-ink/40'">
                            <span class="block font-mono font-extrabold text-[13px]">{{ $score }}</span>
                            <span class="block text-[9.5px] font-bold" x-text="classFor({{ $score }}) ? options[classFor({{ $score }})].label : '?'"></span>
                        </div>
                    @endforeach
                @endforeach
            </div>

            <div class="mt-4 flex flex-wrap gap-1.5 text-[11.5px]">
                @foreach ($options as $option)
                    <span class="pill {{ $option['style'] }}">{{ $option['label'] }}</span>
                @endforeach
                <span class="pill bg-white border border-dashed border-black/15 text-ink/50">? {{ __('reference.risk_classes.manual') }}</span>
            </div>
        </section>
    </form>
</x-layouts.admin>
