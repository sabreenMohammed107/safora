@php
    use App\Enums\ControlClass;
    use App\Enums\ProgramStatus;
    use App\Models\HaccpControlPoint;
    use App\Services\Forms\FormText;

    $editing = $point->exists;
    $decision = $point->decision ?? [];
    $monitoring = $point->monitoring ?? [];
@endphp

<x-layouts.admin :title="$point->code" :eyebrow="'CCP / OPRP · '.$point->code" :heading="$editing ? $point->step : __('library.points.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.points.index') }}" class="hover:text-ink">{{ __('admin.nav.control_points') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink font-mono">{{ $point->code }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ $editing ? route('admin.haccp.points.update', $point) : route('admin.haccp.points.store') }}" class="space-y-5 max-w-5xl"
          x-data="{ s: @js((string) old('severity', $point->severity)), l: @js((string) old('likelihood', $point->likelihood)), get score() { return (+this.s || 0) * (+this.l || 0) } }">
        @csrf
        @if ($editing) @method('PUT') @endif

        @if ($errors->any())
            <div class="rounded-xl bg-rose-soft px-4 py-3 text-[12.5px] font-bold text-rose-deep space-y-1" role="alert">
                @foreach ($errors->all() as $message)<p><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</p>@endforeach
            </div>
        @endif

        {{-- ───── Point and limit ───── --}}
        <section class="card">
            <header class="px-5 py-3 border-b border-black/5"><h2 class="font-extrabold">{{ __('library.points.sections.identity') }}</h2></header>
            <div class="p-5 space-y-4">
                <div class="grid sm:grid-cols-3 gap-4">
                    <label class="block">
                        <span class="lbl">{{ __('library.points.fields.control_class') }} *</span>
                        <select name="control_class" class="fld">
                            @foreach (ControlClass::cases() as $class)<option value="{{ $class->value }}" @selected(old('control_class', $point->control_class?->value) === $class->value)>{{ $class->label() }}</option>@endforeach
                        </select>
                    </label>
                    <label class="block sm:col-span-2">
                        <span class="lbl">{{ __('library.points.fields.critical_limit') }}</span>
                        <select name="critical_limit_id" class="fld">
                            <option value="">{{ __('library.points.choose_limit') }}</option>
                            @foreach ($limits as $limit)
                                <option value="{{ $limit->id }}" @selected((string) old('critical_limit_id', $point->critical_limit_id) === (string) $limit->id)>{{ $limit->code }} — {{ $limit->product }} · {{ $limit->step }} · {{ $limit->expression() }}</option>
                            @endforeach
                        </select>
                        @if ($point->criticalLimit)
                            <p class="mt-1 text-[11.5px] text-ink/60">{{ $point->criticalLimit->critical_text }}</p>
                        @endif
                    </label>
                </div>
                @include('admin.haccp.library.translated-field', ['name' => 'step', 'label' => __('library.points.fields.step'), 'model' => $point, 'required' => true, 'max' => 200])
            </div>
        </section>

        {{-- ───── Hazard assessment ───── --}}
        <section class="card">
            <header class="px-5 py-3 border-b border-black/5 flex items-center gap-3">
                <h2 class="font-extrabold">{{ __('library.points.sections.assessment') }}</h2>
                <span class="ms-auto pill" :class="score >= {{ HaccpControlPoint::SIGNIFICANT_SCORE }} ? 'bg-rose-soft text-rose-deep' : 'bg-canvas text-ink/60'" x-show="score > 0" x-cloak>
                    {{ __('library.points.score') }}: <span class="font-mono" x-text="score"></span> ·
                    <span x-text="score >= {{ HaccpControlPoint::SIGNIFICANT_SCORE }} ? @js(__('library.points.significant')) : @js(__('library.points.not_significant'))"></span>
                </span>
            </header>
            <div class="p-5 grid sm:grid-cols-3 gap-4">
                <label class="block">
                    <span class="lbl">{{ __('library.points.fields.hazard') }}</span>
                    <select name="hazard_code" class="fld">
                        <option value="">{{ __('library.points.choose_hazard') }}</option>
                        @foreach ($hazards as $code => $hazard)
                            <option value="{{ $code }}" @selected(old('hazard_code', $point->hazard_code) === $code)>{{ $code }} — {{ FormText::in($hazard['name']) }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach (['severity' => 's', 'likelihood' => 'l'] as $field => $model)
                    <label class="block">
                        <span class="lbl">{{ __('library.points.fields.'.$field) }}</span>
                        <select name="{{ $field }}" x-model="{{ $model }}" class="fld">
                            <option value="">—</option>
                            @foreach (__('library.points.'.$field) as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </label>
                @endforeach
            </div>
        </section>

        {{-- ───── Decision tree ───── --}}
        <section class="card">
            <header class="px-5 py-3 border-b border-black/5"><h2 class="font-extrabold">{{ __('library.points.sections.decision') }}</h2></header>
            <ol class="p-5 space-y-3">
                @foreach (HaccpControlPoint::DECISION_KEYS as $key)
                    @php($answer = old('decision.'.$key, array_key_exists($key, $decision) ? ($decision[$key] ? 'yes' : 'no') : ''))
                    <li class="flex flex-wrap items-center gap-3 text-[13px]">
                        <span class="w-6 h-6 rounded-full bg-canvas font-mono text-[11px] flex items-center justify-center shrink-0">{{ $loop->iteration }}</span>
                        <span class="flex-1 min-w-60 font-bold">{{ __('library.points.decision.'.$key) }}</span>
                        @foreach (['yes', 'no'] as $option)
                            <label class="inline-flex items-center gap-1.5"><input type="radio" name="decision[{{ $key }}]" value="{{ $option }}" @checked($answer === $option) class="accent-brand"> {{ __('library.options.'.$option) }}</label>
                        @endforeach
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- ───── Monitoring plan ───── --}}
        <section class="card">
            <header class="px-5 py-3 border-b border-black/5"><h2 class="font-extrabold">{{ __('library.points.sections.monitoring') }}</h2></header>
            <div class="p-5 space-y-4">
                @foreach (HaccpControlPoint::MONITORING_KEYS as $key)
                    <div>
                        <span class="lbl">{{ __('library.points.monitoring.'.$key) }}</span>
                        <div class="grid sm:grid-cols-2 gap-2 mt-1">
                            @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
                                <textarea name="monitoring[{{ $key }}][{{ $locale }}]" rows="2" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="1000" class="fld mt-0! leading-relaxed"
                                          aria-label="{{ __('library.points.monitoring.'.$key) }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}"
                                          placeholder="{{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}">{{ old('monitoring.'.$key.'.'.$locale, $monitoring[$key][$locale] ?? '') }}</textarea>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- ───── Approval checks ───── --}}
        <section class="card p-5 flex flex-wrap items-center gap-5">
            <h2 class="font-extrabold w-full">{{ __('library.points.sections.gates') }}</h2>
            @foreach (['flow_confirmed', 'limit_validated'] as $gate)
                <label class="inline-flex items-center gap-2 text-[13px] font-bold">
                    <input type="hidden" name="{{ $gate }}" value="0">
                    <input type="checkbox" name="{{ $gate }}" value="1" @checked(old($gate, $point->{$gate})) class="accent-brand">
                    {{ __('library.points.fields.'.$gate) }}
                </label>
            @endforeach
            <label class="ms-auto flex items-center gap-2">
                <span class="lbl mb-0!">{{ __('library.common.status') }}</span>
                <select name="status" class="fld mt-0! w-auto">
                    @foreach (ProgramStatus::cases() as $status)<option value="{{ $status->value }}" @selected(old('status', $point->status?->value) === $status->value)>{{ $status->label() }}</option>@endforeach
                </select>
            </label>
        </section>

        <div class="sticky bottom-0 z-10 flex justify-end gap-2 px-5 py-3 rounded-2xl border border-black/5 bg-white/95 backdrop-blur shadow-sm">
            <a href="{{ route('admin.haccp.points.index') }}" class="btn-ghost">{{ __('library.common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
        </div>
    </form>

    @if ($editing)
        <form method="POST" action="{{ route('admin.haccp.points.destroy', $point) }}" class="max-w-5xl flex justify-end" onsubmit="return confirm(@js(__('library.common.delete_confirm', ['name' => $point->code])))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
        </form>
    @endif
</x-layouts.admin>
