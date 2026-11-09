@php
    $user = auth('client')->user();
    $canEdit = $user->can('records.edit');
    $canCreate = $user->can('records.create');
    $doneCount = count(array_filter($steps));
    $leader = $team->first(fn ($member) => $member->isLeader());
    $stepLinks = [
        'team' => route('portal.haccp-team.index'),
        'product' => route('portal.product-descriptions.edit', $plan->product),
        'intended_use' => route('portal.product-descriptions.edit', $plan->product),
        'flow' => $flow ? route('portal.process-flows.show', $flow) : route('portal.process-flows.index'),
        'verify' => $flow ? route('portal.process-flows.show', $flow) : route('portal.process-flows.index'),
        'hazards' => route('portal.hazard-analysis.index'),
        'ccps' => '#decisions',
    ];
@endphp

<x-layouts.portal :title="$plan->product->name">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('portal.haccp-plans.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ __('haccp_plan.title') }}</a>
            <h1 class="text-2xl font-extrabold mt-1">{{ $plan->product->name }}</h1>
            <p class="text-[12.5px] text-ink/60 mt-1 flex flex-wrap items-center gap-2">
                <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $plan->isApproved(), 'bg-amber-soft text-amber-deep' => ! $plan->isApproved()])>{{ $plan->status->label() }}</span>
                @if ($plan->version)<span>{{ __('haccp_plan.version', ['version' => $plan->version]) }}</span>@endif
                @if ($plan->isApproved())
                    <span>· {{ __('haccp_plan.approved_on', ['name' => $plan->approver?->name ?? '—', 'date' => $plan->approved_at->toDateString()]) }}</span>
                    @if ($plan->review_due_on)<span>· {{ __('haccp_plan.review_due', ['date' => $plan->review_due_on->toDateString()]) }}</span>@endif
                @endif
            </p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('portal.haccp-plans.print', $plan) }}" target="_blank" class="btn-ghost"><i class="fa-solid fa-print"></i> {{ __('haccp_plan.print') }}</a>
            <a href="{{ route('portal.haccp-plans.infographic', $plan) }}" target="_blank" class="btn-dark"><i class="fa-solid fa-chart-simple"></i> {{ __('haccp_plan.infographic') }}</a>
        </div>
    </div>

    @if ($changedSinceApproval)
        <p class="card px-5 py-3 text-[12.5px] text-amber-deep bg-amber-soft/40"><i class="fa-solid fa-triangle-exclamation"></i> {{ __('haccp_plan.changed_since_approval') }}</p>
    @endif
    @if ($errors->any())
        <ul class="card px-5 py-3 text-[12.5px] text-rose-deep list-disc ps-9">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif

    {{-- The 12 Codex steps --}}
    <section class="card p-5">
        <div class="flex items-center gap-3">
            <h2 class="font-extrabold flex-1">{{ __('haccp_plan.progress', ['done' => $doneCount]) }}</h2>
            <div class="w-40 h-2 rounded-full bg-canvas overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="12" aria-valuenow="{{ $doneCount }}">
                <div class="h-full bg-emerald-deep" style="width: {{ round($doneCount / 12 * 100) }}%"></div>
            </div>
        </div>
        <ol class="grid sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6 gap-2 mt-4">
            @foreach ($steps as $key => $done)
                @php($link = $stepLinks[$key] ?? '#controls')
                <li>
                    <a href="{{ $link }}" @class(['block h-full rounded-xl border px-3 py-2 text-[12px] hover:shadow-sm', 'border-emerald-deep/30 bg-emerald-soft/40' => $done, 'border-black/10 bg-white' => ! $done])>
                        <span class="flex items-center gap-1.5 font-extrabold">
                            <span class="font-mono text-[11px] text-ink/50">{{ $loop->iteration }}</span>
                            <i @class(['fa-solid', 'fa-circle-check text-emerald-deep' => $done, 'fa-circle text-ink/20' => ! $done])></i>
                            {{ __('haccp_plan.steps.'.$key) }}
                        </span>
                        <span class="block text-[11px] text-ink/55 mt-0.5 leading-snug">{{ __('haccp_plan.step_hints.'.$key) }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Steps 1–6: read from the branch's own screens --}}
    <div class="grid md:grid-cols-2 xl:grid-cols-4 gap-3">
        <a href="{{ $stepLinks['team'] }}" class="card p-4 hover:shadow-sm">
            <p class="lbl"><i class="fa-solid fa-people-group"></i> {{ __('haccp_plan.overview.team') }}</p>
            <p class="font-extrabold mt-1">{{ $leader ? __('haccp_plan.overview.leader', ['name' => $leader->name]) : __('haccp_plan.overview.no_leader') }}</p>
            <p class="text-[12px] text-ink/60">{{ trans_choice('haccp_plan.overview.members', $team->count(), ['count' => $team->count()]) }}</p>
        </a>
        <a href="{{ $stepLinks['product'] }}" class="card p-4 hover:shadow-sm">
            <p class="lbl"><i class="fa-solid fa-box-open"></i> {{ __('haccp_plan.overview.description') }}</p>
            @if ($description)
                <p class="font-extrabold mt-1">{{ __('materials.description.version', ['version' => $description->version]) }}</p>
                <div class="flex flex-wrap gap-1 mt-1">@foreach ($description->allergens() as $allergen)<span class="pill bg-amber-soft text-amber-deep">{{ $allergen->label() }}</span>@endforeach</div>
            @else
                <p class="font-extrabold mt-1 text-amber-deep">{{ __('haccp_plan.overview.not_described') }}</p>
            @endif
        </a>
        <a href="{{ $stepLinks['flow'] }}" class="card p-4 hover:shadow-sm">
            <p class="lbl"><i class="fa-solid fa-diagram-project"></i> {{ __('haccp_plan.overview.flow') }}</p>
            <p class="font-extrabold mt-1">{{ trans_choice('haccp_plan.overview.steps', $flow?->steps->count() ?? 0, ['count' => $flow?->steps->count() ?? 0]) }}</p>
            <p @class(['text-[12px]', 'text-emerald-deep' => $flow?->isVerified(), 'text-amber-deep' => ! $flow?->isVerified()])>{{ $flow?->isVerified() ? __('haccp_plan.overview.verified') : __('haccp_plan.overview.not_verified') }}</p>
        </a>
        <a href="{{ $stepLinks['hazards'] }}" class="card p-4 hover:shadow-sm">
            <p class="lbl"><i class="fa-solid fa-biohazard"></i> {{ __('haccp_plan.overview.analysis') }}</p>
            <p class="font-extrabold mt-1">{{ trans_choice('haccp_plan.overview.hazards', $analyses->count(), ['count' => $analyses->count()]) }}</p>
            <p class="text-[12px] text-ink/60">CCP {{ $analyses->filter(fn ($row) => $row->effectiveDecision() === 'CCP')->count() }} · OPRP {{ $analyses->filter(fn ($row) => $row->effectiveDecision() === 'OPRP')->count() }} · PRP {{ $analyses->filter(fn ($row) => $row->effectiveDecision() === 'PRP')->count() }}</p>
        </a>
    </div>

    {{-- Step 7: decision tree --}}
    <section id="decisions" class="card">
        <div class="p-5 border-b border-black/5">
            <h2 class="font-extrabold"><i class="fa-solid fa-code-branch text-brand-deep"></i> {{ __('haccp_plan.decision.title') }}</h2>
            <p class="text-[12.5px] text-ink/60 mt-1">{{ __('haccp_plan.decision.intro') }}</p>
        </div>
        <div class="divide-y divide-black/5">
            @forelse ($analyses as $row)
                @php($result = $tree->decide($row->score, $row->decision_answers ?? []))
                <div class="p-4">
                    <div class="flex flex-wrap items-center gap-2 text-[13px]">
                        <span class="font-mono text-[11px] text-ink/55">{{ $row->hazard->code }}</span>
                        <span class="font-extrabold">{{ $row->hazard->name }}</span>
                        <span class="pill bg-teal-soft text-teal-deep">{{ $row->step?->name ?? __('haccp_plan.document.whole_process') }}</span>
                        <span class="font-mono text-[12px]">S×L {{ $row->score ?? '—' }}</span>
                        <span class="ms-auto">
                            @if ($row->effectiveDecision())
                                <span @class(['pill', 'bg-rose-soft text-rose-deep' => $row->effectiveDecision() === 'CCP', 'bg-amber-soft text-amber-deep' => $row->effectiveDecision() === 'OPRP', 'bg-canvas text-ink/70' => $row->effectiveDecision() === 'PRP'])>{{ $row->effectiveDecision() }}</span>
                            @else
                                <span class="pill bg-canvas text-ink/55">{{ __('haccp_plan.decision.reasons.'.$result['reason']) }}</span>
                            @endif
                        </span>
                    </div>
                    @if ($row->score === null)
                        <p class="text-[12px] text-amber-deep mt-2">{{ __('haccp_plan.decision.not_rated') }}</p>
                    @elseif (! $tree->applies($row->score))
                        <p class="text-[12px] text-ink/55 mt-2">{{ __('haccp_plan.decision.not_significant') }}</p>
                    @elseif ($canEdit)
                        <form method="POST" action="{{ route('portal.haccp-plans.decisions.update', [$plan, $row]) }}" class="mt-3 space-y-1.5">
                            @csrf
                            @method('PUT')
                            @foreach ($questions as $question)
                                <fieldset class="flex flex-wrap items-center gap-3 text-[12.5px]">
                                    <legend class="sr-only">{{ __('haccp_plan.decision.questions.'.$question) }}</legend>
                                    <span class="flex-1 min-w-64">{{ __('haccp_plan.decision.questions.'.$question) }}</span>
                                    @foreach (['yes', 'no'] as $answer)
                                        <label class="inline-flex items-center gap-1 font-bold">
                                            <input type="radio" name="{{ $question }}" value="{{ $answer }}" @checked(($row->decision_answers[$question] ?? null) === $answer) class="accent-teal-deep">
                                            {{ __('haccp_plan.decision.'.$answer) }}
                                        </label>
                                    @endforeach
                                </fieldset>
                            @endforeach
                            <div class="flex items-center gap-3 pt-1">
                                <button type="submit" class="btn-dark text-[12px]"><i class="fa-solid fa-code-branch"></i> {{ __('haccp_plan.decision.save') }}</button>
                                <span class="text-[12px] text-ink/60">{{ __('haccp_plan.decision.reasons.'.$result['reason']) }}</span>
                            </div>
                        </form>
                    @endif
                </div>
            @empty
                <p class="px-5 py-8 text-center text-[13px] text-ink/55">{{ __('haccp_plan.decision.no_hazards') }}
                    <a href="{{ route('portal.hazard-analysis.index') }}" class="font-bold text-teal-deep hover:underline">{{ __('haccp_plan.overview.analysis') }}</a></p>
            @endforelse
        </div>
    </section>

    {{-- Steps 8–12: control plan of each CCP / OPRP --}}
    <section id="controls" class="space-y-3">
        <h2 class="font-extrabold"><i class="fa-solid fa-crosshairs text-brand-deep"></i> {{ __('haccp_plan.controls.title') }}</h2>
        @forelse ($controlRows as $row)
            @php($control = $controls->get($row->id))
            @php($rowSuggestions = $suggestions->get($row->id))
            <article id="control-{{ $row->id }}" class="card">
                <div class="p-4 border-b border-black/5 flex flex-wrap items-center gap-2 text-[13px]">
                    <span @class(['pill', 'bg-rose-soft text-rose-deep' => $row->effectiveDecision() === 'CCP', 'bg-amber-soft text-amber-deep' => $row->effectiveDecision() === 'OPRP'])>{{ $row->effectiveDecision() }}</span>
                    <span class="font-mono text-[11px] text-ink/55">{{ $row->hazard->code }}</span>
                    <span class="font-extrabold">{{ $row->hazard->name }}</span>
                    <span class="pill bg-teal-soft text-teal-deep">{{ $row->step?->name ?? __('haccp_plan.document.whole_process') }}</span>
                </div>
                <form method="POST" action="{{ route('portal.haccp-plans.controls.update', [$plan, $row]) }}" class="p-4 grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @csrf
                    @method('PUT')
                    <label class="block lg:col-span-2"><span class="lbl">{{ __('haccp_plan.fields.critical_limit') }}</span>
                        <select name="critical_limit_id" class="fld" @disabled(! $canEdit)>
                            <option value="">{{ __('haccp_plan.fields.other_limits') }}</option>
                            @if ($control?->criticalLimit && ! $rowSuggestions->contains('id', $control->critical_limit_id))
                                <option value="{{ $control->critical_limit_id }}" selected>{{ $control->criticalLimit->code }} · {{ $control->criticalLimit->expression() }}</option>
                            @endif
                            @if ($rowSuggestions->isNotEmpty())
                                <optgroup label="{{ __('haccp_plan.fields.suggested') }}">
                                    @foreach ($rowSuggestions as $limit)
                                        <option value="{{ $limit->id }}" @selected($control?->critical_limit_id === $limit->id)>{{ $limit->code }} · {{ $limit->product }} · {{ $limit->step }} · {{ $limit->expression() }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select></label>
                    <label class="block"><span class="lbl">{{ __('haccp_plan.fields.limit_text') }}</span>
                        <input name="limit_text" value="{{ $control?->limit_text }}" maxlength="500" class="fld" @disabled(! $canEdit)></label>
                    <label class="block"><span class="lbl">{{ __('haccp_plan.fields.monitoring_what') }}</span>
                        <input name="monitoring_what" value="{{ $control?->monitoring_what }}" maxlength="500" class="fld" @disabled(! $canEdit)></label>
                    <label class="block"><span class="lbl">{{ __('haccp_plan.fields.monitoring_how') }}</span>
                        <input name="monitoring_how" value="{{ $control?->monitoring_how }}" maxlength="500" class="fld" @disabled(! $canEdit)></label>
                    <label class="block"><span class="lbl">{{ __('haccp_plan.fields.monitoring_frequency') }}</span>
                        <input name="monitoring_frequency" value="{{ $control?->monitoring_frequency }}" maxlength="120" class="fld" @disabled(! $canEdit)></label>
                    <label class="block"><span class="lbl">{{ __('haccp_plan.fields.responsible') }}</span>
                        <select name="responsible_member_id" class="fld" @disabled(! $canEdit)>
                            <option value="">—</option>
                            @foreach ($team as $member)<option value="{{ $member->id }}" @selected($control?->responsible_member_id === $member->id)>{{ $member->name }} · {{ $member->role->label() }}</option>@endforeach
                        </select></label>
                    <label class="block lg:col-span-2"><span class="lbl">{{ __('haccp_plan.fields.corrective_action') }}</span>
                        <textarea name="corrective_action" rows="2" maxlength="2000" class="fld" @disabled(! $canEdit)>{{ $control?->corrective_action }}</textarea></label>
                    <label class="block sm:col-span-2 lg:col-span-2"><span class="lbl">{{ __('haccp_plan.fields.verification') }}</span>
                        <textarea name="verification" rows="2" maxlength="2000" class="fld" @disabled(! $canEdit)>{{ $control?->verification }}</textarea></label>
                    <label class="block"><span class="lbl">{{ __('haccp_plan.fields.records') }}</span>
                        <input name="records" value="{{ $control?->records }}" maxlength="255" class="fld" @disabled(! $canEdit)></label>
                    @if ($canEdit)
                        <div class="sm:col-span-2 lg:col-span-3 flex justify-end">
                            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('haccp_plan.controls.save') }}</button>
                        </div>
                    @endif
                </form>

                @if ($control)
                    <div class="p-4 border-t border-black/5 bg-canvas/40">
                        <h3 class="font-extrabold text-[13px]"><i class="fa-solid fa-clipboard-list"></i> {{ __('haccp_plan.readings.title') }}</h3>
                        @if ($control->criticalLimit?->isAutoChecked())
                            <p class="text-[11.5px] text-ink/55">{{ __('haccp_plan.readings.auto_hint', ['limit' => $control->criticalLimit->expression()]) }}</p>
                        @endif
                        <ul class="mt-2 space-y-1 text-[12px]">
                            @forelse ($control->readings->take(5) as $reading)
                                <li class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-ink/55">{{ $reading->recorded_at->format('Y-m-d H:i') }}</span>
                                    @if ($reading->value !== null)<span class="font-mono font-bold" dir="ltr">{{ rtrim(rtrim(number_format($reading->value, 4, '.', ''), '0'), '.') }}</span>@endif
                                    @if ($reading->observation)<span>{{ $reading->observation }}</span>@endif
                                    @if ($reading->within_limit === true)<span class="pill bg-emerald-soft text-emerald-deep">{{ __('haccp_plan.readings.within') }}</span>
                                    @elseif ($reading->within_limit === false)<span class="pill bg-rose-soft text-rose-deep">{{ __('haccp_plan.readings.outside') }}</span>
                                    @else<span class="pill bg-canvas text-ink/55">{{ __('haccp_plan.readings.not_checked') }}</span>@endif
                                    @if ($reading->corrective_action)<span class="text-ink/65">→ {{ $reading->corrective_action }}</span>@endif
                                </li>
                            @empty
                                <li class="text-ink/50">{{ __('haccp_plan.readings.empty') }}</li>
                            @endforelse
                        </ul>
                        @if ($canCreate)
                            <form method="POST" action="{{ route('portal.haccp-plans.readings.store', [$plan, $control]) }}" class="mt-3 flex flex-wrap items-end gap-2">
                                @csrf
                                <label class="block w-28"><span class="lbl">{{ __('haccp_plan.readings.value') }}</span>
                                    <input type="number" step="any" name="value" class="fld font-mono" dir="ltr"></label>
                                <label class="block flex-1 min-w-40"><span class="lbl">{{ __('haccp_plan.readings.observation') }}</span>
                                    <input name="observation" maxlength="255" class="fld"></label>
                                <label class="block flex-1 min-w-48"><span class="lbl">{{ __('haccp_plan.fields.corrective_action') }}</span>
                                    <input name="corrective_action" maxlength="2000" class="fld"></label>
                                <button type="submit" class="btn-dark"><i class="fa-solid fa-plus"></i> {{ __('haccp_plan.readings.add') }}</button>
                            </form>
                        @endif
                    </div>
                @endif
            </article>
        @empty
            <p class="card px-5 py-8 text-center text-[13px] text-ink/55">{{ __('haccp_plan.controls.empty') }}</p>
        @endforelse
    </section>

    {{-- Approval --}}
    @if ($canEdit)
        <section class="card p-5">
            <h2 class="font-extrabold"><i class="fa-solid fa-stamp text-brand-deep"></i> {{ __('haccp_plan.approve.title') }}</h2>
            @if ($complete)
                <p class="text-[12.5px] text-ink/60 mt-1">{{ __('haccp_plan.approve.intro') }}</p>
                <form method="POST" action="{{ route('portal.haccp-plans.approve', $plan) }}" class="mt-3 grid sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] gap-3 items-end">
                    @csrf
                    <label class="block"><span class="lbl">{{ __('haccp_plan.fields.approval_note') }}</span>
                        <input name="approval_note" maxlength="500" class="fld"></label>
                    <label class="block"><span class="lbl">{{ __('haccp_plan.fields.review_due_on') }}</span>
                        <input type="date" name="review_due_on" value="{{ now()->addYear()->toDateString() }}" class="fld" dir="ltr"></label>
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-stamp"></i> {{ __('haccp_plan.approve.button') }}</button>
                </form>
            @else
                <p class="text-[12.5px] text-amber-deep mt-1">{{ __('haccp_plan.approve.incomplete') }}</p>
            @endif
        </section>
    @endif
</x-layouts.portal>
