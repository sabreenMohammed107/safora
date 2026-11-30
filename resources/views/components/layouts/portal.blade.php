@props(['title'])

@php
    $branches = $portal->branches();
    $current = $portal->currentBranch();
    $showStrip = $branches->count() > 1 || $portal->isAllBranches();
@endphp

{{-- Client portal shell (11_ClientCenter.html, CLIENT PORTAL): dark sidebar, no top bar; the branch strip
     shows when the user works in more than one branch. Requires the portal.access middleware. --}}
<x-layouts.base :title="$title" x-data="portalShell">
    <x-slot:head>
        {{-- Apply the saved desktop sidebar state before the first paint (no expand-then-collapse flash). --}}
        <script>try { if (localStorage.getItem('safora_portal_sidebar_collapsed') === '1') document.documentElement.dataset.sidebar = 'collapsed'; } catch (error) {}</script>
    </x-slot:head>

    @if ($portal->isImpersonated())
        <div class="bg-amber-soft border-b border-amber/30 px-5 py-2 flex flex-wrap items-center gap-2 text-[12.5px] font-bold text-amber-deep">
            <i class="fa-solid {{ $portal->isAgentVisit() ? 'fa-handshake' : 'fa-user-shield' }}"></i> {{ __($portal->isAgentVisit() ? 'portal.impersonation.banner_agent' : 'portal.impersonation.banner', ['name' => $portal->impersonator()?->name ?? $portal->user()->name, 'company' => $portal->user()->client->company]) }}
            <form method="POST" action="{{ route('portal.logout') }}" class="ms-auto">
                @csrf
                <button type="submit" class="px-3 py-1 rounded-lg bg-ink text-white text-[11.5px]">{{ __($portal->isAgentVisit() ? 'portal.impersonation.leave_agent' : 'portal.impersonation.leave') }}</button>
            </form>
        </div>
    @endif

    <div class="min-h-screen flex bg-canvas">
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 z-30 bg-ink/50 lg:hidden"></div>

        <x-portal-sidebar :portal="$portal" />

        <div class="flex-1 min-w-0">
            <header class="lg:hidden sticky top-0 z-20 bg-ink text-white px-4 py-3 flex items-center gap-2">
                <button type="button" @click="sidebarOpen = true" class="w-9 h-9 rounded-lg bg-white/10" aria-label="{{ __('common.menu') }}"><i class="fa-solid fa-bars"></i></button>
                <x-brand-mark class="w-7 h-7" />
                <span class="font-bold text-sm truncate">{{ $portal->user()->client->company }}</span>
                <span class="ms-auto text-[11.5px] font-bold text-white/70 truncate"><i class="fa-solid fa-store text-[10px]"></i> {{ $current?->name ?? __('portal.branches.all') }}</span>
            </header>

            <main class="p-5 lg:p-7 max-w-6xl lg:collapsed:max-w-7xl mx-auto space-y-5 transition-[max-width] duration-300">
                @if ($showStrip)
                    <div @class(['flex flex-wrap items-center gap-2 rounded-xl px-4 py-2.5 text-[12.5px] font-bold', 'bg-teal-soft text-teal-deep' => ! $current, 'bg-white border border-black/5 shadow-card' => $current])
                         x-data="listSearch()">
                        <i @class(['fa-solid', 'fa-layer-group' => ! $current, 'fa-store text-brand-deep' => $current])></i>
                        <span>{{ $current ? __('portal.branches.current', ['name' => $current->name.($current->city ? ' · '.$current->city : '')]) : __('portal.branches.all_notice') }}</span>
                        @if ($branches->count() >= 5)
                            <x-search-input :placeholder="__('portal.branches.search')" class="ms-auto py-1! w-full sm:w-48" />
                        @endif
                        <div @class(['flex flex-wrap gap-1', 'ms-auto' => $branches->count() < 5])>
                            @if ($portal->canSelectAllBranches())
                                <form method="POST" action="{{ route('portal.branch.update') }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="branch" value="{{ \App\Services\PortalSession::ALL_BRANCHES }}">
                                    <button type="submit" @class(['px-2.5 py-1 rounded-lg text-[11.5px]', 'bg-ink text-white' => ! $current, 'bg-canvas hover:bg-black/5' => $current])>{{ __('portal.branches.all_short') }}</button>
                                </form>
                            @endif
                            @foreach ($branches as $branch)
                                <form method="POST" action="{{ route('portal.branch.update') }}" data-search="{{ $branch->name }} {{ $branch->city }} {{ $branch->code }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="branch" value="{{ $branch->id }}">
                                    <button type="submit" @class(['px-2.5 py-1 rounded-lg text-[11.5px]', 'bg-ink text-white' => $current?->is($branch), 'bg-canvas hover:bg-black/5' => ! $current?->is($branch)])>{{ $branch->name }}</button>
                                </form>
                            @endforeach
                            <span x-show="noMatch" x-cloak class="px-2 py-1 text-[11.5px] text-ink/55">{{ __('common.no_results') }}</span>
                        </div>
                    </div>
                @endif

                <x-flash />
                <x-credentials-card />
                {{ $slot }}
            </main>
        </div>
    </div>
</x-layouts.base>
