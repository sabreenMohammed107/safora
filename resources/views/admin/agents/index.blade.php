{{-- Agents (can:agents.manage): who brings in clients, with their client counts. --}}
<x-layouts.admin :title="__('agents.admin.title')" eyebrow="AGENTS" :heading="__('agents.admin.heading')" :intro="__('agents.admin.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.dashboard') }}" class="hover:text-ink">{{ __('admin.nav.dashboard') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('agents.admin.title') }}</span>
    </x-slot:breadcrumbs>
    <x-slot:actions>
        <a href="{{ route('admin.agents.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('agents.admin.new') }}</a>
    </x-slot:actions>

    <section class="card">
        <form method="GET" action="{{ route('admin.agents.index') }}" class="p-3 border-b border-black/5 flex flex-wrap items-center gap-2">
            <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2 w-full sm:w-72">
                <i class="fa-solid fa-magnifying-glass text-ink/50 text-xs"></i>
                <input name="q" value="{{ $search }}" placeholder="{{ __('agents.admin.search') }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/40">
            </label>
            <button type="submit" class="btn-dark">{{ __('common.search') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm min-w-[760px]">
                <thead>
                    <tr class="text-[11px] font-extrabold text-ink/65 bg-canvas/60">
                        <th class="px-4 py-2.5 text-start">{{ __('agents.columns.agent') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('agents.columns.contact') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('agents.columns.clients') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('admin.clients.columns.last_login') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('admin.clients.columns.status') }}</th>
                        <th class="px-4 py-2.5 text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($agents as $agent)
                        <tr class="border-t border-black/5 hover:bg-canvas/50">
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.agents.show', $agent) }}" class="font-extrabold hover:text-teal-deep">{{ $agent->name }}</a>
                                <p class="font-mono text-[11px] text-ink/60">{{ $agent->code }}@if ($agent->city) · <span class="font-sans">{{ $agent->city }}</span>@endif</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="text-[12px] font-mono break-all">{{ $agent->email }}</p>
                                <p class="text-[11px] text-ink/65 font-mono" dir="ltr">{{ $agent->phone ?? '—' }}</p>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <a href="{{ route('admin.clients.index', ['agent' => $agent->id]) }}" class="font-extrabold hover:text-teal-deep">{{ $agent->clients_count }}</a>
                                <span class="text-[11px] text-ink/55">· {{ __('common.client_status.active') }} {{ $agent->active_clients_count }} · {{ __('common.client_status.pending') }} {{ $agent->pending_clients_count }}</span>
                            </td>
                            <td class="px-4 py-3 text-[12px] text-ink/65 whitespace-nowrap">{{ $agent->last_login_at?->diffForHumans() ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $agent->active, 'bg-canvas text-ink/55' => ! $agent->active])>{{ $agent->active ? __('common.active') : __('common.inactive') }}</span>
                                @if ($agent->must_change_password)
                                    <span class="pill bg-amber-soft text-amber-deep" title="{{ __('accounts.password.pending_change') }}"><i class="fa-solid fa-key text-[9px]"></i> {{ __('accounts.password.temporary') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end whitespace-nowrap">
                                <a href="{{ route('admin.agents.show', $agent) }}" class="btn-ghost">{{ __('admin.clients.manage') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-12 text-center text-sm text-ink/55">
                                <i class="fa-solid fa-handshake text-2xl text-ink/25 block mb-2"></i>{{ __('agents.admin.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($agents->hasPages())
            <div class="px-4 py-3 border-t border-black/5">{{ $agents->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
