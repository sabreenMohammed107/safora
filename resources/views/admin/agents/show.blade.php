{{-- One agent: details, referral link, client counts and their latest clients. --}}
<x-layouts.admin :title="$agent->name" :eyebrow="$agent->code" :heading="$agent->name" :intro="$agent->city">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.agents.index') }}" class="hover:text-ink">{{ __('agents.admin.title') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink truncate">{{ $agent->name }}</span>
    </x-slot:breadcrumbs>
    <x-slot:actions>
        <div class="flex flex-wrap items-center gap-2">
            <span @class(['pill text-[12px] px-3 py-1', 'bg-emerald-soft text-emerald-deep' => $agent->active, 'bg-canvas text-ink/55' => ! $agent->active])>{{ $agent->active ? __('common.active') : __('common.inactive') }}</span>
            <a href="{{ route('admin.agents.edit', $agent) }}" class="btn-ghost"><i class="fa-solid fa-pen"></i> {{ __('common.edit') }}</a>
            @include('partials.show-password', ['action' => route('admin.agents.password.show', $agent), 'label' => true])
            <form method="POST" action="{{ route('admin.agents.password', $agent) }}" onsubmit="return confirm(@js(__('accounts.password.confirm_reset', ['name' => $agent->name])))">
                @csrf
                <button type="submit" class="btn-ghost"><i class="fa-solid fa-key"></i> {{ __('accounts.password.reset') }}</button>
            </form>
            @include('partials.status-toggle', [
                'action' => route('admin.agents.status', $agent),
                'active' => $agent->active,
                'confirm' => __('agents.admin.confirm_deactivate', ['name' => $agent->name]),
            ])
        </div>
    </x-slot:actions>

    <div class="grid xl:grid-cols-3 gap-5">
        <div class="xl:col-span-2 space-y-5">
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5 flex items-center justify-between gap-2">
                    <h2 class="font-extrabold">{{ __('agents.admin.clients') }}</h2>
                    <a href="{{ route('admin.clients.index', ['agent' => $agent->id]) }}" class="text-[12px] font-bold text-teal-deep hover:underline">{{ __('agents.admin.all_clients') }}</a>
                </header>
                <div class="p-4 grid grid-cols-2 sm:grid-cols-5 gap-3">
                    @foreach ($counts as $status => $count)
                        <a href="{{ route('admin.clients.index', array_filter(['agent' => $agent->id, 'status' => $status === 'all' ? null : $status])) }}" class="rounded-xl bg-canvas p-3 hover:bg-canvas/70">
                            <p class="text-[11px] font-bold text-ink/55">{{ $status === 'all' ? __('common.all') : __('common.client_status.'.$status) }}</p>
                            <p class="mt-1 text-xl font-extrabold font-mono">{{ $count }}</p>
                        </a>
                    @endforeach
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-[13px] min-w-[620px]">
                        <thead>
                            <tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                                <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.company') }}</th>
                                <th class="px-4 py-2 text-start">{{ __('common.fields.category') }}</th>
                                <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.plan') }}</th>
                                <th class="px-4 py-2 text-start">{{ __('admin.clients.columns.status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($clients as $client)
                                <tr class="border-t border-black/5">
                                    <td class="px-4 py-2.5">
                                        <a href="{{ route('admin.clients.show', $client) }}" class="font-bold hover:text-teal-deep">{{ $client->company }}</a>
                                        <span class="block font-mono text-[11px] text-ink/55">{{ $client->code }} · {{ $client->registered_at->toDateString() }}</span>
                                    </td>
                                    <td class="px-4 py-2.5 text-[12.5px]">{{ $client->category?->name ?? '—' }}</td>
                                    <td class="px-4 py-2.5 text-[12.5px]">{{ $client->subscription?->plan->name ?? '—' }}</td>
                                    <td class="px-4 py-2.5"><x-client-status-badge :status="$client->status" /></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-8 text-center text-ink/55">{{ __('agents.admin.no_clients') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="space-y-5">
            <x-referral-link :agent="$agent" />

            <section class="card">
                <header class="px-5 py-4 border-b border-black/5 flex items-center justify-between gap-2">
                    <h2 class="font-extrabold">{{ __('agents.team.title') }} <span class="text-ink/45 font-mono text-[12px]">({{ $members->count() }})</span></h2>
                    <a href="{{ route('admin.mailbox.create', ['to' => 'agency:'.$agent->id]) }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-envelope"></i> {{ __('mailbox.write_to') }}</a>
                </header>
                <ul class="divide-y divide-black/5">
                    @forelse ($members as $member)
                        <li class="flex flex-wrap items-center gap-2 px-5 py-2.5">
                            <div class="min-w-0 flex-1">
                                <p class="font-bold text-[13px] truncate">{{ $member->name }}</p>
                                <p class="text-[11.5px] text-ink/55 font-mono truncate">{{ $member->email }}</p>
                            </div>
                            <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $member->active, 'bg-canvas text-ink/55' => ! $member->active])>{{ $member->active ? __('common.active') : __('common.inactive') }}</span>
                            @include('partials.show-password', ['action' => route('admin.agents.password.show', $member)])
                            @include('partials.status-toggle', [
                                'action' => route('admin.agents.status', $member),
                                'active' => $member->active,
                                'confirm' => __('agents.admin.confirm_deactivate', ['name' => $member->name]),
                            ])
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-[12.5px] text-ink/55">{{ __('agents.team.empty_admin') }}</li>
                    @endforelse
                </ul>
            </section>

            <section class="card">
                <header class="px-5 py-4 border-b border-black/5"><h2 class="font-extrabold">{{ __('agents.admin.details') }}</h2></header>
                <dl class="p-5 space-y-3 text-[13px]">
                    <div><dt class="lbl">{{ __('common.fields.email') }}</dt><dd class="mt-1 font-mono font-bold break-all">{{ $agent->email }}</dd></div>
                    <div><dt class="lbl">{{ __('common.fields.phone') }}</dt><dd class="mt-1 font-mono font-bold" dir="ltr">{{ $agent->phone ?? '—' }}</dd></div>
                    <div><dt class="lbl">{{ __('agents.fields.city') }}</dt><dd class="mt-1 font-bold">{{ $agent->city ?? '—' }}</dd></div>
                    <div><dt class="lbl">{{ __('admin.clients.columns.last_login') }}</dt><dd class="mt-1 font-bold">{{ $agent->last_login_at?->diffForHumans() ?? '—' }}</dd></div>
                    @if ($agent->notes)
                        <div><dt class="lbl">{{ __('agents.fields.notes') }}</dt><dd class="mt-1 whitespace-pre-line">{{ $agent->notes }}</dd></div>
                    @endif
                </dl>
            </section>
        </div>
    </div>
</x-layouts.admin>
