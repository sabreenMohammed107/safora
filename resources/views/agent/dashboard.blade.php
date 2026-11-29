{{-- Agent home: client counts, referral link and latest clients. --}}
<x-layouts.agent :title="__('agents.area.dashboard')" eyebrow="AGENT PORTAL" :heading="__('agents.dashboard.heading', ['name' => $agent->name])" :intro="__('agents.dashboard.intro')">
    <x-slot:actions>
        <a href="{{ route('agent.clients.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('agents.area.new_client') }}</a>
    </x-slot:actions>

    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        @foreach ($counts as $status => $count)
            <a href="{{ route('agent.clients.index', array_filter(['status' => $status === 'all' ? null : $status])) }}" class="card p-4 hover:shadow-md transition">
                <p class="text-[11.5px] font-bold text-ink/55">{{ $status === 'all' ? __('agents.dashboard.total') : __('common.client_status.'.$status) }}</p>
                <p class="mt-1 text-2xl font-extrabold font-mono">{{ $count }}</p>
            </a>
        @endforeach
    </div>

    <div class="grid xl:grid-cols-3 gap-5">
        <section class="card xl:col-span-2">
            <header class="px-5 py-4 border-b border-black/5 flex items-center justify-between">
                <h2 class="font-extrabold">{{ __('agents.dashboard.latest') }}</h2>
                <a href="{{ route('agent.clients.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline">{{ __('agents.dashboard.all_clients') }}</a>
            </header>
            <div class="divide-y divide-black/5">
                @forelse ($latest as $client)
                    <a href="{{ route('agent.clients.show', $client) }}" class="flex items-center gap-3 px-5 py-3 hover:bg-canvas/50">
                        <span class="flex-1 min-w-0">
                            <span class="block font-bold truncate">{{ $client->company }}</span>
                            <span class="block text-[11px] text-ink/55 font-mono">{{ $client->code }} · {{ $client->registered_at->toDateString() }}</span>
                        </span>
                        <span class="text-[12px] text-ink/65 hidden sm:block">{{ $client->subscription?->plan->name ?? '—' }}</span>
                        <x-client-status-badge :status="$client->status" />
                    </a>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-ink/55">{{ __('agents.dashboard.empty') }}</p>
                @endforelse
            </div>
        </section>

        <div class="space-y-5">
            <x-referral-link :agent="$agent" />
            <section class="card p-5 text-[12.5px] text-ink/70 space-y-2">
                <h2 class="font-extrabold text-ink text-[14px]"><i class="fa-solid fa-circle-info text-teal-deep"></i> {{ __('agents.dashboard.how_title') }}</h2>
                <p>{{ __('agents.dashboard.how_1') }}</p>
                <p>{{ __('agents.dashboard.how_2') }}</p>
                <p>{{ __('agents.dashboard.how_3') }}</p>
            </section>
        </div>
    </div>
</x-layouts.agent>
