@php
    use App\Enums\ClientStatus;
    use App\Services\PriceQuote;

    $subscription = $client->subscription;
    $activeBranches = $client->branches->where('active', true)->count();
@endphp

{{-- One of the agent's clients: details, status, subscription, and its branches and portal users. --}}
<x-layouts.agent :title="$client->company" :eyebrow="$client->code" :heading="$client->company">
    <x-slot:breadcrumbs>
        <a href="{{ route('agent.clients.index') }}" class="hover:text-ink">{{ __('agents.area.clients') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink truncate">{{ $client->company }}</span>
    </x-slot:breadcrumbs>
    <x-slot:actions>
        <div class="flex flex-wrap items-center gap-2">
            @if ($client->status === \App\Enums\ClientStatus::Active)
                <a href="{{ route('agent.mailbox.create', ['to' => 'client:'.$client->id]) }}" class="btn-ghost"><i class="fa-solid fa-envelope"></i> {{ __('mailbox.write_to') }}</a>
            @endif
            <x-client-status-badge :status="$client->status" class="text-[12px] px-3 py-1" />
            @if ($client->status === ClientStatus::Active)
                <form method="POST" action="{{ route('agent.clients.portal', $client) }}">
                    @csrf
                    <button type="submit" class="btn-primary" title="{{ __('agents.portal.hint') }}"><i class="fa-solid fa-right-to-bracket rtl:rotate-180"></i> {{ __('agents.portal.open') }}</button>
                </form>
            @endif
        </div>
    </x-slot:actions>

    @if ($client->status === ClientStatus::Pending)
        <p class="rounded-xl bg-amber-soft text-amber-deep px-4 py-3 text-[13px] font-bold"><i class="fa-solid fa-hourglass-half"></i> {{ __('agents.clients.pending_note') }}</p>
    @elseif ($client->status_reason && in_array($client->status, [ClientStatus::Rejected, ClientStatus::Suspended], true))
        <p class="rounded-xl bg-rose-soft text-rose-deep px-4 py-3 text-[13px] font-bold">
            <i class="fa-solid fa-circle-exclamation"></i> {{ __('admin.clients.reason_label.'.$client->status->value) }}: {{ $client->status_reason }}
        </p>
    @endif

    <div class="grid xl:grid-cols-3 gap-5">
        <div class="xl:col-span-2 space-y-5">
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5"><h2 class="font-extrabold">{{ __('admin.clients.sections.company') }}</h2></header>
                <dl class="p-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-4 text-[13px]">
                    @foreach ([
                        'cr_number' => [$client->cr_number, true],
                        'category' => [$client->category?->name ?? '—', false],
                        'contact_name' => [$client->contact_name, false],
                        'phone' => [$client->phone ?? '—', true],
                        'email' => [$client->email, true],
                        'registered_at' => [$client->registered_at->toDateString(), true],
                    ] as $field => [$value, $mono])
                        <div>
                            <dt class="lbl">{{ __('common.fields.'.$field) }}</dt>
                            <dd @class(['mt-1 font-bold', 'font-mono' => $mono]) @if ($mono) dir="ltr" @endif>{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            {{-- ───── Branches ───── --}}
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5 flex items-center justify-between">
                    <h2 class="font-extrabold">{{ __('admin.clients.sections.branches') }} <span class="font-mono text-xs text-ink/50">{{ $activeBranches }}/{{ $client->branches->count() }}</span></h2>
                    <a href="{{ route('agent.clients.branches.create', $client) }}" class="btn-ghost"><i class="fa-solid fa-plus"></i> {{ __('accounts.branch.new') }}</a>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full text-[13px]">
                        <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.code') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.branch') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.manager') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.users') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.status') }}</th>
                            <th class="px-4 py-2"></th>
                        </tr></thead>
                        <tbody>
                            @forelse ($client->branches as $branch)
                                <tr class="border-t border-black/5">
                                    <td class="px-4 py-2.5 font-mono text-[12px]">{{ $branch->code }}</td>
                                    <td class="px-4 py-2.5 font-bold">{{ $branch->name }}<span class="block text-[11px] font-normal text-ink/55">{{ $branch->city }}</span></td>
                                    <td class="px-4 py-2.5">{{ $branch->manager ?? '—' }}</td>
                                    <td class="px-4 py-2.5 font-mono">{{ $branch->users_count }}</td>
                                    <td class="px-4 py-2.5">
                                        <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $branch->active, 'bg-canvas text-ink/55' => ! $branch->active])>{{ $branch->active ? __('common.active') : __('common.inactive') }}</span>
                                    </td>
                                    <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                        <a href="{{ route('agent.clients.branches.edit', [$client, $branch]) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                                        @include('partials.status-toggle', [
                                            'action' => route('agent.clients.branches.status', [$client, $branch]),
                                            'active' => $branch->active,
                                            'confirm' => __('accounts.status.confirm_deactivate_branch', ['name' => $branch->name]),
                                        ])
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-6 text-center text-ink/55">{{ __('admin.clients.no_branches') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- ───── Users ───── --}}
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5 flex items-center justify-between">
                    <h2 class="font-extrabold">{{ __('admin.clients.sections.users') }} <span class="font-mono text-xs text-ink/50">{{ $client->users->count() }}</span></h2>
                    <a href="{{ route('agent.clients.users.create', $client) }}" class="btn-ghost"><i class="fa-solid fa-user-plus"></i> {{ __('portal.team.new_member') }}</a>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full text-[13px]">
                        <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                            <th class="px-4 py-2 text-start">{{ __('common.fields.name') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.role') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.branch') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.status') }}</th>
                            <th class="px-4 py-2"></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($client->users as $user)
                                <tr class="border-t border-black/5">
                                    <td class="px-4 py-2.5"><span class="font-bold">{{ $user->name }}</span><span class="block font-mono text-[11px] text-ink/55">{{ $user->email }}</span></td>
                                    <td class="px-4 py-2.5 whitespace-nowrap">{{ $user->roleLabel() }}</td>
                                    <td class="px-4 py-2.5 whitespace-nowrap">{{ $user->branch?->name ?? __('portal.branches.all') }}</td>
                                    <td class="px-4 py-2.5">
                                        <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $user->active, 'bg-canvas text-ink/55' => ! $user->active])>{{ $user->active ? __('common.active') : __('common.inactive') }}</span>
                                        @if ($user->must_change_password)
                                            <span class="pill bg-amber-soft text-amber-deep mt-1" title="{{ __('accounts.password.pending_change') }}"><i class="fa-solid fa-key text-[9px]"></i> {{ __('accounts.password.temporary') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                        <a href="{{ route('agent.clients.users.edit', [$client, $user]) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                                        <form method="POST" action="{{ route('agent.clients.users.password', [$client, $user]) }}" class="inline"
                                              onsubmit="return confirm(@js(__('accounts.password.confirm_reset', ['name' => $user->name])))">
                                            @csrf
                                            <button type="submit" class="btn-ghost px-2.5!" title="{{ __('accounts.password.reset') }}" aria-label="{{ __('accounts.password.reset') }}"><i class="fa-solid fa-key"></i></button>
                                        </form>
                                        @include('partials.status-toggle', [
                                            'action' => route('agent.clients.users.status', [$client, $user]),
                                            'active' => $user->active,
                                            'confirm' => __('accounts.status.confirm_deactivate_user', ['name' => $user->name]),
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            @include('partials.employees-overview', ['overview' => $employeeOverview])

            @if ($monitoringOverview)
                @include('partials.monitoring-overview', ['overview' => $monitoringOverview])
            @endif
        </div>

        <div class="space-y-5">
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5"><h2 class="font-extrabold">{{ __('admin.clients.sections.subscription') }}</h2></header>
                @if ($subscription && $quote)
                    <div class="p-5 space-y-3 text-[13px]">
                        <div class="flex items-center justify-between">
                            <p class="font-extrabold text-base">{{ $subscription->plan->name }}</p>
                            <span class="pill bg-teal-soft text-teal-deep">{{ __('common.cycles.'.$subscription->cycle->value) }}</span>
                        </div>
                        <p class="text-ink/65 font-mono text-[12px]">{{ $subscription->start_date->toDateString() }} → <span @class(['text-rose font-bold' => $subscription->isExpired()])>{{ $subscription->end_date->toDateString() }}</span></p>
                        <dl class="rounded-xl bg-canvas p-3 space-y-1.5">
                            <div class="flex justify-between"><dt class="text-ink/65">{{ __('admin.clients.price.base') }}</dt><dd class="font-mono">{{ PriceQuote::toDecimal($quote->basePrice) }}</dd></div>
                            <div class="flex justify-between"><dt class="text-ink/65">{{ __('admin.clients.price.extra_branches', ['count' => $quote->extraBranches, 'price' => PriceQuote::toDecimal($quote->extraBranchPrice)]) }}</dt><dd class="font-mono">{{ PriceQuote::toDecimal($quote->extraBranchesTotal) }}</dd></div>
                            @if ($quote->discountAmount)
                                <div class="flex justify-between text-emerald-deep"><dt>{{ __('admin.clients.price.discount', ['percent' => $quote->discountPercent]) }}</dt><dd class="font-mono">−{{ PriceQuote::toDecimal($quote->discountAmount) }}</dd></div>
                            @endif
                            <div class="flex justify-between"><dt class="text-ink/65">{{ __('admin.clients.price.vat', ['percent' => $quote->vatRate * 100]) }}</dt><dd class="font-mono">{{ PriceQuote::toDecimal($quote->vatAmount) }}</dd></div>
                            <div class="flex justify-between border-t border-black/10 pt-1.5 font-extrabold"><dt>{{ __('admin.clients.price.total') }}</dt><dd class="font-mono">{{ PriceQuote::toDecimal($quote->total) }} {{ __('common.currency') }}</dd></div>
                        </dl>
                    </div>
                @elseif ($client->requestedPlan)
                    <div class="p-5 text-[13px] space-y-1">
                        <p class="lbl">{{ __('agents.requested_plan') }}</p>
                        <p class="font-extrabold text-base">{{ $client->requestedPlan->name }}</p>
                        @if ($client->requested_cycle)
                            <p class="text-ink/65">{{ __('common.cycles.'.$client->requested_cycle->value) }}</p>
                        @endif
                        <p class="text-[11.5px] text-amber-deep font-bold pt-1">{{ __('agents.clients.plan_after_approval') }}</p>
                    </div>
                @else
                    <p class="p-5 text-sm text-ink/55">{{ __('admin.clients.no_subscription') }}</p>
                @endif
            </section>

            <section class="card">
                <header class="px-5 py-4 border-b border-black/5"><h2 class="font-extrabold">{{ __('admin.clients.sections.documents') }}</h2></header>
                <ul class="p-3 space-y-1.5 text-[13px]">
                    @forelse ($client->documents as $document)
                        <li class="flex items-center gap-2 rounded-lg bg-canvas px-3 py-2">
                            <i class="fa-regular fa-file-lines text-ink/45"></i>
                            <span class="flex-1 min-w-0 truncate font-bold">{{ $document->original_name }}</span>
                            <span class="font-mono text-[11px] text-ink/55">{{ $document->readableSize() }}</span>
                        </li>
                    @empty
                        <li class="px-2 py-3 text-ink/55">{{ __('admin.clients.no_documents') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-layouts.agent>
