@php
    $user = auth('client')->user();
    $canCreate = $user->can('records.create');
    $canEdit = $user->can('records.edit');
    $canDelete = $user->can('records.delete');
    $steps = $flow->steps;
    $wholeProcess = $hazardsByStep->get('flow', collect());
@endphp

<x-layouts.portal :title="$flow->product->name">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('portal.process-flows.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ __('flows.title') }}</a>
            <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-diagram-project text-brand-deep"></i> {{ $flow->product->name }}</h1>
        </div>
        <a href="{{ route('portal.hazard-analysis.index') }}" class="btn-ghost"><i class="fa-solid fa-biohazard"></i> {{ __('flows.hazard_analysis') }}</a>
    </div>

    @if ($flow->isVerified())
        <p class="card px-5 py-3 text-[12.5px] text-emerald-deep bg-emerald-soft/40"><i class="fa-solid fa-circle-check"></i>
            {{ __('flows.verified_by', ['name' => $flow->verifier?->name ?? '—', 'date' => $flow->verified_at->toDateString(), 'version' => $flow->version]) }}
            @if ($flow->verification_note)<span class="block text-ink/65 mt-0.5">{{ $flow->verification_note }}</span>@endif</p>
    @elseif ($steps->isNotEmpty())
        <p class="card px-5 py-3 text-[12.5px] text-amber-deep bg-amber-soft/40"><i class="fa-solid fa-triangle-exclamation"></i> {{ __('flows.needs_verification') }}</p>
    @endif

    @if ($errors->any())
        <ul class="card px-5 py-3 text-[12.5px] text-rose-deep list-disc ps-9">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif

    <div class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
        {{-- The diagram: one box per step, top to bottom, with inputs, outputs, rework loops and hazards. --}}
        <section class="card p-5">
            @if ($steps->isEmpty())
                <p class="py-10 text-center text-[13px] text-ink/55">{{ __('flows.empty') }}</p>
            @else
                <ol class="flex flex-col items-stretch">
                    @foreach ($steps as $step)
                        @php($stepHazards = $hazardsByStep->get((string) $step->id, collect()))
                        <li>
                            <div @class(['rounded-2xl border-2 p-3 bg-white', 'border-rose-deep/50' => $stepHazards->contains('decision', 'CCP'), 'border-black/10' => ! $stepHazards->contains('decision', 'CCP')])>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="w-7 h-7 shrink-0 rounded-full bg-ink text-white text-[12px] font-bold flex items-center justify-center font-mono">{{ $step->sequence }}</span>
                                    <span class="font-extrabold">{{ $step->name }}</span>
                                    @if ($step->stepType)<span class="pill bg-teal-soft text-teal-deep">{{ $step->stepType->name }}</span>@endif
                                    @if ($stepHazards->contains('decision', 'CCP'))<span class="pill bg-rose-soft text-rose-deep">CCP</span>@endif
                                    @if ($stepHazards->isNotEmpty())<span class="pill bg-canvas text-ink/65 ms-auto"><i class="fa-solid fa-biohazard"></i> {{ trans_choice('flows.hazards_label', $stepHazards->count(), ['count' => $stepHazards->count()]) }}</span>@endif
                                </div>
                                @if ($step->description)<p class="text-[12.5px] text-ink/70 mt-2">{{ $step->description }}</p>@endif
                                @if ($step->inputs || $step->outputs)
                                    <div class="grid sm:grid-cols-2 gap-2 mt-2 text-[12px]">
                                        @if ($step->inputs)<p class="rounded-lg bg-canvas/70 px-2.5 py-1.5"><i class="fa-solid fa-right-to-bracket text-teal-deep"></i> {{ $step->inputs }}</p>@endif
                                        @if ($step->outputs)<p class="rounded-lg bg-canvas/70 px-2.5 py-1.5"><i class="fa-solid fa-right-from-bracket text-ink/50"></i> {{ $step->outputs }}</p>@endif
                                    </div>
                                @endif
                                @if ($step->reworkTo)
                                    <p class="mt-2 text-[12px] font-bold text-amber-deep"><i class="fa-solid fa-rotate-left"></i> {{ __('flows.rework_label', ['sequence' => $step->reworkTo->sequence]) }} · {{ $step->reworkTo->name }}</p>
                                @endif

                                @if ($canEdit || $canDelete)
                                    <details class="mt-2">
                                        <summary class="cursor-pointer text-[12px] font-bold text-teal-deep">{{ __('flows.edit_step') }}</summary>
                                        @if ($canEdit)
                                            <form method="POST" action="{{ route('portal.process-flows.steps.update', [$flow, $step]) }}" class="mt-2 space-y-2">
                                                @csrf
                                                @method('PUT')
                                                @include('portal.process-flows.step-fields', ['step' => $step])
                                                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('common.save') }}</button>
                                            </form>
                                        @endif
                                        <div class="flex flex-wrap gap-2 mt-2">
                                            @if ($canEdit)
                                                @foreach (['up' => ['fa-arrow-up', ! $loop->first], 'down' => ['fa-arrow-down', ! $loop->last]] as $direction => [$icon, $possible])
                                                    @if ($possible)
                                                        <form method="POST" action="{{ route('portal.process-flows.steps.move', [$flow, $step]) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <input type="hidden" name="direction" value="{{ $direction }}">
                                                            <button type="submit" class="btn-ghost text-[12px]"><i class="fa-solid {{ $icon }}"></i> {{ __('flows.move_'.$direction) }}</button>
                                                        </form>
                                                    @endif
                                                @endforeach
                                            @endif
                                            @if ($canDelete)
                                                <form method="POST" action="{{ route('portal.process-flows.steps.destroy', [$flow, $step]) }}" onsubmit="return confirm(@js(__('flows.delete_confirm', ['sequence' => $step->sequence])))">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn-ghost text-rose-deep! text-[12px]"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    </details>
                                @endif
                            </div>
                            @unless ($loop->last)
                                <div class="flex justify-center py-1 text-ink/35" aria-hidden="true"><i class="fa-solid fa-arrow-down"></i></div>
                            @endunless
                        </li>
                    @endforeach
                </ol>
            @endif

            @if ($wholeProcess->isNotEmpty())
                <div class="mt-4 pt-3 border-t border-black/5">
                    <p class="lbl">{{ __('flows.whole_process') }}</p>
                    <div class="flex flex-wrap gap-1 mt-1">
                        @foreach ($wholeProcess as $row)<span class="pill bg-canvas text-ink/70">{{ $row->hazard->code }} · {{ $row->hazard->name }}</span>@endforeach
                    </div>
                </div>
            @endif
        </section>

        <aside class="space-y-4">
            @if ($canCreate)
                <form method="POST" action="{{ route('portal.process-flows.steps.store', $flow) }}" class="card p-4 space-y-2">
                    @csrf
                    <h2 class="font-extrabold"><i class="fa-solid fa-plus"></i> {{ __('flows.add_step') }}</h2>
                    @include('portal.process-flows.step-fields', ['step' => null])
                    <button type="submit" class="btn-primary w-full"><i class="fa-solid fa-plus"></i> {{ __('flows.add_step') }}</button>
                </form>
            @endif

            @if ($canEdit && $steps->isNotEmpty())
                <form method="POST" action="{{ route('portal.process-flows.verify', $flow) }}" class="card p-4 space-y-2">
                    @csrf
                    <h2 class="font-extrabold"><i class="fa-solid fa-clipboard-check"></i> {{ __('flows.verify') }}</h2>
                    <p class="text-[12px] text-ink/60">{{ __('flows.verify_hint') }}</p>
                    <label class="block"><span class="lbl">{{ __('flows.fields.verification_note') }}</span>
                        <textarea name="verification_note" rows="2" maxlength="500" class="fld"></textarea></label>
                    <button type="submit" class="btn-dark w-full"><i class="fa-solid fa-circle-check"></i> {{ __('flows.verify') }}</button>
                </form>
            @endif
        </aside>
    </div>
</x-layouts.portal>
