@php
    use App\Enums\ProductDisposition;
    use App\Services\Haccp\PlanSlice;
    use App\Services\Monitoring\MonitoringEvaluator;
@endphp

{{-- «جولة المراقبة» (C2): one form for the points due now (or a round's, or one point). Each row is judged
     live against its limit (window.monitoringRow, same rules as MonitoringEvaluator); a deviation asks for
     the immediate action and the product decision. Rows left empty are not saved. --}}
<x-layouts.portal :title="__('monitoring.round.title')">
    <form method="POST" action="{{ route('portal.monitoring.round.store') }}" class="space-y-5 pb-24"
          x-data="{ filled: 0, deviations: 0, count() { const rows = [...this.$el.querySelectorAll('[data-row]')].map((el) => Alpine.$data(el).verdict); this.filled = rows.filter((verdict) => verdict !== null).length; this.deviations = rows.filter((verdict) => verdict === false).length; } }"
          @input.debounce.150ms="count()" @change="count()">
        @csrf
        <section class="card p-5">
            @include('portal.monitoring.partials.header', ['heading' => __('monitoring.round.title'), 'intro' => __('monitoring.round.intro'), 'active' => null])
            <div class="mt-3 flex flex-wrap items-center gap-2 text-[12.5px]">
                <span class="pill bg-canvas text-ink/70">
                    @if ($showingAll)
                        {{ __('monitoring.round.showing_all', ['count' => $points->count()]) }}
                    @elseif ($slot)
                        {{ __('monitoring.round.showing_slot', ['time' => $slot, 'count' => $points->count()]) }}
                    @else
                        {{ __('monitoring.round.showing_due', ['count' => $points->count()]) }}
                    @endif
                </span>
                @unless ($showingAll)
                    <a href="{{ route('portal.monitoring.round', ['all' => 1]) }}" class="font-bold text-teal-deep hover:underline">{{ __('monitoring.round.show_all', ['count' => $total]) }}</a>
                @endunless
            </div>
            @error('entries')<p class="fld-error mt-2">{{ $message }}</p>@enderror
        </section>

        @forelse ($points as $point)
            @php
                $key = $point->key;
                $limit = $point->limit;
                $old = fn (string $field): mixed => old('entries.'.$key.'.'.$field);
                $hasError = $errors->has('entries.'.$key.'.*');
            @endphp
            <article class="card p-4" data-row="1"
                     x-data="monitoringRow(@js($limit), { value: @js($old('value') ?? ''), time: @js($old('time_value') ?? ''), conforms: @js($old('conforms') ?? '') })"
                     :class="verdict === false ? 'ring-2 ring-rose' : (verdict === true ? 'ring-2 ring-emerald' : '')">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span @class(['pill text-[11px] font-extrabold', 'bg-rose-soft text-rose-deep' => $point->cls === 'CCP', 'bg-amber-soft text-amber-deep' => $point->cls !== 'CCP'])>{{ $point->number }}</span>
                            <span class="font-mono text-[11px] text-ink/50">{{ $point->product->code }}</span>
                            @if ($point->location)<span class="text-[11.5px] text-ink/55"><i class="fa-solid fa-location-dot"></i> <bdi>{{ $point->location }}</bdi></span>@endif
                        </div>
                        <h3 class="mt-1 font-extrabold">{{ $point->product->name }} <span class="font-normal text-ink/60">· {{ $point->stageName() }}</span></h3>
                        <p class="text-[12px] text-ink/55">{{ $point->hazardName }}</p>
                        @if (PlanSlice::text($limit['mon'] ?? []))
                            <p class="mt-1 text-[12px] text-ink/65"><i class="fa-solid fa-ruler"></i> {{ PlanSlice::text($limit['mon'] ?? []) }}</p>
                        @endif
                    </div>
                    <div class="rounded-xl bg-canvas px-3 py-2 text-end">
                        <p class="text-[11px] font-bold text-ink/50">{{ __('monitoring.limit') }}</p>
                        <p class="text-[15px] font-extrabold" dir="auto">{{ $point->summary() }}</p>
                    </div>
                </div>

                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @if (MonitoringEvaluator::isNumeric($limit))
                        <label class="block">
                            <span class="lbl">{{ __('monitoring.round.value') }} @if ($limit['unit'] ?? null)({{ $limit['unit'] }})@endif</span>
                            <input type="number" step="any" inputmode="decimal" name="entries[{{ $key }}][value]" x-model="value" dir="ltr" class="fld text-lg! font-mono font-extrabold">
                            @error('entries.'.$key.'.value')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                    @else
                        <div>
                            <span class="lbl">{{ __('monitoring.round.result') }}</span>
                            <div class="mt-1 flex gap-2">
                                <label class="flex-1 cursor-pointer rounded-lg border border-black/10 px-3 py-2 text-center text-[13px] font-bold has-checked:border-emerald has-checked:bg-emerald-soft">
                                    <input type="radio" name="entries[{{ $key }}][conforms]" value="1" x-model="conforms" class="sr-only"> <i class="fa-solid fa-check"></i> {{ __('monitoring.round.conforms') }}
                                </label>
                                <label class="flex-1 cursor-pointer rounded-lg border border-black/10 px-3 py-2 text-center text-[13px] font-bold has-checked:border-rose has-checked:bg-rose-soft">
                                    <input type="radio" name="entries[{{ $key }}][conforms]" value="0" x-model="conforms" class="sr-only"> <i class="fa-solid fa-xmark"></i> {{ __('monitoring.round.not_conforms') }}
                                </label>
                            </div>
                            @error('entries.'.$key.'.conforms')<p class="fld-error">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    @if (MonitoringEvaluator::needsTime($limit))
                        <label class="block">
                            <span class="lbl">{{ __('monitoring.round.time') }} @if ($limit['tu'] ?? null)({{ $limit['tu'] }})@endif</span>
                            <input type="number" step="any" min="0" inputmode="decimal" name="entries[{{ $key }}][time_value]" x-model="time" dir="ltr" class="fld font-mono">
                            @error('entries.'.$key.'.time_value')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                    @endif
                    <label class="block">
                        <span class="lbl">{{ __('monitoring.round.batch') }}</span>
                        <input name="entries[{{ $key }}][batch]" value="{{ $old('batch') }}" maxlength="64" dir="ltr" class="fld font-mono">
                    </label>
                    @if ($employees->isNotEmpty())
                        <label class="block">
                            <span class="lbl">{{ __('monitoring.round.employee') }}</span>
                            <select name="entries[{{ $key }}][employee_id]" class="fld">
                                <option value="">—</option>
                                @foreach ($employees as $employee)
                                    <option value="{{ $employee->id }}" @selected((int) $old('employee_id') === $employee->id)>{{ $employee->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                </div>

                <p class="mt-2 text-[12.5px] font-extrabold" x-show="verdict !== null" x-cloak :class="verdict ? 'text-emerald-deep' : 'text-rose-deep'">
                    <i class="fa-solid" :class="verdict ? 'fa-circle-check' : 'fa-circle-xmark'"></i>
                    <span x-text="verdict ? @js(__('monitoring.round.within')) : @js(__('monitoring.round.deviation'))"></span>
                </p>

                <div x-show="verdict === false || @js($hasError)" x-cloak class="mt-3 space-y-3 rounded-xl border border-rose/30 bg-rose-soft/40 p-3">
                    <label class="block">
                        <span class="lbl">{{ __('monitoring.round.immediate_action') }} *</span>
                        <textarea name="entries[{{ $key }}][immediate_action]" rows="2" maxlength="2000" class="fld">{{ $old('immediate_action') ?? PlanSlice::text($limit['corr'] ?? []) }}</textarea>
                        @error('entries.'.$key.'.immediate_action')<p class="fld-error">{{ $message }}</p>@enderror
                    </label>
                    <div>
                        <span class="lbl">{{ __('monitoring.round.disposition') }} *</span>
                        <div class="mt-1 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach (ProductDisposition::cases() as $disposition)
                                <label class="cursor-pointer rounded-lg border border-black/10 bg-white px-3 py-2 text-center text-[12.5px] font-bold has-checked:border-ink has-checked:ring-2 has-checked:ring-ink">
                                    <input type="radio" name="entries[{{ $key }}][disposition]" value="{{ $disposition->value }}" class="sr-only" @checked($old('disposition') === $disposition->value)>
                                    <i class="fa-solid {{ $disposition->icon() }}"></i> {{ $disposition->label() }}
                                </label>
                            @endforeach
                        </div>
                        @error('entries.'.$key.'.disposition')<p class="fld-error">{{ $message }}</p>@enderror
                    </div>
                    <label class="block sm:w-1/2">
                        <span class="lbl">{{ __('monitoring.round.quantity') }}</span>
                        <input name="entries[{{ $key }}][quantity]" value="{{ $old('quantity') }}" maxlength="64" class="fld" placeholder="{{ __('monitoring.round.quantity_hint') }}">
                    </label>
                </div>

                <details class="mt-2 text-[12.5px]" @if ($old('note')) open @endif>
                    <summary class="cursor-pointer font-bold text-ink/55">{{ __('monitoring.round.add_note') }}</summary>
                    <textarea name="entries[{{ $key }}][note]" rows="2" maxlength="1000" class="fld mt-1">{{ $old('note') }}</textarea>
                </details>
            </article>
        @empty
            <section class="card p-8 text-center">
                <p class="font-extrabold">{{ __('monitoring.empty.title') }}</p>
                <p class="mt-1 text-[12.5px] text-ink/60">{{ __('monitoring.empty.hint') }}</p>
            </section>
        @endforelse

        @if ($points->isNotEmpty())
            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-black/10 bg-white/95 px-4 py-3 backdrop-blur lg:ps-72">
                <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3">
                    <p class="text-[12.5px] font-bold text-ink/70">
                        <span class="font-mono" x-text="filled">0</span> {{ __('monitoring.round.filled') }}
                        · <span class="font-mono text-rose-deep" x-text="deviations">0</span> {{ __('monitoring.round.deviations') }}
                    </p>
                    <button type="submit" class="btn-primary px-5 py-2.5 text-sm font-extrabold"><i class="fa-solid fa-floppy-disk"></i> {{ __('monitoring.round.save') }}</button>
                </div>
            </div>
        @endif
    </form>

    @once
        <script>
            // Same rules as App\Services\Monitoring\MonitoringEvaluator.
            window.monitoringRow = (limit, initial) => ({
                limit: limit || {},
                value: initial.value,
                time: initial.time,
                conforms: initial.conforms,
                get numeric() { return ['>=', '<=', 'range'].includes(this.limit.op) && this.limit.v1 !== null && this.limit.v1 !== undefined; },
                get needsTime() { return this.limit.tv !== null && this.limit.tv !== undefined && ['>=', '<=', '<', '>'].includes(this.limit.top); },
                get verdict() {
                    if (! this.numeric) { return this.conforms === '' || this.conforms === null ? null : this.conforms === '1'; }
                    if (this.value === '' || this.value === null || isNaN(parseFloat(this.value))) { return null; }
                    const v = parseFloat(this.value), v1 = parseFloat(this.limit.v1), v2 = parseFloat(this.limit.v2 ?? this.limit.v1);
                    const main = this.limit.op === '>=' ? v >= v1 : (this.limit.op === '<=' ? v <= v1 : v >= v1 && v <= v2);
                    if (! main || ! this.needsTime) { return main; }
                    if (this.time === '' || this.time === null || isNaN(parseFloat(this.time))) { return null; }
                    const t = parseFloat(this.time), tv = parseFloat(this.limit.tv);
                    return { '>=': t >= tv, '<=': t <= tv, '>': t > tv, '<': t < tv }[this.limit.top];
                },
            });
        </script>
    @endonce
</x-layouts.portal>
