@props(['title', 'eyebrow' => null, 'heading' => null, 'intro' => null])

@php
    $soon = '<span class="ms-auto rounded bg-white/10 px-1.5 py-0.5 text-[9.5px] font-bold text-white/45">'.e(__('common.soon')).'</span>';

    // The client center is one menu entry; the page itself switches clients · requests · categories · plans.
    $clientCenterRoute = collect([
        'clients.view' => 'admin.clients.index',
        'clients.approve' => 'admin.requests.index',
        'categories.manage' => 'admin.categories.index',
        'plans.manage' => 'admin.plans.index',
    ])->first(fn (string $route, string $ability): bool => (bool) auth('admin')->user()?->can($ability));
    $pendingRequests = auth('admin')->user()?->can('clients.approve') ? \App\Models\ClientRequest::query()->products()->pending()->count() : 0;
@endphp

{{-- Admin shell (prototype: 0_HACCPCenter.html sidebar, 01_ADMIN.md menu). --}}
<x-layouts.base :title="$title" x-data="{ sidebarOpen: false }">
    <div class="min-h-screen flex">
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 z-30 bg-ink/50 lg:hidden"></div>

        <aside :class="sidebarOpen && 'max-lg:translate-x-0!'"
               class="fixed lg:sticky top-0 inset-y-0 start-0 z-40 h-screen w-72 shrink-0 bg-ink text-white flex flex-col transition-transform duration-300 max-lg:ltr:-translate-x-full max-lg:rtl:translate-x-full">
            <div class="flex items-center gap-3 px-6 py-6 border-b border-ink-border">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3 min-w-0" aria-label="SAFORA">
                    <x-brand-mark class="w-11 h-11" />
                    <div dir="ltr" class="text-left leading-none">
                        <p class="wordmark text-[23px] text-brand-cream">SAFORA<sup class="text-[9px] font-bold ms-0.5 align-super">TM</sup></p>
                        <p class="text-[9.5px] font-semibold tracking-[.08em] text-ink-mist mt-1.5">by ELITE INTEGRATED BUSINESS</p>
                    </div>
                </a>
                <button type="button" @click="sidebarOpen = false" class="lg:hidden ms-auto text-white/60 hover:text-white" aria-label="{{ __('common.close') }}">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <nav class="flex-1 px-4 py-6 space-y-1 overflow-y-auto overscroll-contain scrollbar-dark" aria-label="{{ __('admin.nav.label') }}">
                <a href="{{ route('admin.dashboard') }}" class="nav-link" @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                    <i class="fa-solid fa-gauge-high w-5 text-brand"></i> {{ __('admin.nav.dashboard') }}
                </a>
                <a href="{{ route('admin.mailbox.index') }}" class="nav-link" @if (request()->routeIs('admin.mailbox.*')) aria-current="page" @endif>
                    <i class="fa-solid fa-envelope w-5 text-brand"></i> <span class="flex-1">{{ __('mailbox.title') }}</span>
                    @if ($mailUnread = app(\App\Services\Mailbox\MailboxQuery::class)->unreadCount(auth('admin')->user()))
                        <span class="pill bg-brand text-white text-[10.5px] px-2">{{ $mailUnread }}</span>
                    @endif
                </a>

                {{-- Each product is a HACCP plan: its own main menu entry. --}}
                @can('haccp.manage')
                    <a href="{{ route('admin.reference.products.index') }}" class="nav-link" @if (request()->routeIs('admin.reference.products.*')) aria-current="page" @endif>
                        <i class="fa-solid fa-boxes-stacked w-5 text-brand"></i> {{ __('reference.nav.products') }}
                        <span class="ms-auto text-white/30 text-[10px] font-mono">HACCP</span>
                    </a>
                    <a href="{{ route('admin.reference.plan-drafts.index') }}" class="nav-link" @if (request()->routeIs('admin.reference.plan-drafts.*')) aria-current="page" @endif>
                        <i class="fa-solid fa-wand-magic-sparkles w-5 text-brand"></i> {{ __('assistant.drafts.nav') }}
                    </a>
                @endcan

                <div class="pt-3 mt-2 border-t border-ink-border">
                    @can('haccp.manage')
                        <a href="{{ route('admin.haccp.programs.index') }}" class="nav-link" @if (request()->routeIs('admin.haccp.*', 'admin.reference.general-hazards.*')) aria-current="page" @endif>
                            <i class="fa-solid fa-shield-heart w-5 text-brand"></i> {{ __('admin.nav.haccp_center') }}
                        </a>
                    @else
                        <span class="nav-link" aria-disabled="true"><i class="fa-solid fa-shield-heart w-5"></i> {{ __('admin.nav.haccp_center') }}</span>
                    @endcan
                    <div class="ps-8 me-3 mt-1 space-y-0.5 border-s border-white/10 text-[13px]">
                        @can('haccp.manage')
                            {{-- 0_HACCPCenter.html: PRPs, forms, then the product-driven plans, trace files, limits and general hazards. --}}
                            @foreach ([
                                'prp' => ['admin.haccp.programs.index', 'admin.haccp.programs.*', 'fa-layer-group'],
                                'prp_sectors' => ['admin.haccp.program-sectors.index', 'admin.haccp.program-sectors.*', 'fa-diagram-project'],
                                'haccp_forms' => ['admin.haccp.forms.index', 'admin.haccp.forms.*', 'fa-table-list'],
                                'haccp_plans' => ['admin.haccp.product-plans.index', 'admin.haccp.product-plans.*', 'fa-file-lines'],
                                'raw_materials' => ['admin.haccp.raw-materials.index', 'admin.haccp.raw-materials.*', 'fa-wheat-awn'],
                                'traceability' => ['admin.haccp.product-trace.index', 'admin.haccp.product-trace.*', 'fa-route'],
                                'critical_limits' => ['admin.haccp.critical-limits.index', 'admin.haccp.critical-limits.*', 'fa-temperature-half'],
                                'hazards' => ['admin.reference.general-hazards.index', 'admin.reference.general-hazards.*', 'fa-triangle-exclamation'],
                                'trainings' => ['admin.haccp.trainings.index', 'admin.haccp.trainings.*', 'fa-graduation-cap'],
                                'monitoring' => ['admin.haccp.monitoring.index', 'admin.haccp.monitoring.*', 'fa-temperature-arrow-up'],
                            ] as $key => [$target, $pattern, $icon])
                                @php($current = request()->routeIs($pattern))
                                <a href="{{ route($target) }}" @if ($current) aria-current="page" @endif
                                   @class(['flex items-center gap-2 px-3 py-1.5 rounded-lg transition', 'ms-4 text-[12px]' => $key === 'prp_sectors', 'bg-white/[0.08] text-white' => $current, 'text-white/65 hover:bg-white/[0.06] hover:text-white' => ! $current])>
                                    <i class="fa-solid {{ $icon }} w-4 text-xs"></i> {{ __('admin.nav.'.$key) }}
                                    @if ($key === 'prp')<span class="text-white/30 text-[10px] font-mono">PRPs</span>@endif
                                </a>
                            @endforeach
                        @endcan
                    </div>
                </div>

                @can('haccp.manage')
                    <div class="pt-3 mt-2 border-t border-ink-border">
                        <p class="px-3 pb-1 text-[10.5px] font-bold text-white/40">{{ __('reference.nav.group') }}</p>
                        <div class="space-y-0.5 text-[13px]">
                            @foreach ([
                                'sectors' => ['sectors', 'fa-sitemap'],
                                'storage_types' => ['storage-types', 'fa-warehouse'],
                                'risk_classes' => ['risk-classes', 'fa-table-cells'],
                            ] as $key => [$section, $icon])
                                @php($current = request()->routeIs('admin.reference.'.$section.'.*'))
                                <a href="{{ route('admin.reference.'.$section.'.index') }}" @if ($current) aria-current="page" @endif
                                   @class(['flex items-center gap-2 px-3 py-1.5 rounded-lg transition', 'bg-white/[0.08] text-white' => $current, 'text-white/65 hover:bg-white/[0.06] hover:text-white' => ! $current])>
                                    <i class="fa-solid {{ $icon }} w-5 text-brand"></i> {{ __('reference.nav.'.$key) }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endcan

                <div class="pt-3 mt-2 border-t border-ink-border">
                    <span class="nav-link" aria-disabled="true"><i class="fa-solid fa-award w-5"></i> {{ __('admin.nav.iso_center') }} {!! $soon !!}</span>
                </div>

                <div class="pt-3 mt-2 border-t border-ink-border">
                    <p class="px-3 pb-1 text-[10.5px] font-bold text-white/40">{{ __('admin.nav.client_center') }}</p>
                    {{-- One entry; the page itself switches clients · requests · categories · plans (11_ClientCenter.html). --}}
                    @if ($clientCenterRoute)
                        <a href="{{ route($clientCenterRoute) }}" class="nav-link" @if (request()->routeIs('admin.clients.*', 'admin.requests.*', 'admin.categories.*', 'admin.plans.*')) aria-current="page" @endif>
                            <i class="fa-solid fa-building-user w-5 text-brand"></i> {{ __('admin.nav.clients') }}
                            @if ($pendingRequests > 0)<span class="ms-auto rounded-full bg-brand px-1.5 text-[10.5px] font-bold text-ink" title="{{ __('admin.nav.requests') }}">{{ $pendingRequests }}</span>@endif
                        </a>
                    @endif
                </div>

                @can('agents.manage')
                    <div class="pt-3 mt-2 border-t border-ink-border">
                        <p class="px-3 pb-1 text-[10.5px] font-bold text-white/40">{{ __('admin.nav.agents_section') }}</p>
                        <a href="{{ route('admin.agents.index') }}" class="nav-link" @if (request()->routeIs('admin.agents.*')) aria-current="page" @endif>
                            <i class="fa-solid fa-handshake w-5 text-brand"></i> {{ __('admin.nav.agents') }}
                        </a>
                    </div>
                @endcan

                @canany(['staff.manage', 'roles.manage', 'audit.view'])
                    <div class="pt-3 mt-2 border-t border-ink-border">
                        <p class="px-3 pb-1 text-[10.5px] font-bold text-white/40">{{ __('admin.nav.administration') }}</p>
                        @canany(['staff.manage', 'roles.manage'])
                            <a href="{{ route('admin.staff.index') }}" class="nav-link" @if (request()->routeIs('admin.staff.*', 'admin.roles.*')) aria-current="page" @endif>
                                <i class="fa-solid fa-user-shield w-5 text-brand"></i> {{ __('admin.nav.staff') }}
                            </a>
                        @endcanany
                        @can('audit.view')
                            <a href="{{ route('admin.audit-logs.index') }}" class="nav-link" @if (request()->routeIs('admin.audit-logs.*')) aria-current="page" @endif>
                                <i class="fa-solid fa-clock-rotate-left w-5 text-brand"></i> {{ __('admin.nav.audit_logs') }}
                            </a>
                        @endcan
                    </div>
                @endcanany
            </nav>

        </aside>

        <div class="flex-1 min-w-0 flex flex-col">
            <header class="sticky top-0 z-20 flex items-center gap-3 bg-white/90 backdrop-blur border-b border-black/5 px-5 lg:px-7 py-3">
                <button type="button" @click="sidebarOpen = true" class="lg:hidden w-9 h-9 rounded-lg border border-black/10 text-ink/70" aria-label="{{ __('common.menu') }}">
                    <i class="fa-solid fa-bars"></i>
                </button>
                @isset($breadcrumbs)
                    <nav class="flex items-center gap-2 text-sm text-ink/60 min-w-0" aria-label="{{ __('common.breadcrumbs') }}">{{ $breadcrumbs }}</nav>
                @endisset
                <div class="ms-auto">
                    <x-topbar-actions area="admin" :user="auth('admin')->user()" :subtitle="auth('admin')->user()->title ?? __('admin.role')"
                                      :profile-url="route('admin.profile.edit')" :logout-url="route('admin.logout')" />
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

    <x-admin-assistant />
</x-layouts.base>
