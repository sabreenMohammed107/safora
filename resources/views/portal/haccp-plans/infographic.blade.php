@php
    $locale = app()->getLocale();
    $dir = config('safora.locales.'.$locale.'.dir');
    $ccpRows = $controlRows->filter(fn ($row) => $row->effectiveDecision() === 'CCP')->values();
    $oprpRows = $controlRows->filter(fn ($row) => $row->effectiveDecision() === 'OPRP')->values();
    // Badge per flow step: "CCP-1", "OPRP-2"… numbered in step order.
    $badges = collect(['CCP' => $ccpRows, 'OPRP' => $oprpRows])
        ->flatMap(fn ($rows, $class) => $rows->values()->map(fn ($row, $index) => ['step' => $row->process_step_id, 'label' => $class.'-'.($index + 1), 'class' => $class]))
        ->groupBy('step');
    $leader = $team->first(fn ($member) => $member->isLeader());
    $allergens = $description?->allergens() ?? collect();
    $dash = __('haccp_plan.document.none');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('haccp_plan.infographic') }} — {{ $plan->product->name }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        .poster { color: #111; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .poster { box-shadow: none !important; margin: 0 !important; }
        }
    </style>
</head>
<body class="bg-canvas">
    <div class="no-print sticky top-0 z-10 flex items-center gap-3 bg-ink text-white px-5 py-2.5 text-[13px]">
        <span class="font-bold">{{ __('haccp_plan.infographic') }} · {{ $plan->product->name }}</span>
        <button type="button" onclick="window.print()" class="ms-auto px-3 py-1.5 rounded-lg bg-brand font-bold"><i class="fa-solid fa-print"></i> {{ __('haccp_plan.print') }}</button>
    </div>

    <main class="poster bg-white max-w-[297mm] mx-auto my-5 shadow overflow-hidden rounded-2xl">
        {{-- Header --}}
        <header class="bg-ink text-white px-7 py-5 flex flex-wrap items-center gap-5">
            <div class="w-16 h-16 rounded-2xl bg-brand flex items-center justify-center text-3xl"><i class="fa-solid fa-shield-heart"></i></div>
            <div class="flex-1 min-w-60">
                <p class="font-mono text-[11px] tracking-[0.25em] text-white/60">HACCP · {{ $plan->client->company }} · {{ $plan->branch->name }}</p>
                <h1 class="text-3xl font-extrabold leading-tight">{{ $plan->product->name }}</h1>
                <p class="text-[13px] text-white/75 mt-1">{{ __('haccp_plan.poster.subtitle') }}</p>
            </div>
            <div class="text-end text-[12px] space-y-1">
                <p><span @class(['inline-block rounded-full px-3 py-1 font-extrabold', 'bg-emerald-soft text-emerald-deep' => $plan->isApproved(), 'bg-amber-soft text-amber-deep' => ! $plan->isApproved()])>{{ $plan->status->label() }}@if ($plan->version) · v{{ $plan->version }}@endif</span></p>
                @if ($plan->isApproved())<p class="text-white/70">{{ $plan->approved_at->toDateString() }} · {{ $plan->approver?->name }}</p>@endif
                @if ($plan->review_due_on)<p class="text-white/70">{{ __('haccp_plan.review_due', ['date' => $plan->review_due_on->toDateString()]) }}</p>@endif
            </div>
        </header>

        @if ($changedSinceApproval)
            <p class="px-7 py-2 text-[12px] font-bold bg-amber-soft text-amber-deep"><i class="fa-solid fa-triangle-exclamation"></i> {{ __('haccp_plan.changed_since_approval') }}</p>
        @endif

        {{-- Allergens --}}
        <div class="px-7 py-3 flex flex-wrap items-center gap-2 border-b border-black/10 bg-amber-soft/30">
            <span class="font-extrabold text-[13px]"><i class="fa-solid fa-wheat-awn text-amber-deep"></i> {{ __('haccp_plan.document.allergens') }}:</span>
            @forelse ($allergens as $allergen)
                <span class="rounded-full bg-amber-deep text-white px-3 py-0.5 text-[12px] font-bold">{{ $allergen->label() }}</span>
            @empty
                <span class="text-[12px] text-ink/60">{{ __('materials.no_allergens') }}</span>
            @endforelse
        </div>

        {{-- Flow with CCPs marked --}}
        <section class="px-7 py-5">
            <h2 class="font-extrabold text-[15px] mb-3"><i class="fa-solid fa-diagram-project text-brand-deep"></i> {{ __('haccp_plan.overview.flow') }}</h2>
            <ol class="flex flex-wrap items-stretch gap-y-3">
                @foreach ($flow?->steps ?? [] as $step)
                    @php($stepBadges = $badges->get($step->id, collect()))
                    @php($isCcp = $stepBadges->contains('class', 'CCP'))
                    <li class="flex items-center">
                        <div @class(['rounded-xl border-2 px-3 py-2 min-w-28 max-w-44 text-center', 'border-rose-deep bg-rose-soft' => $isCcp, 'border-amber-deep bg-amber-soft' => ! $isCcp && $stepBadges->isNotEmpty(), 'border-black/15 bg-white' => $stepBadges->isEmpty()])>
                            <span class="block font-mono text-[10px] text-ink/50">{{ $step->sequence }}</span>
                            <span class="block text-[12px] font-extrabold leading-snug">{{ $step->name }}</span>
                            @foreach ($stepBadges as $badge)
                                <span @class(['inline-block mt-1 rounded-full px-2 text-[10.5px] font-extrabold text-white', 'bg-rose-deep' => $badge['class'] === 'CCP', 'bg-amber-deep' => $badge['class'] === 'OPRP'])>{{ $badge['label'] }}</span>
                            @endforeach
                        </div>
                        @unless ($loop->last)<i class="fa-solid fa-arrow-left ltr:rotate-180 text-ink/30 mx-1.5"></i>@endunless
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- CCP cards --}}
        <section class="px-7 pb-5">
            <h2 class="font-extrabold text-[15px] mb-3"><i class="fa-solid fa-crosshairs text-rose-deep"></i> {{ __('haccp_plan.poster.ccp_cards') }}</h2>
            @if ($ccpRows->isEmpty())
                <p class="text-[13px] text-ink/60">{{ __('haccp_plan.poster.no_ccps') }}</p>
            @else
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach ($ccpRows as $row)
                        @php($control = $controls->get($row->id))
                        <article class="rounded-2xl border-2 border-rose-deep overflow-hidden">
                            <div class="bg-rose-deep text-white px-4 py-2 flex items-center gap-3">
                                <span class="text-2xl font-extrabold font-mono">CCP-{{ $loop->iteration }}</span>
                                <span class="text-[12px] leading-tight"><span class="block font-extrabold">{{ $row->step?->name ?? __('haccp_plan.document.whole_process') }}</span>{{ $row->hazard->name }}</span>
                            </div>
                            <dl class="px-4 py-3 space-y-2 text-[12px]">
                                <div><dt class="font-extrabold text-rose-deep"><i class="fa-solid fa-gauge-high"></i> {{ __('haccp_plan.poster.limit') }}</dt>
                                    <dd class="text-[15px] font-extrabold" dir="auto">{{ $control?->limitDisplay() ?? $dash }}</dd></div>
                                <div><dt class="font-extrabold"><i class="fa-solid fa-eye"></i> {{ __('haccp_plan.poster.monitor') }}</dt>
                                    <dd>{{ collect([$control?->monitoring_what, $control?->monitoring_how, $control?->monitoring_frequency])->filter()->join(' · ') ?: $dash }}</dd></div>
                                <div><dt class="font-extrabold"><i class="fa-solid fa-triangle-exclamation text-amber-deep"></i> {{ __('haccp_plan.poster.if_deviation') }}</dt>
                                    <dd>{{ $control?->corrective_action ?? $dash }}</dd></div>
                                <div><dt class="font-extrabold"><i class="fa-solid fa-user"></i> {{ __('haccp_plan.poster.responsible') }}</dt>
                                    <dd>{{ $control?->responsible?->name ?? $dash }}</dd></div>
                            </dl>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        @if ($oprpRows->isNotEmpty())
            <section class="px-7 pb-5">
                <h2 class="font-extrabold text-[14px] mb-2"><i class="fa-solid fa-gears text-amber-deep"></i> {{ __('haccp_plan.poster.oprps') }}</h2>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
                    @foreach ($oprpRows as $row)
                        @php($control = $controls->get($row->id))
                        <p class="rounded-xl border border-amber-deep/40 bg-amber-soft/40 px-3 py-2 text-[12px]">
                            <span class="font-extrabold text-amber-deep">OPRP-{{ $loop->iteration }}</span> · {{ $row->step?->name ?? __('haccp_plan.document.whole_process') }} · {{ $row->hazard->name }}
                            <span class="block font-bold">{{ $control?->limitDisplay() ?? $dash }}</span>
                        </p>
                    @endforeach
                </div>
            </section>
        @endif

        <footer class="px-7 py-3 bg-canvas flex flex-wrap items-center gap-4 text-[11.5px] text-ink/70">
            <span><i class="fa-solid fa-user-tie"></i> {{ __('haccp_plan.poster.leader') }}: <span class="font-bold">{{ $leader?->name ?? $dash }}</span></span>
            <span><i class="fa-solid fa-list-check"></i> {{ __('haccp_plan.progress', ['done' => count(array_filter($steps))]) }}</span>
            <span class="ms-auto font-mono">SAFORA · {{ __('haccp_plan.document.printed', ['date' => now()->toDateString()]) }}</span>
        </footer>
    </main>
</body>
</html>
