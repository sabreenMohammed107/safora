{{-- Portal home (11_ClientCenter.html, HOME). --}}
@php
    $user = $portal->user();
    $branch = $portal->currentBranch();
    $planTone = $plan->code === \App\Models\Plan::ISO ? 'bg-teal-soft text-teal-deep' : 'bg-brand-soft text-brand-deep';
    $hasProcedures = $plan->hasModule(\App\Enums\PlanModule::Sops) || $plan->hasModule(\App\Enums\PlanModule::Forms);
@endphp

<x-layouts.portal :title="__('portal.nav.home')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-sm text-ink/65">{{ __('portal.home.hello', ['name' => $user->name]) }}</p>
            <h1 class="text-2xl font-extrabold">{{ __('portal.home.portal_of', ['company' => $client->company]) }}</h1>
            @if ($client->category)
                <p class="text-[12.5px] text-ink/65 mt-0.5"><i class="fa-solid {{ $client->category->icon }}"></i> {{ $client->category->name }}</p>
            @endif
        </div>
        <div class="card px-4 py-3 min-w-[260px]">
            <div class="flex items-center justify-between gap-3">
                <span class="px-2 py-0.5 rounded-md text-[11.5px] font-bold {{ $planTone }}">{{ __('portal.home.plan_pill', ['plan' => $plan->name]) }}</span>
                <span class="text-[11.5px] font-bold text-ink/65">{{ __('portal.home.cycle.'.$subscription->cycle->value) }}</span>
            </div>
            <p class="text-[12px] mt-2">
                <span class="text-ink/65">{{ __('portal.home.ends_on') }}</span>
                <span class="font-mono font-bold" dir="ltr">{{ $subscription->end_date->format('Y/m/d') }}</span> ·
                <b @class(['text-amber-deep' => $daysLeft <= 30, 'text-emerald-deep' => $daysLeft > 30])>{{ trans_choice('portal.home.days_left', max(0, $daysLeft), ['count' => max(0, $daysLeft)]) }}</b>
            </p>
            <div class="mt-1.5 h-1.5 rounded-full bg-black/10 overflow-hidden"><div @class(['h-full rounded-full', 'bg-amber' => $daysLeft <= 30, 'bg-emerald' => $daysLeft > 30]) style="width: {{ $periodPercent }}%"></div></div>
        </div>
    </div>

    @if ($daysLeft <= 30)
        <div class="rounded-xl bg-amber-soft border border-amber/30 px-4 py-3 text-[13px] font-bold text-amber-deep"><i class="fa-solid fa-triangle-exclamation"></i> {{ trans_choice('portal.home.expiry_warning', max(0, $daysLeft), ['count' => max(0, $daysLeft)]) }}</div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <a href="{{ route('portal.products.index') }}" class="card px-4 py-3 hover:border-black/15"><p class="text-[11px] font-bold text-ink/65">{{ __('portal.home.my_sectors') }}</p><p class="font-mono text-2xl font-bold">{{ $sectorCount }}</p></a>
        <a href="{{ route('portal.products.index') }}" class="card px-4 py-3 hover:border-black/15"><p class="text-[11px] font-bold text-ink/65">{{ $branch ? __('portal.home.branch_products') : __('portal.home.all_products') }}</p><p class="font-mono text-2xl font-bold">{{ $productCount }}</p></a>
        <div @class(['card px-4 py-3', 'opacity-60' => ! $hasProcedures])><p class="text-[11px] font-bold text-ink/65">{{ __('portal.home.procedures') }}</p><p class="font-mono text-2xl font-bold">0</p></div>
        <a href="{{ route('portal.prp.index') }}" class="card px-4 py-3 hover:border-black/15"><p class="text-[11px] font-bold text-ink/65">{{ __('portal.home.form_records') }}</p><p class="font-mono text-2xl font-bold">{{ $recordCount }}</p></a>
    </div>

    @if ($compare)
        <section class="card">
            <div class="px-5 py-4 border-b border-black/5 flex flex-wrap items-center gap-2">
                <h2 class="font-extrabold">{{ __('portal.home.compare_heading') }}</h2>
                <span class="text-[12px] text-ink/60">{{ __('portal.home.compare_hint') }}</span>
                <a href="{{ route('portal.account.edit') }}#branches" class="ms-auto text-[12px] font-bold text-teal-deep hover:underline">{{ __('portal.home.manage_branches') }}</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-[13px] min-w-[620px]">
                    <thead class="bg-canvas text-ink/60 text-[11.5px]"><tr>
                        <th class="text-start px-4 py-2.5 font-bold">{{ __('portal.home.columns.branch') }}</th>
                        <th class="text-start px-4 py-2.5 font-bold">{{ __('portal.home.columns.today') }}</th>
                        <th class="text-start px-4 py-2.5 font-bold">{{ __('portal.home.columns.week') }}</th>
                        <th class="text-start px-4 py-2.5 font-bold">{{ __('portal.home.columns.total') }}</th>
                        <th class="text-start px-4 py-2.5 font-bold">{{ __('portal.home.columns.open_nc') }}</th>
                        <th class="text-start px-4 py-2.5 font-bold">{{ __('portal.home.columns.last') }}</th>
                        <th></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($compare as $row)
                            <tr class="border-t border-black/5">
                                <td class="px-4 py-2.5"><p class="font-bold">{{ $row['branch']->name }}</p><p class="text-[11px] text-ink/55">{{ collect([$row['branch']->city, $row['branch']->manager])->filter()->join(' · ') }}</p></td>
                                <td class="px-4 py-2.5 font-mono">{{ $row['today'] }}</td>
                                <td class="px-4 py-2.5 font-mono">{{ $row['week'] }}</td>
                                <td class="px-4 py-2.5 font-mono">{{ $row['total'] }}</td>
                                <td class="px-4 py-2.5"><span @class(['font-mono font-bold', 'text-rose-deep' => $row['open'], 'text-ink/40' => ! $row['open']])>{{ $row['open'] }}</span></td>
                                <td @class(['px-4 py-2.5 font-mono text-[12px]', 'text-ink/40' => ! $row['last']])>{{ $row['last'] ?? __('portal.home.no_records') }}</td>
                                <td class="px-4 py-2.5 text-end">
                                    <form method="POST" action="{{ route('portal.branch.update') }}">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="branch" value="{{ $row['branch']->id }}">
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-ink text-white text-[11.5px] font-bold">{{ __('portal.home.open_branch') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($monitoring !== null)
        {{-- Daily monitoring: today's readings in the open branch, holds and sign-offs waiting. --}}
        <section class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-extrabold"><i class="fa-solid fa-temperature-arrow-up text-rose"></i> {{ __('monitoring.home.title') }}</h2>
                <a href="{{ route('portal.monitoring.tasks') }}" class="text-[12px] font-bold text-teal-deep hover:underline">{{ __('monitoring.home.open_tasks') }}</a>
            </div>
            @if ($monitoring['stats']['total'] === 0)
                <p class="mt-2 text-[12.5px] text-ink/55">{{ __('monitoring.home.nothing') }}</p>
            @else
                <div class="mt-3 flex flex-wrap items-center gap-4">
                    <p class="text-2xl font-extrabold">{{ __('monitoring.home.progress', ['done' => $monitoring['stats']['done'], 'due' => $monitoring['stats']['due']]) }}</p>
                    @if ($monitoring['stats']['percent'] !== null)
                        <div class="h-2 w-40 overflow-hidden rounded-full bg-canvas"><div class="h-full rounded-full bg-teal" style="width: {{ $monitoring['stats']['percent'] }}%"></div></div>
                    @endif
                    <div class="flex flex-wrap gap-2 text-[12px] font-bold">
                        @if ($monitoring['stats']['open'] > 0)<span class="pill bg-amber-soft text-amber-deep">{{ __('monitoring.home.open', ['count' => $monitoring['stats']['open']]) }}</span>@endif
                        @if ($monitoring['stats']['deviation'] > 0)<span class="pill bg-rose-soft text-rose-deep">{{ __('monitoring.home.deviations', ['count' => $monitoring['stats']['deviation']]) }}</span>@endif
                        @if ($monitoring['next'])<span class="pill bg-canvas text-ink/70">{{ __('monitoring.home.next', ['time' => $monitoring['next']]) }}</span>@endif
                    </div>
                </div>
            @endif
            @if ($monitoring['holds'] > 0 || $monitoring['pending'] > 0)
                <div class="mt-3 flex flex-wrap gap-3 text-[12.5px] font-bold">
                    @if ($monitoring['holds'] > 0)
                        <a href="{{ route('portal.monitoring.index', ['filter' => 'hold']) }}" class="text-amber-deep hover:underline"><i class="fa-solid fa-hand"></i> {{ __('monitoring.home.holds', ['count' => $monitoring['holds']]) }}</a>
                    @endif
                    @if ($monitoring['pending'] > 0)
                        <a href="{{ route('portal.monitoring.review', ['tab' => 'approval']) }}" class="text-teal-deep hover:underline"><i class="fa-solid fa-file-signature"></i> {{ __('monitoring.home.pending', ['count' => $monitoring['pending']]) }}</a>
                    @endif
                </div>
            @endif
        </section>
    @endif

    @if ($expiring !== null)
        {{-- Employees: health certificates and trainings that expire within the alert window or have expired. --}}
        <section class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-extrabold"><i class="fa-solid fa-id-card-clip text-teal"></i> {{ __('employees.home.title') }} <span class="font-mono text-[12px] text-ink/50">{{ $expiring->count() }}</span></h2>
                <a href="{{ route('portal.employees.index', ['tab' => 'expiring']) }}" class="text-[12px] font-bold text-teal-deep hover:underline">{{ __('employees.actions.view_all') }}</a>
            </div>
            @if ($expiring->isEmpty())
                <p class="mt-2 text-[12.5px] text-ink/55"><i class="fa-solid fa-circle-check text-emerald"></i> {{ __('employees.home.empty', ['days' => $alertDays]) }}</p>
            @else
                <ul class="mt-3 divide-y divide-black/5">
                    @foreach ($expiring->take(5) as $item)
                        <li>
                            <a href="{{ route('portal.employees.show', $item['employee']) }}" class="flex flex-wrap items-center gap-3 py-2 hover:bg-canvas rounded-lg px-2">
                                <span class="font-bold text-[13px]">{{ $item['employee']->name }}</span>
                                <span class="text-[12px] text-ink/60">{{ $item['document'] }}</span>
                                <span class="ms-auto">@include('portal.employees.partials.standing', ['standing' => $item['standing'], 'text' => $item['date']->toDateString()])</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if ($safety)
        {{-- Food-safety data from the HACCP plans of the branch products (11_ClientCenter portalStats) --}}
        <section class="card p-5">
            <h2 class="font-extrabold">{{ __('portal.home.safety.heading', ['scope' => $branch?->name ?? __('product_plans.all_branches')]) }}</h2>
            <p class="text-[12px] text-ink/65 mt-0.5">{{ __('portal.home.safety.intro') }}</p>
            <div class="mt-3 grid grid-cols-2 lg:grid-cols-4 gap-3">
                <a href="{{ route('portal.plan-limits.index') }}" class="rounded-xl bg-canvas px-4 py-3 hover:bg-black/5"><p class="text-[11px] font-bold text-ink/65">{{ __('portal.home.safety.limits') }}</p><p class="font-mono text-2xl font-bold">{{ $safety['limits'] }}</p></a>
                <a href="{{ route('portal.plan-limits.index', ['temperature' => 1]) }}" class="rounded-xl bg-canvas px-4 py-3 hover:bg-black/5"><p class="text-[11px] font-bold text-ink/65">{{ __('portal.home.safety.temperature') }}</p><p class="font-mono text-2xl font-bold text-amber-deep">{{ $safety['temperature'] }}</p></a>
                <a href="{{ route('portal.plan-controls.index', ['class' => 'CCP']) }}" class="rounded-xl bg-canvas px-4 py-3 hover:bg-black/5"><p class="text-[11px] font-bold text-ink/65">{{ __('portal.home.safety.ccp') }}</p><p class="font-mono text-2xl font-bold text-rose">{{ $safety['ccp'] }}</p></a>
                <a href="{{ route('portal.plan-controls.index', ['class' => 'OPRP']) }}" class="rounded-xl bg-canvas px-4 py-3 hover:bg-black/5"><p class="text-[11px] font-bold text-ink/65">{{ __('portal.home.safety.oprp') }}</p><p class="font-mono text-2xl font-bold text-amber-deep">{{ $safety['oprp'] }}</p></a>
            </div>
            @if ($safety['sectors'] !== [])
                <div class="mt-3 flex flex-wrap gap-1.5">
                    @foreach ($safety['sectors'] as $sector)
                        <span class="px-2 py-1 rounded-md bg-teal-soft text-teal-deep text-[11.5px] font-bold">{{ $sector['name'] }} · <span class="font-mono">{{ $sector['count'] }}</span></span>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    <section>
        <h2 class="font-extrabold mb-3">{{ __('portal.home.modules_heading') }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach ($modules as $row)
                <div @class(['rounded-2xl border p-4', 'bg-white border-black/5 shadow-card' => $row['included'], 'bg-canvas border-dashed border-black/15' => ! $row['included']])>
                    <div class="flex items-center justify-between">
                        <span @class(['w-9 h-9 rounded-xl flex items-center justify-center', 'bg-brand-soft text-brand-deep' => $row['included'], 'bg-white text-ink/40' => ! $row['included']])><i class="fa-solid {{ $row['module']->icon() }}"></i></span>
                        @unless ($row['included'])<i class="fa-solid fa-lock text-ink/40"></i>@endunless
                    </div>
                    <p @class(['font-extrabold mt-2', 'text-ink/50' => ! $row['included']])>{{ $row['module']->label() }}</p>
                    <p @class(['text-[11.5px] mt-0.5', 'text-emerald-deep font-bold' => $row['included'], 'text-ink/55' => ! $row['included']])>
                        {{ $row['included'] ? __('portal.home.module_included') : __('portal.home.module_in_plan', ['plan' => $row['upgrade'] ?? '—']) }}
                    </p>
                </div>
            @endforeach
        </div>
    </section>
</x-layouts.portal>
