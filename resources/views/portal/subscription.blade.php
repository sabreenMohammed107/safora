@php
    use App\Services\PriceQuote;
@endphp

<x-layouts.portal :title="__('portal.subscription.heading')">
    <div>
        <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">SUBSCRIPTION</p>
        <h1 class="text-2xl font-extrabold mt-1">{{ __('portal.subscription.heading') }}</h1>
        <p class="text-sm text-ink/65 mt-1 max-w-2xl">{{ __('portal.subscription.intro') }}</p>
    </div>

    <div class="grid lg:grid-cols-3 gap-5 items-start">
        {{-- ───── Current plan + price ───── --}}
        <section class="card lg:col-span-2">
            <header class="px-5 py-4 border-b border-black/5 flex flex-wrap items-center gap-3">
                <div class="flex-1 min-w-0">
                    <p class="text-[11px] font-bold text-ink/60">{{ __('portal.subscription.current_plan') }}</p>
                    <h2 class="text-lg font-extrabold">{{ $plan->name }}</h2>
                </div>
                <span class="pill bg-teal-soft text-teal-deep">{{ __('common.cycles.'.$subscription->cycle->value) }}</span>
            </header>
            <div class="p-5 grid sm:grid-cols-2 gap-5 text-[13px]">
                <div>
                    <p class="lbl">{{ __('portal.subscription.period') }}</p>
                    <p class="mt-1 font-mono font-bold" dir="ltr">{{ $subscription->start_date->toDateString() }} → {{ $subscription->end_date->toDateString() }}</p>
                    <p @class(['text-[11.5px] mt-0.5', 'text-amber-deep font-bold' => $daysLeft <= 30, 'text-ink/55' => $daysLeft > 30])>{{ trans_choice('portal.home.days_left', $daysLeft, ['count' => $daysLeft]) }}</p>
                </div>
                <div>
                    <p class="lbl">{{ __('portal.subscription.price_heading') }}</p>
                    <dl class="mt-1 rounded-xl bg-canvas p-3 space-y-1.5">
                        <div class="flex justify-between"><dt class="text-ink/65">{{ __('admin.clients.price.base') }}</dt><dd class="font-mono">{{ PriceQuote::toDecimal($quote->basePrice) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink/65">{{ __('admin.clients.price.extra_branches', ['count' => $quote->extraBranches, 'price' => PriceQuote::toDecimal($quote->extraBranchPrice)]) }}</dt><dd class="font-mono">{{ PriceQuote::toDecimal($quote->extraBranchesTotal) }}</dd></div>
                        @if ($quote->discountAmount)
                            <div class="flex justify-between text-emerald-deep"><dt>{{ __('admin.clients.price.discount', ['percent' => $quote->discountPercent]) }}</dt><dd class="font-mono">−{{ PriceQuote::toDecimal($quote->discountAmount) }}</dd></div>
                        @endif
                        <div class="flex justify-between"><dt class="text-ink/65">{{ __('admin.clients.price.vat', ['percent' => $quote->vatRate * 100]) }}</dt><dd class="font-mono">{{ PriceQuote::toDecimal($quote->vatAmount) }}</dd></div>
                        <div class="flex justify-between border-t border-black/10 pt-1.5 font-extrabold"><dt>{{ __('admin.clients.price.total') }}</dt><dd class="font-mono">{{ PriceQuote::toDecimal($quote->total) }} {{ __('common.currency') }}</dd></div>
                    </dl>
                    <p class="mt-2 text-[11.5px] text-ink/60">
                        {{ __('accounts.branch.next_branch') }}:
                        <span @class(['font-mono font-bold', 'text-amber-deep' => $branchCost > 0, 'text-emerald-deep' => $branchCost === 0])>{{ $branchCost > 0 ? '+'.PriceQuote::toDecimal($branchCost) : '0.00' }} {{ __('common.currency') }}</span>
                    </p>
                </div>
            </div>
        </section>

        {{-- ───── Usage against limits ───── --}}
        <section class="card">
            <header class="px-5 py-4 border-b border-black/5"><h2 class="font-extrabold">{{ __('portal.subscription.usage_heading') }}</h2></header>
            <div class="p-5 space-y-4">
                @foreach ($usage as $key => ['used' => $used, 'limit' => $limit])
                    @php($atLimit = $limit !== null && $used >= $limit)
                    <div>
                        <div class="flex items-baseline justify-between text-[13px]">
                            <span class="font-bold">{{ __('portal.subscription.'.$key) }}</span>
                            <span class="font-mono font-extrabold">{{ $used }}<span class="text-ink/40 font-bold"> / {{ $limit ?? '∞' }}</span></span>
                        </div>
                        @if ($limit !== null)
                            <div class="mt-1.5 h-2 rounded-full bg-canvas overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $limit }}" aria-valuenow="{{ $used }}" aria-label="{{ __('portal.subscription.'.$key) }}">
                                <div @class(['h-full rounded-full', 'bg-rose' => $atLimit, 'bg-teal' => ! $atLimit]) style="width: {{ min(100, (int) round($used / $limit * 100)) }}%"></div>
                            </div>
                            @if ($atLimit)<p class="mt-1 text-[11px] font-bold text-rose-deep">{{ __('portal.subscription.at_limit') }}</p>@endif
                        @else
                            <p class="mt-0.5 text-[11px] text-ink/55">{{ __('portal.subscription.unlimited') }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    {{-- ───── Plans × modules ───── --}}
    <section class="card">
        <header class="px-5 py-4 border-b border-black/5">
            <h2 class="font-extrabold">{{ __('portal.subscription.compare_heading') }}</h2>
            <p class="text-[12px] text-ink/60 mt-0.5">{{ __('portal.subscription.compare_hint', ['count' => $usage['branches']['used'], 'cycle' => __('common.cycles.'.$subscription->cycle->value)]) }}</p>
        </header>
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[560px]">
                <thead>
                    <tr class="bg-canvas/60">
                        <th class="px-4 py-3 text-start text-[11px] font-extrabold text-ink/60">{{ __('admin.plans.sections.modules') }}</th>
                        @foreach ($plans as $option)
                            @php($isCurrent = $option->is($plan))
                            <th @class(['px-4 py-3 text-center', 'bg-brand-soft/60' => $isCurrent])>
                                <span class="block font-extrabold">{{ $option->name }}</span>
                                <span class="block font-mono text-[12px] text-ink/70 mt-0.5">{{ PriceQuote::toDecimal($planQuotes[$option->id]->total) }} {{ __('common.currency') }}</span>
                                @if ($isCurrent)<span class="mt-1 pill bg-brand text-white">{{ __('portal.subscription.your_plan') }}</span>@endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($modules as $module)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5"><i class="fa-solid {{ $module->icon() }} w-5 text-center text-ink/45 text-xs"></i> <span class="font-bold">{{ $module->label() }}</span></td>
                            @foreach ($plans as $option)
                                @php($has = $option->hasModule($module))
                                <td @class(['px-4 py-2.5 text-center', 'bg-brand-soft/30' => $option->is($plan)])>
                                    <i @class(['fa-solid', 'fa-circle-check text-emerald' => $has, 'fa-lock text-ink/30' => ! $has])
                                       aria-label="{{ $has ? __('common.active') : __('portal.nav.locked') }}"></i>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="px-5 py-3 border-t border-black/5 text-[12px] text-ink/65"><i class="fa-solid fa-circle-info text-teal"></i> {{ __('portal.subscription.upgrade_note') }}</p>
    </section>
</x-layouts.portal>
