@props(['title', 'eyebrow' => null, 'heading' => null, 'intro' => null])

@php($agent = auth('agent')->user())

{{-- Agent shell: same look as the admin console, with the agent's own menu. --}}
<x-layouts.base :title="$title" x-data="{ sidebarOpen: false }">
    <div class="min-h-screen flex">
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 z-30 bg-ink/50 lg:hidden"></div>

        <aside :class="sidebarOpen && 'max-lg:translate-x-0!'"
               class="fixed lg:sticky top-0 inset-y-0 start-0 z-40 h-screen w-72 shrink-0 bg-ink text-white flex flex-col transition-transform duration-300 max-lg:ltr:-translate-x-full max-lg:rtl:translate-x-full">
            <div class="flex items-center gap-3 px-6 py-6 border-b border-ink-border">
                <a href="{{ route('agent.dashboard') }}" class="flex items-center gap-3 min-w-0" aria-label="SAFORA">
                    <x-brand-mark class="w-11 h-11" />
                    <div dir="ltr" class="text-left leading-none">
                        <p class="wordmark text-[23px] text-brand-cream">SAFORA<sup class="text-[9px] font-bold ms-0.5 align-super">TM</sup></p>
                        <p class="text-[9.5px] font-semibold tracking-[.08em] text-ink-mist mt-1.5">{{ __('agents.area.tagline') }}</p>
                    </div>
                </a>
                <button type="button" @click="sidebarOpen = false" class="lg:hidden ms-auto text-white/60 hover:text-white" aria-label="{{ __('common.close') }}">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <nav class="flex-1 px-4 py-6 space-y-1 overflow-y-auto overscroll-contain scrollbar-dark" aria-label="{{ __('agents.area.menu') }}">
                <a href="{{ route('agent.dashboard') }}" class="nav-link" @if (request()->routeIs('agent.dashboard')) aria-current="page" @endif>
                    <i class="fa-solid fa-gauge-high w-5 text-brand"></i> {{ __('agents.area.dashboard') }}
                </a>
                <a href="{{ route('agent.clients.index') }}" class="nav-link" @if (request()->routeIs('agent.clients.*') && ! request()->routeIs('agent.clients.create')) aria-current="page" @endif>
                    <i class="fa-solid fa-building-user w-5 text-brand"></i> {{ __('agents.area.clients') }}
                </a>
                <a href="{{ route('agent.clients.create') }}" class="nav-link" @if (request()->routeIs('agent.clients.create')) aria-current="page" @endif>
                    <i class="fa-solid fa-plus w-5 text-brand"></i> {{ __('agents.area.new_client') }}
                </a>
            </nav>

            <div class="p-4 border-t border-ink-border flex items-center gap-3">
                <a href="{{ route('agent.profile.edit') }}" class="flex items-center gap-3 min-w-0 flex-1 rounded-lg hover:bg-white/[0.06] -m-1 p-1" title="{{ __('accounts.profile.title') }}">
                    <span class="w-9 h-9 shrink-0 rounded-full bg-white/10 flex items-center justify-center text-sm font-bold">{{ mb_substr($agent->name, 0, 1) }}</span>
                    <span class="min-w-0">
                        <span class="block text-[13px] font-bold truncate">{{ $agent->name }}</span>
                        <span class="block text-[11px] text-ink-mist truncate">{{ __('agents.area.role') }} · {{ $agent->code }}</span>
                    </span>
                </a>
                <form method="POST" action="{{ route('agent.logout') }}">
                    @csrf
                    <button type="submit" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/15 text-white/80" title="{{ __('common.sign_out') }}" aria-label="{{ __('common.sign_out') }}">
                        <i class="fa-solid fa-arrow-right-from-bracket rtl:rotate-180"></i>
                    </button>
                </form>
            </div>
        </aside>

        <div class="flex-1 min-w-0 flex flex-col">
            <header class="sticky top-0 z-20 flex items-center gap-3 bg-white/90 backdrop-blur border-b border-black/5 px-5 lg:px-7 py-3">
                <button type="button" @click="sidebarOpen = true" class="lg:hidden w-9 h-9 rounded-lg border border-black/10 text-ink/70" aria-label="{{ __('common.menu') }}">
                    <i class="fa-solid fa-bars"></i>
                </button>
                @isset($breadcrumbs)
                    <nav class="flex items-center gap-2 text-sm text-ink/60 min-w-0" aria-label="{{ __('common.breadcrumbs') }}">{{ $breadcrumbs }}</nav>
                @endisset
                <div class="ms-auto flex items-center gap-2">
                    <x-locale-switcher />
                </div>
            </header>

            <main class="flex-1 p-5 lg:p-7 space-y-5">
                @if ($heading)
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            @if ($eyebrow)
                                <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">{{ $eyebrow }}</p>
                            @endif
                            <h1 class="text-2xl lg:text-[26px] font-extrabold tracking-tight mt-1">{{ $heading }}</h1>
                            @if ($intro)
                                <p class="text-sm text-ink/70 mt-1 max-w-3xl">{{ $intro }}</p>
                            @endif
                        </div>
                        {{ $actions ?? '' }}
                    </div>
                @endif

                <x-flash />
                <x-credentials-card />

                {{ $slot }}
            </main>
        </div>
    </div>
</x-layouts.base>
