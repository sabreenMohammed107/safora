{{-- The agent's own clients. --}}
<x-layouts.agent :title="__('agents.area.clients')" eyebrow="MY CLIENTS" :heading="__('agents.area.clients')" :intro="__('agents.clients.intro')">
    <x-slot:actions>
        <a href="{{ route('agent.clients.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('agents.area.new_client') }}</a>
    </x-slot:actions>

    <section class="card">
        <form method="GET" action="{{ route('agent.clients.index') }}" class="p-3 border-b border-black/5 flex flex-wrap items-center gap-2">
            <div class="inline-flex flex-wrap p-1 rounded-xl bg-canvas" role="tablist">
                @foreach ([null, ...\App\Enums\ClientStatus::cases()] as $tab)
                    @php($selected = $status === $tab)
                    <a href="{{ route('agent.clients.index', array_filter(['status' => $tab?->value, 'q' => $search ?: null])) }}"
                       role="tab" aria-selected="{{ $selected ? 'true' : 'false' }}"
                       @class(['flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[12px] font-bold transition', 'bg-white shadow-sm text-ink' => $selected, 'text-ink/65 hover:text-ink' => ! $selected])>
                        {{ $tab ? __('common.client_status.'.$tab->value) : __('common.all') }}
                        <span class="font-mono text-[10px] text-ink/50">{{ $counts[$tab?->value ?? 'all'] }}</span>
                    </a>
                @endforeach
            </div>
            @if ($status)
                <input type="hidden" name="status" value="{{ $status->value }}">
            @endif
            <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2 w-full sm:w-64 sm:ms-auto">
                <i class="fa-solid fa-magnifying-glass text-ink/50 text-xs"></i>
                <input name="q" value="{{ $search }}" placeholder="{{ __('admin.clients.search') }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/40">
            </label>
            <button type="submit" class="btn-dark">{{ __('common.search') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm min-w-[760px]">
                <thead>
                    <tr class="text-[11px] font-extrabold text-ink/65 bg-canvas/60">
                        <th class="px-4 py-2.5 text-start">{{ __('admin.clients.columns.company') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('admin.clients.columns.contact') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('admin.clients.columns.plan') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('admin.clients.columns.status') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('monitoring.overview.column') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('admin.clients.columns.expiry') }}</th>
                        <th class="px-4 py-2.5 text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($clients as $client)
                        <tr class="border-t border-black/5 hover:bg-canvas/50">
                            <td class="px-4 py-3">
                                <a href="{{ route('agent.clients.show', $client) }}" class="font-extrabold hover:text-teal-deep">{{ $client->company }}</a>
                                <p class="font-mono text-[11px] text-ink/60 whitespace-nowrap">{{ $client->code }} · {{ $client->cr_number }}</p>
                                @if (($expiredCertificates[$client->id] ?? 0) > 0)
                                    <p class="mt-0.5 text-[11px] font-bold text-rose-deep"><i class="fa-solid fa-triangle-exclamation"></i> {{ trans_choice('employees.card.expired_marker', $expiredCertificates[$client->id], ['count' => $expiredCertificates[$client->id]]) }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold">{{ $client->contact_name }}</p>
                                <p class="text-[11px] text-ink/65 font-mono" dir="ltr">{{ $client->phone }}</p>
                            </td>
                            <td class="px-4 py-3 text-[12.5px]">
                                @if ($client->subscription)
                                    <p class="font-bold">{{ $client->subscription->plan->name }}</p>
                                    <p class="text-ink/60">{{ __('common.cycles.'.$client->subscription->cycle->value) }} · {{ trans_choice('admin.clients.branches_count', $client->active_branches_count, ['count' => $client->active_branches_count]) }}</p>
                                @elseif ($client->requestedPlan)
                                    <p class="font-bold">{{ $client->requestedPlan->name }}</p>
                                    <p class="text-amber-deep text-[11.5px] font-bold">{{ __('agents.requested') }}@if ($client->requested_cycle) · {{ __('common.cycles.'.$client->requested_cycle->value) }}@endif</p>
                                @else
                                    <span class="text-ink/40">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3"><x-client-status-badge :status="$client->status" /></td>
                            <td class="px-4 py-3">@include('partials.monitoring-activity', ['activity' => $client->status === \App\Enums\ClientStatus::Active ? ($monitoring[$client->id] ?? null) : null])</td>
                            <td class="px-4 py-3 text-[12.5px] font-mono whitespace-nowrap">{{ $client->subscription?->end_date->toDateString() ?? '—' }}</td>
                            <td class="px-4 py-3 text-end">
                                <div class="inline-flex items-center gap-1.5">
                                    @if ($client->status === \App\Enums\ClientStatus::Active)
                                        <form method="POST" action="{{ route('agent.clients.portal', $client) }}">
                                            @csrf
                                            <button type="submit" class="btn-ghost text-teal-deep!" title="{{ __('agents.portal.hint') }}"><i class="fa-solid fa-right-to-bracket rtl:rotate-180"></i> {{ __('agents.portal.open') }}</button>
                                        </form>
                                    @endif
                                    <a href="{{ route('agent.clients.show', $client) }}" class="btn-ghost">{{ __('admin.clients.manage') }}</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-12 text-center text-sm text-ink/55">
                                <i class="fa-solid fa-building-circle-xmark text-2xl text-ink/25 block mb-2"></i>{{ __('agents.dashboard.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($clients->hasPages())
            <div class="px-4 py-3 border-t border-black/5">{{ $clients->links() }}</div>
        @endif
    </section>
</x-layouts.agent>
