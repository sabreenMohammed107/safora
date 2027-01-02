@php
    use App\Enums\ClientStatus;
    use App\Services\PriceQuote;

    $subscription = $client->subscription;
@endphp

<x-layouts.admin :title="$client->company" :eyebrow="$client->code" :heading="$client->company">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.dashboard') }}" class="hover:text-ink">{{ __('admin.nav.dashboard') }}</a>
        <span class="text-ink/30">/</span>
        <a href="{{ route('admin.clients.index') }}" class="hover:text-ink">{{ __('admin.nav.clients') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink truncate">{{ $client->company }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <div class="flex flex-wrap items-center gap-2">
            @if ($client->status === \App\Enums\ClientStatus::Active)
                <a href="{{ route('admin.mailbox.create', ['to' => 'client:'.$client->id]) }}" class="btn-ghost"><i class="fa-solid fa-envelope"></i> {{ __('mailbox.write_to') }}</a>
            @endif
            <x-client-status-badge :status="$client->status" class="text-[12px] px-3 py-1" />
            @if (auth('admin')->user()->can('clients.impersonate'))
                <form method="POST" action="{{ route('admin.clients.impersonate', $client) }}">
                    @csrf
                    <button type="submit" class="btn-ghost"><i class="fa-solid fa-user-secret"></i> {{ __('admin.clients.impersonate') }}</button>
                </form>
            @endif
        </div>
    </x-slot:actions>

    <div class="grid xl:grid-cols-3 gap-5">
        <div class="xl:col-span-2 space-y-5">

            {{-- ───── Review / status actions ───── --}}
            @if ($client->status === ClientStatus::Pending && auth('admin')->user()->can('clients.approve'))
                <section class="card border-brand/40" x-data="{ mode: @js($errors->has('reason') ? 'reject' : 'approve') }">
                    <header class="px-5 py-4 border-b border-black/5 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-extrabold"><i class="fa-solid fa-clipboard-check text-brand-deep"></i> {{ __('admin.clients.review_heading') }}</h2>
                        <div class="inline-flex p-1 rounded-xl bg-canvas" role="tablist">
                            <button type="button" role="tab" @click="mode = 'approve'" :aria-selected="(mode === 'approve').toString()" class="px-3 py-1.5 rounded-lg text-[12px] font-bold" :class="mode === 'approve' ? 'bg-white shadow-sm' : 'text-ink/60'">{{ __('admin.clients.approve') }}</button>
                            <button type="button" role="tab" @click="mode = 'reject'" :aria-selected="(mode === 'reject').toString()" class="px-3 py-1.5 rounded-lg text-[12px] font-bold" :class="mode === 'reject' ? 'bg-white shadow-sm' : 'text-ink/60'">{{ __('admin.clients.reject') }}</button>
                        </div>
                    </header>

                    @if ($client->requestedPlan || $client->requested_cycle)
                        <p x-show="mode === 'approve'" class="mx-5 mt-5 rounded-xl bg-brand-soft px-4 py-3 text-[13px] font-bold text-brand-deep">
                            <i class="fa-solid fa-hand-pointer"></i>
                            {{ __('admin.clients.client_choice', ['plan' => $client->requestedPlan?->name ?? '—', 'cycle' => $client->requested_cycle ? __('common.cycles.'.$client->requested_cycle->value) : '—']) }}
                        </p>
                    @endif
                    <form x-show="mode === 'approve'" method="POST" action="{{ route('admin.clients.approve', $client) }}" class="p-5 grid sm:grid-cols-2 gap-4">
                        @csrf
                        <label class="block">
                            <span class="lbl">{{ __('admin.clients.fields.plan') }} *</span>
                            <select name="plan_id" required class="fld">
                                @foreach ($plans as $plan)
                                    <option value="{{ $plan->id }}" @selected(old('plan_id', $client->requested_plan_id) == $plan->id)>{{ $plan->name }} — {{ number_format((float) $plan->price_monthly) }} {{ __('common.currency') }}/{{ __('common.cycles.monthly') }}</option>
                                @endforeach
                            </select>
                            @error('plan_id')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('admin.clients.fields.cycle') }} *</span>
                            <select name="cycle" required class="fld">
                                @foreach ($cycles as $cycle)
                                    <option value="{{ $cycle->value }}" @selected(old('cycle', $client->requested_cycle?->value) === $cycle->value)>{{ __('common.cycles.'.$cycle->value) }}</option>
                                @endforeach
                            </select>
                            @error('cycle')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('admin.clients.fields.start_date') }} *</span>
                            <input type="date" name="start_date" value="{{ old('start_date', today()->toDateString()) }}" required class="fld font-mono">
                            @error('start_date')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('admin.clients.fields.discount') }}</span>
                            <input type="number" name="discount" min="0" max="100" step="0.01" value="{{ old('discount', 0) }}" class="fld font-mono">
                            @error('discount')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <div class="sm:col-span-2 flex items-center justify-between gap-3">
                            <p class="text-[12px] text-ink/60">{{ __($client->source === \App\Enums\ClientSource::Admin ? 'admin.clients.approve_hint_admin' : 'admin.clients.approve_hint', ['email' => $client->owner?->email ?? $client->email]) }}</p>
                            <button type="submit" class="btn-primary"><i class="fa-solid fa-circle-check"></i> {{ __('admin.clients.approve_submit') }}</button>
                        </div>
                    </form>

                    <form x-show="mode === 'reject'" x-cloak method="POST" action="{{ route('admin.clients.reject', $client) }}" class="p-5 space-y-3">
                        @csrf
                        <label class="block">
                            <span class="lbl">{{ __('admin.clients.fields.reject_reason') }} *</span>
                            <textarea name="reason" rows="3" required class="fld">{{ old('reason') }}</textarea>
                            @error('reason')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <div class="flex justify-end"><button type="submit" class="btn-danger"><i class="fa-solid fa-circle-xmark"></i> {{ __('admin.clients.reject_submit') }}</button></div>
                    </form>
                </section>
            @elseif ($client->status === ClientStatus::Active && auth('admin')->user()->can('clients.suspend'))
                <details class="card group" @if ($errors->has('reason')) open @endif>
                    <summary class="px-5 py-4 flex items-center gap-2 cursor-pointer font-extrabold text-rose-deep">
                        <i class="fa-solid fa-ban"></i> {{ __('admin.clients.suspend') }}
                        <i class="fa-solid fa-chevron-down ms-auto text-xs text-ink/40 group-open:rotate-180 transition"></i>
                    </summary>
                    <form method="POST" action="{{ route('admin.clients.suspend', $client) }}" class="px-5 pb-5 space-y-3">
                        @csrf
                        <label class="block">
                            <span class="lbl">{{ __('admin.clients.fields.suspend_reason') }} *</span>
                            <textarea name="reason" rows="2" required class="fld">{{ old('reason') }}</textarea>
                            @error('reason')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <div class="flex justify-end"><button type="submit" class="btn-danger">{{ __('admin.clients.suspend_submit') }}</button></div>
                    </form>
                </details>
            @elseif (in_array($client->status, [ClientStatus::Suspended, ClientStatus::Rejected], true))
                <section @class(['rounded-2xl px-5 py-4 flex flex-wrap items-center gap-3', 'bg-rose-soft text-rose-deep' => $client->status === ClientStatus::Suspended, 'bg-canvas text-ink/70 border border-black/5' => $client->status === ClientStatus::Rejected])>
                    <i class="fa-solid {{ $client->status === ClientStatus::Suspended ? 'fa-ban' : 'fa-circle-xmark' }}"></i>
                    <p class="text-[13px] font-bold flex-1">{{ __('admin.clients.reason_label.'.$client->status->value) }}: {{ $client->status_reason ?: '—' }}</p>
                    @if ($client->status === ClientStatus::Suspended && auth('admin')->user()->can('clients.suspend'))
                        <form method="POST" action="{{ route('admin.clients.reactivate', $client) }}">
                            @csrf
                            <button type="submit" class="btn-dark"><i class="fa-solid fa-rotate-left"></i> {{ __('admin.clients.reactivate') }}</button>
                        </form>
                    @endif
                </section>
            @endif

            {{-- ───── Company ───── --}}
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
                    <div>
                        <dt class="lbl">{{ __('admin.clients.source') }}</dt>
                        <dd class="mt-1 font-bold"><i class="fa-solid {{ $client->source->icon() }} text-ink/45 text-[11px]"></i> {{ $client->source->label() }}</dd>
                    </div>
                    @if ($client->agent)
                        <div>
                            <dt class="lbl">{{ __('agents.columns.agent') }}</dt>
                            <dd class="mt-1 font-bold">
                                @can('agents.manage')
                                    <a href="{{ route('admin.agents.show', $client->agent) }}" class="hover:text-teal-deep">{{ $client->agent->name }}</a>
                                @else
                                    {{ $client->agent->name }}
                                @endcan
                                <span class="font-mono text-[11px] text-ink/55">{{ $client->agent->code }}</span>
                            </dd>
                        </div>
                    @endif
                    @if ($client->requestedPlan)
                        <div>
                            <dt class="lbl">{{ __('agents.requested_plan') }}</dt>
                            <dd class="mt-1 font-bold">{{ $client->requestedPlan->name }}@if ($client->requested_cycle) · {{ __('common.cycles.'.$client->requested_cycle->value) }}@endif</dd>
                        </div>
                    @endif
                </dl>
            </section>

            {{-- ───── Branches ───── --}}
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5 flex items-center justify-between">
                    <h2 class="font-extrabold">{{ __('admin.clients.sections.branches') }} <span class="font-mono text-xs text-ink/50">{{ $activeBranches }}/{{ $client->branches->count() }}</span></h2>
                    <div class="flex flex-wrap items-center gap-3">
                        @if ($subscription && $activeBranches > $subscription->plan->included_branches)
                            <span class="text-[11.5px] font-bold text-amber-deep"><i class="fa-solid fa-circle-info"></i> {{ __('admin.clients.extra_branch_note', ['count' => $activeBranches - $subscription->plan->included_branches]) }}</span>
                        @endif
                        @can('clients.accounts')
                            <a href="{{ route('admin.clients.branches.create', $client) }}" class="btn-ghost"><i class="fa-solid fa-plus"></i> {{ __('accounts.branch.new') }}</a>
                        @endcan
                    </div>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full text-[13px]">
                        <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.code') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.branch') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.manager') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.users') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.products') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.custom_plans') }}</th>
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
                                    <td class="px-4 py-2.5 font-mono">{{ $branch->products_count }}</td>
                                    <td class="px-4 py-2.5">
                                        @if ($branch->product_plans_count)
                                            <span class="pill bg-brand-soft text-brand-deep"><i class="fa-solid fa-code-branch text-[9px]"></i> <span class="font-mono">{{ $branch->product_plans_count }}</span></span>
                                        @else
                                            <span class="font-mono text-ink/40">0</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $branch->active, 'bg-canvas text-ink/55' => ! $branch->active])>{{ $branch->active ? __('common.active') : __('common.inactive') }}</span>
                                    </td>
                                    <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                        @can('clients.accounts')
                                            <a href="{{ route('admin.clients.branches.edit', [$client, $branch]) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                                            @include('partials.status-toggle', [
                                                'action' => route('admin.clients.branches.status', [$client, $branch]),
                                                'active' => $branch->active,
                                                'confirm' => __('accounts.status.confirm_deactivate_branch', ['name' => $branch->name]),
                                            ])
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-6 text-center text-ink/55">{{ __('admin.clients.no_branches') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- ───── Users ───── --}}
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5 flex items-center justify-between">
                    <h2 class="font-extrabold">{{ __('admin.clients.sections.users') }} <span class="font-mono text-xs text-ink/50">{{ $client->users->count() }}</span></h2>
                    @can('clients.accounts')
                        <a href="{{ route('admin.clients.users.create', $client) }}" class="btn-ghost"><i class="fa-solid fa-user-plus"></i> {{ __('portal.team.new_member') }}</a>
                    @endcan
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full text-[13px]">
                        <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                            <th class="px-4 py-2 text-start">{{ __('common.fields.name') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.role') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.branch') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.last_login') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.status') }}</th>
                            <th class="px-4 py-2"></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($client->users as $user)
                                <tr class="border-t border-black/5">
                                    <td class="px-4 py-2.5">
                                        <span class="font-bold">{{ $user->name }}</span><span class="block font-mono text-[11px] text-ink/55">{{ $user->email }}</span>
                                        @can('clients.accounts')
                                            @include('partials.show-password', ['action' => route('admin.clients.users.password.show', [$client, $user])])
                                        @endcan
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap">{{ $user->roleLabel() }}</td>
                                    <td class="px-4 py-2.5 whitespace-nowrap">{{ $user->branch?->name ?? __('portal.branches.all') }}</td>
                                    <td class="px-4 py-2.5 text-[12px] text-ink/65 whitespace-nowrap">{{ $user->last_login_at?->diffForHumans() ?? '—' }}</td>
                                    <td class="px-4 py-2.5">
                                        <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $user->active, 'bg-canvas text-ink/55' => ! $user->active])>{{ $user->active ? __('common.active') : __('common.inactive') }}</span>
                                        @if ($user->must_change_password)
                                            <span class="pill bg-amber-soft text-amber-deep mt-1" title="{{ __('accounts.password.pending_change') }}"><i class="fa-solid fa-key text-[9px]"></i> {{ __('accounts.password.temporary') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                        @can('clients.accounts')
                                            <a href="{{ route('admin.clients.users.edit', [$client, $user]) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                                            <form method="POST" action="{{ route('admin.clients.users.password', [$client, $user]) }}" class="inline"
                                                  onsubmit="return confirm(@js(__('accounts.password.confirm_reset', ['name' => $user->name])))">
                                                @csrf
                                                <button type="submit" class="btn-ghost px-2.5!" title="{{ __('accounts.password.reset') }}" aria-label="{{ __('accounts.password.reset') }}"><i class="fa-solid fa-key"></i></button>
                                            </form>
                                            @include('partials.status-toggle', [
                                                'action' => route('admin.clients.users.status', [$client, $user]),
                                                'active' => $user->active,
                                                'confirm' => __('accounts.status.confirm_deactivate_user', ['name' => $user->name]),
                                            ])
                                        @endcan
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

            {{-- ───── Documents ───── --}}
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5"><h2 class="font-extrabold">{{ __('admin.clients.sections.documents') }}</h2></header>
                <ul class="divide-y divide-black/5">
                    @forelse ($client->documents as $document)
                        <li class="px-5 py-3 flex items-center gap-3">
                            <i @class(['fa-solid text-lg', 'fa-file-pdf text-rose' => $document->mime_type === 'application/pdf', 'fa-file-image text-teal' => $document->mime_type !== 'application/pdf'])></i>
                            <span class="flex-1 min-w-0">
                                <span class="block font-bold truncate">{{ $document->original_name }}</span>
                                <span class="block text-[11px] text-ink/55 font-mono">{{ $document->readableSize() }} · {{ $document->created_at->toDateString() }}</span>
                            </span>
                            @can('clients.documents')
                                <a href="{{ route('admin.clients.documents.show', [$client, $document]) }}" class="btn-ghost"><i class="fa-solid fa-download"></i> {{ __('common.download') }}</a>
                            @endcan
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-ink/55">{{ __('admin.clients.no_documents') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <div class="space-y-5">
            {{-- ───── Subscription ───── --}}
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

                        {{-- Payment: the portal opens once paid (client's confirmation or an admin's record). --}}
                        @if ($subscription->isPaid())
                            <div class="rounded-xl bg-emerald-soft px-3 py-2.5 text-emerald-deep">
                                <p class="font-extrabold"><i class="fa-solid fa-circle-check"></i> {{ __('admin.clients.payment.paid', ['date' => $subscription->paid_at->toDateString()]) }}</p>
                                <p class="mt-0.5 text-[12px]">
                                    {{ $subscription->payment_method?->label() }}
                                    @if ($subscription->paid_amount) · <span class="font-mono">{{ $subscription->paid_amount }} {{ __('common.currency') }}</span>@endif
                                    @if ($subscription->payment_reference) · {{ __('admin.clients.payment.reference') }}: <span class="font-mono">{{ $subscription->payment_reference }}</span>@endif
                                </p>
                            </div>
                        @else
                            <div class="rounded-xl bg-amber-soft px-3 py-2.5 text-amber-deep" x-data="{ open: @js($errors->has('payment_reference')) }">
                                <p class="font-extrabold"><i class="fa-solid fa-hourglass-half"></i> {{ __('admin.clients.payment.awaiting') }}</p>
                                <p class="mt-0.5 text-[12px]">{{ __('admin.clients.payment.awaiting_hint', ['reference' => $subscription->transferReference()]) }}</p>
                                @can('clients.approve')
                                    <button type="button" x-show="!open" @click="open = true" class="btn-ghost mt-2 text-[12px]"><i class="fa-solid fa-money-bill-transfer"></i> {{ __('admin.clients.payment.record') }}</button>
                                    <form x-show="open" x-cloak method="POST" action="{{ route('admin.clients.payment', $client) }}" class="mt-2 space-y-2">
                                        @csrf
                                        <input name="payment_reference" value="{{ old('payment_reference') }}" maxlength="64" placeholder="{{ __('admin.clients.payment.reference_placeholder') }}" class="fld bg-white font-mono" dir="ltr">
                                        @error('payment_reference')<p class="fld-error">{{ $message }}</p>@enderror
                                        <button type="submit" class="btn-primary w-full"><i class="fa-solid fa-circle-check"></i> {{ __('admin.clients.payment.record_submit') }}</button>
                                    </form>
                                @endcan
                            </div>
                        @endif
                    </div>
                @else
                    <p class="p-5 text-sm text-ink/55">{{ __('admin.clients.no_subscription') }}</p>
                @endif
            </section>

            {{-- ───── Sectors ───── --}}
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-extrabold">{{ __('admin.clients.sections.sectors') }} <span class="font-mono text-xs text-ink/50">({{ $allowedSectorCount }})</span></h2>
                        <span class="text-[11.5px] text-ink/60">{{ trans_choice('admin.clients.sectors.products_in_list', $clientProductCount, ['count' => $clientProductCount]) }}</span>
                    </div>
                    <p class="text-[11.5px] text-ink/65 mt-1">
                        <i class="fa-solid fa-lock text-[9px]"></i> {{ __('admin.clients.sectors.legend.category') }}
                        · <span class="text-teal-deep font-bold">+ {{ __('admin.clients.sectors.legend.granted') }}</span>
                        · <span class="text-brand-deep font-bold">{{ __('admin.clients.sectors.legend.added') }}</span>
                    </p>
                </header>
                <div class="p-5 space-y-3">
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($client->category?->sectors ?? [] as $sector)
                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-canvas text-[12px] font-bold" title="{{ __('admin.clients.sector_inherited') }}"><i class="fa-solid fa-lock text-[9px] text-ink/45"></i>{{ $sector->name }}</span>
                        @endforeach
                        @foreach ($client->extraSectors as $sector)
                            @php($granted = $sector->pivot->source === \App\Enums\SectorSource::Granted)
                            <span @class(['inline-flex items-center gap-1 px-2 py-1 rounded-md text-[12px] font-bold', 'bg-teal-soft text-teal-deep' => $granted, 'bg-brand-soft text-brand-deep' => ! $granted])
                                  title="{{ __('admin.clients.sectors.legend.'.$sector->pivot->source->value) }}">
                                <i class="fa-solid {{ $granted ? 'fa-plus' : 'fa-user' }} text-[9px]"></i>{{ $sector->name }}
                                @can('clients.sectors')
                                    <form method="POST" action="{{ route('admin.clients.sectors.destroy', [$client, $sector]) }}" class="inline"
                                          onsubmit="return confirm(@js(__('admin.clients.sectors.confirm_revoke', ['name' => $sector->name])))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="ms-0.5 opacity-60 hover:opacity-100" aria-label="{{ __('admin.clients.sectors.revoke', ['name' => $sector->name]) }}"><i class="fa-solid fa-xmark text-[10px]"></i></button>
                                    </form>
                                @endcan
                            </span>
                        @endforeach
                    </div>

                    @can('clients.sectors')
                        @if ($grantableSectors->isNotEmpty())
                            <form method="POST" action="{{ route('admin.clients.sectors.store', $client) }}" class="flex gap-2" x-data="{ pick: '' }">
                                @csrf
                                <select name="sector_id" x-model="pick" class="fld mt-0! flex-1" aria-label="{{ __('admin.clients.sectors.grant_placeholder') }}">
                                    <option value="">{{ __('admin.clients.sectors.grant_placeholder') }}</option>
                                    @foreach ($grantableSectors as $sector)
                                        <option value="{{ $sector->id }}">{{ $sector->name }} ({{ trans_choice('admin.clients.sectors.product_count', $sector->products_count, ['count' => $sector->products_count]) }})</option>
                                    @endforeach
                                </select>
                                <button type="submit" :disabled="!pick" class="px-4 rounded-lg bg-teal text-white text-[12px] font-bold disabled:opacity-40">{{ __('admin.clients.sectors.grant') }}</button>
                            </form>
                            @error('sector_id')<p class="fld-error">{{ $message }}</p>@enderror
                        @endif
                    @endcan
                </div>
            </section>

            {{-- ───── Activity ───── --}}
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5"><h2 class="font-extrabold">{{ __('admin.clients.sections.activity') }}</h2></header>
                <ol class="p-5 space-y-3">
                    @forelse ($client->activityLogs as $log)
                        <li class="flex gap-3 text-[12.5px]">
                            <span class="mt-1.5 w-2 h-2 shrink-0 rounded-full bg-teal"></span>
                            <span>
                                <span class="block font-bold">{{ $log->description() }}</span>
                                <span class="block text-[11px] text-ink/55">{{ $log->actorLabel() }} · <span class="font-mono">{{ $log->created_at->format('Y-m-d H:i') }}</span></span>
                            </span>
                        </li>
                    @empty
                        <li class="text-sm text-ink/55">{{ __('admin.clients.no_activity') }}</li>
                    @endforelse
                </ol>
            </section>
        </div>
    </div>
</x-layouts.admin>
