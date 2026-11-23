{{--
    The plan's flow diagram as an editable infographic (start → steps → end). Each step is one flow record;
    the whole diagram is posted as JSON to records.sync, which creates, updates, deletes and renumbers them.
    Expects $module, $item, $section, $fields, $steps (HaccpRecord collection in order).
--}}
@php
    use App\Services\Forms\FormText;

    $canEdit = Gate::allows('records.edit');
    $canCreate = $canEdit && Gate::allows('records.create');
    $canDelete = $canEdit && Gate::allows('records.delete');
    $fieldsByKey = collect($fields)->keyBy('key');
    $controlField = $fieldsByKey->get('control');
    $detailFields = collect($fields)->reject(fn (array $field): bool => in_array($field['key'], ['no', 'step', 'control'], true))->values();
    $initialSteps = $steps->map(fn ($record): array => [
        'id' => $record->id,
        'data' => collect($fields)->mapWithKeys(fn (array $field): array => [$field['key'] => $record->data[$field['key']] ?? null])->except('no')->all(),
    ])->values();
    $tones = [
        'CCP' => ['node' => 'border-rose/60', 'badge' => 'bg-rose', 'chip' => 'bg-rose-deep text-white border-rose-deep'],
        'OPRP' => ['node' => 'border-amber/60', 'badge' => 'bg-amber', 'chip' => 'bg-amber-deep text-white border-amber-deep'],
        'PRP' => ['node' => 'border-teal/40', 'badge' => 'bg-teal', 'chip' => 'bg-teal-deep text-white border-teal-deep'],
    ];
@endphp

<section class="card overflow-hidden"
         x-data="{
            initial: @js($initialSteps),
            steps: [],
            open: null,
            tones: @js($tones),
            blank() { return { id: null, data: @js($detailFields->pluck('key')->merge(['step', 'control'])->mapWithKeys(fn ($key) => [$key => null])) } },
            reset() { this.steps = JSON.parse(JSON.stringify(this.initial)); this.open = null; },
            get dirty() { return JSON.stringify(this.steps) !== JSON.stringify(this.initial); },
            insert(index) {
                this.steps.splice(index, 0, this.blank());
                this.open = null;
                this.$nextTick(() => this.$root.querySelectorAll('[data-step-input]')[index]?.focus());
            },
            move(index, step) {
                const target = index + step;
                if (target < 0 || target >= this.steps.length) return;
                this.steps.splice(target, 0, this.steps.splice(index, 1)[0]);
                this.open = null;
            },
            remove(index) { this.steps.splice(index, 1); this.open = null; },
            tone(step, part) { return (this.tones[step.data.control] ?? {})[part] ?? ''; },
         }"
         x-init="reset(); window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } })">
    <form method="POST" action="{{ route('portal.haccp.records.sync', [$module, $item, $section]) }}" @submit="initial = JSON.parse(JSON.stringify(steps))">
        @csrf
        @method('PUT')
        <input type="hidden" name="steps" :value="JSON.stringify(steps)">

        {{-- Header --}}
        <div class="p-3 border-b border-black/5 flex flex-wrap items-center gap-3">
            <h2 class="font-extrabold px-2">{{ __('library.plans.sections.flow') }}</h2>
            <span class="pill bg-brand-soft text-brand-deep font-bold"><i class="fa-solid fa-diagram-project text-[10px]"></i> <span class="font-mono" x-text="steps.length"></span> {{ __('modules.flow_diagram.steps') }}</span>
            <div class="inline-flex p-1 rounded-xl bg-canvas ms-auto" role="tablist">
                <span role="tab" aria-selected="true" class="px-3 py-1.5 rounded-lg text-[12px] font-bold bg-white shadow-sm"><i class="fa-solid fa-diagram-project text-[10px]"></i> {{ __('modules.flow_diagram.diagram_view') }}</span>
                <a role="tab" aria-selected="false" href="{{ route('portal.haccp.show', [$module, $item, $section, 'view' => 'table']) }}" class="px-3 py-1.5 rounded-lg text-[12px] font-bold text-ink/60"><i class="fa-solid fa-table-list text-[10px]"></i> {{ __('modules.flow_diagram.table_view') }}</a>
            </div>
        </div>

        @error('steps')
            <p class="mx-4 mt-4 rounded-xl bg-rose-soft px-4 py-3 text-[12.5px] font-bold text-rose-deep" role="alert"><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</p>
        @enderror

        @if ($canEdit)
            <p class="px-5 pt-4 text-[12px] text-ink/55"><i class="fa-regular fa-lightbulb text-brand-deep"></i> {{ __('modules.flow_diagram.intro') }}</p>
        @endif

        {{-- Legend --}}
        @if ($controlField)
            <div class="px-5 pt-3 flex flex-wrap gap-3 text-[11.5px] font-bold text-ink/60">
                @foreach ($controlField['options'] as $option)
                    <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full {{ $tones[$option['value']]['badge'] ?? 'bg-ink/30' }}"></span> {{ FormText::in($option) }}</span>
                @endforeach
            </div>
        @endif

        {{-- Flowchart --}}
        <div class="m-4 rounded-2xl border border-black/5 px-4 py-8" style="background: radial-gradient(rgb(7 26 42 / 0.09) 1px, transparent 1px) 0 0 / 18px 18px, #f8f9fb;">
            <ol class="mx-auto max-w-2xl flex flex-col items-center">
                <li>
                    <span class="inline-flex items-center gap-2 rounded-full bg-ink text-white px-5 py-2 text-[12.5px] font-extrabold shadow-md">
                        <i class="fa-solid fa-play text-[10px] text-brand"></i> {{ __('modules.flow_diagram.start') }}
                    </span>
                </li>

                <template x-for="(step, si) in steps" :key="si">
                    <li class="w-full flex flex-col items-center">
                        {{-- Connector --}}
                        <div class="group/link relative h-12 w-full flex justify-center">
                            <span class="absolute inset-y-0 w-0.5 bg-linear-to-b from-ink/25 to-brand/60"></span>
                            <i class="fa-solid fa-caret-down absolute -bottom-1.5 text-brand text-[14px]"></i>
                            @if ($canCreate)
                                <button type="button" @click="insert(si)"
                                        class="relative self-center w-7 h-7 rounded-full bg-white border border-brand/40 text-brand-deep shadow-sm opacity-0 scale-75 group-hover/link:opacity-100 group-hover/link:scale-100 focus:opacity-100 focus:scale-100 transition"
                                        title="{{ __('modules.flow_diagram.insert') }}" aria-label="{{ __('modules.flow_diagram.insert') }}">
                                    <i class="fa-solid fa-plus text-[11px]"></i>
                                </button>
                            @endif
                        </div>

                        {{-- Step node --}}
                        <div class="group/step w-full rounded-2xl bg-white border-2 shadow-sm transition hover:shadow-md focus-within:shadow-md"
                             :class="tone(step, 'node') || 'border-transparent focus-within:border-brand/50'">
                            <div class="flex items-center gap-3 p-3">
                                <span class="shrink-0 w-10 h-10 rounded-xl flex items-center justify-center font-mono font-extrabold text-[14px] text-white shadow-inner"
                                      :class="tone(step, 'badge') || 'bg-linear-to-br from-brand to-brand-red'" x-text="si + 1"></span>

                                <div class="flex-1 min-w-0">
                                    @if ($canEdit)
                                        <input data-step-input x-model="step.data.step" maxlength="1000" placeholder="{{ __('modules.flow_diagram.placeholder') }}"
                                               @if ($canCreate) @keydown.enter.prevent="insert(si + 1)" @else @keydown.enter.prevent @endif
                                               class="w-full bg-transparent rounded-lg px-2 py-1.5 text-[14.5px] font-extrabold text-ink placeholder:text-ink/30 placeholder:font-bold outline-none hover:bg-canvas focus:bg-canvas"
                                               aria-label="{{ FormText::in($fieldsByKey['step']['label']) }}">
                                    @else
                                        <p class="px-2 py-1.5 text-[14.5px] font-extrabold" x-text="step.data.step || '—'"></p>
                                    @endif
                                    @if ($controlField)
                                        <div class="flex flex-wrap items-center gap-1 px-2 mt-0.5" role="radiogroup" aria-label="{{ FormText::in($controlField['label']) }}">
                                            @foreach ($controlField['options'] as $option)
                                                @if ($canEdit)
                                                    <button type="button" role="radio" :aria-checked="(step.data.control === @js($option['value'])).toString()"
                                                            @click="step.data.control = step.data.control === @js($option['value']) ? null : @js($option['value'])"
                                                            class="pill border text-[10px] font-extrabold transition"
                                                            :class="step.data.control === @js($option['value']) ? @js($tones[$option['value']]['chip'] ?? 'bg-ink text-white') : 'bg-white border-black/10 text-ink/45 hover:text-ink'">{{ $option['value'] }}</button>
                                                @else
                                                    <span x-show="step.data.control === @js($option['value'])" class="pill border text-[10px] font-extrabold {{ $tones[$option['value']]['chip'] ?? 'bg-ink text-white' }}">{{ $option['value'] }}</span>
                                                @endif
                                            @endforeach
                                            @foreach ($detailFields as $field)
                                                <span x-show="open !== si && step.data[@js($field['key'])]" class="text-[11px] text-ink/50 truncate max-w-56 ms-1">
                                                    · <span x-text="step.data[@js($field['key'])]"></span>
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>

                                <span class="shrink-0 flex opacity-40 group-hover/step:opacity-100 group-focus-within/step:opacity-100 transition">
                                    @if ($detailFields->isNotEmpty())
                                        <button type="button" @click="open = open === si ? null : si" class="w-8 h-8 rounded-lg text-ink/60 hover:bg-canvas" :aria-expanded="(open === si).toString()" aria-label="{{ __('modules.flow_diagram.details') }}" title="{{ __('modules.flow_diagram.details') }}">
                                            <i class="fa-solid fa-chevron-down text-[11px] transition" :class="open === si && 'rotate-180'"></i>
                                        </button>
                                    @endif
                                    @if ($canEdit)
                                        <button type="button" @click="move(si, -1)" :disabled="si === 0" class="w-8 h-8 rounded-lg text-ink/60 hover:bg-canvas disabled:opacity-25" aria-label="{{ __('library.common.move_up') }}"><i class="fa-solid fa-arrow-up text-[11px]"></i></button>
                                        <button type="button" @click="move(si, 1)" :disabled="si === steps.length - 1" class="w-8 h-8 rounded-lg text-ink/60 hover:bg-canvas disabled:opacity-25" aria-label="{{ __('library.common.move_down') }}"><i class="fa-solid fa-arrow-down text-[11px]"></i></button>
                                    @endif
                                    @if ($canDelete)
                                        <button type="button" @click="remove(si)" class="w-8 h-8 rounded-lg text-rose-deep/70 hover:bg-rose-soft" aria-label="{{ __('common.delete') }}"><i class="fa-regular fa-trash-can text-[12px]"></i></button>
                                    @endif
                                </span>
                            </div>

                            {{-- Details --}}
                            @if ($detailFields->isNotEmpty())
                                <div x-show="open === si" x-transition.opacity x-cloak class="border-t border-black/5 px-4 py-3 grid sm:grid-cols-2 gap-3">
                                    @foreach ($detailFields as $field)
                                        <label @class(['block min-w-0', 'sm:col-span-2' => $field['type'] === 'textarea'])>
                                            <span class="lbl">{{ FormText::in($field['label']) }}</span>
                                            @if ($field['type'] === 'textarea')
                                                <textarea x-model="step.data[@js($field['key'])]" rows="2" maxlength="5000" class="fld" @disabled(! $canEdit)></textarea>
                                            @else
                                                <input x-model="step.data[@js($field['key'])]" maxlength="1000" class="fld" @disabled(! $canEdit)>
                                            @endif
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </li>
                </template>

                <li x-show="! steps.length" class="w-full flex flex-col items-center">
                    <span class="h-8 w-0.5 bg-ink/20"></span>
                    <p class="w-full rounded-2xl border-2 border-dashed border-black/10 bg-white/70 px-4 py-6 text-center text-[12.5px] text-ink/50">{{ __('modules.flow_diagram.empty') }}</p>
                </li>

                <li class="flex flex-col items-center">
                    <span class="h-8 w-0.5 bg-linear-to-b from-brand/60 to-ink/25"></span>
                    @if ($canCreate)
                        <button type="button" @click="insert(steps.length)"
                                class="inline-flex items-center gap-2 rounded-2xl border-2 border-dashed border-brand/50 bg-white px-5 py-2.5 text-[12.5px] font-extrabold text-brand-deep hover:bg-brand-soft hover:border-brand transition">
                            <i class="fa-solid fa-plus"></i> {{ __('modules.flow_diagram.add') }}
                        </button>
                        <span class="h-8 w-0.5 bg-ink/25"></span>
                    @endif
                </li>

                <li>
                    <span class="inline-flex items-center gap-2 rounded-full bg-emerald text-white px-5 py-2 text-[12.5px] font-extrabold shadow-md">
                        <i class="fa-solid fa-flag-checkered text-[11px]"></i> {{ __('modules.flow_diagram.end') }}
                    </span>
                </li>
            </ol>
        </div>

        @if ($canEdit)
            <div class="sticky bottom-0 z-10 flex flex-wrap items-center gap-3 px-5 py-3 border-t border-black/5 bg-white/95 backdrop-blur">
                <p x-show="dirty" x-cloak class="text-[12px] font-bold text-amber-deep"><i class="fa-solid fa-circle-dot text-[9px]"></i> {{ __('modules.flow_diagram.unsaved') }}</p>
                <div class="ms-auto flex gap-2">
                    <button type="button" x-show="dirty" x-cloak @click="reset()" class="btn-ghost"><i class="fa-solid fa-rotate-left"></i> {{ __('modules.flow_diagram.reset') }}</button>
                    <button type="submit" class="btn-primary" :disabled="! dirty" :class="! dirty && 'opacity-50 cursor-not-allowed'"><i class="fa-solid fa-floppy-disk"></i> {{ __('modules.flow_diagram.save') }}</button>
                </div>
            </div>
        @endif
    </form>
</section>
