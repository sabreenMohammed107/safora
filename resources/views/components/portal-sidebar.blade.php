@php
    $user = $portal->user();
    $client = $user->client;
    $branches = $portal->branches();
    $currentBranch = $portal->currentBranch();
    $canPickBranch = $branches->count() > 1 || $portal->canSelectAllBranches();
@endphp

{{-- Desktop: full width or icons only (html[data-sidebar=collapsed] → the `collapsed:` variant, toggled by
     portalShell in resources/js/app.js). Mobile: a drawer, always full width. --}}
<aside :class="sidebarOpen && 'max-lg:translate-x-0!'"
       class="fixed lg:sticky top-0 inset-y-0 start-0 z-40 h-screen w-64 lg:collapsed:w-[76px] shrink-0 bg-ink text-white flex flex-col transition-[width,translate] duration-300 max-lg:ltr:-translate-x-full max-lg:rtl:translate-x-full">
    <div class="px-5 py-5 lg:collapsed:px-3 border-b border-white/10">
        <div class="flex items-center gap-2.5 lg:collapsed:flex-col">
            <x-brand-mark class="w-8 h-8 shrink-0" />
            <span class="wordmark text-lg text-brand-cream lg:collapsed:hidden" dir="ltr">SAFORA</span>
            <button type="button" @click="sidebarOpen = false" class="lg:hidden ms-auto text-white/60 hover:text-white" aria-label="{{ __('common.close') }}"><i class="fa-solid fa-xmark"></i></button>
            <button type="button" @click="toggleSidebar()" aria-expanded="true" :aria-expanded="(! sidebarCollapsed).toString()"
                    aria-label="{{ __('portal.nav.collapse') }}" :aria-label="sidebarCollapsed ? @js(__('portal.nav.expand')) : @js(__('portal.nav.collapse'))"
                    :title="sidebarCollapsed ? @js(__('portal.nav.expand')) : @js(__('portal.nav.collapse'))"
                    class="max-lg:hidden ms-auto lg:collapsed:ms-0 w-8 h-8 shrink-0 rounded-lg text-white/60 hover:text-white hover:bg-white/10 transition flex items-center justify-center">
                <i class="fa-solid fa-angles-left rtl:rotate-180 lg:collapsed:hidden"></i>
                <i class="fa-solid fa-angles-right rtl:rotate-180 hidden lg:collapsed:inline-block"></i>
            </button>
        </div>

        <div class="lg:collapsed:hidden">
            <p class="mt-3 text-[13px] font-extrabold leading-snug">{{ $client->company }}</p>
            <p class="text-[11px] text-ink-mist mt-0.5">{{ $client->category?->name }}</p>

            <p class="mt-3 text-[10.5px] font-bold text-white/50"><i class="fa-solid fa-store text-[9px]"></i> {{ __('portal.branches.label') }}</p>
            @if ($canPickBranch)
                {{-- Branch picker: a list of submit buttons, with live search once there are many branches. --}}
                <form method="POST" action="{{ route('portal.branch.update') }}" class="relative mt-2"
                      x-data="{ open: false, ...listSearch() }" @keydown.escape="open = false" @click.outside="open = false">
                    @csrf
                    @method('PUT')
                    <button type="button" @click="open = ! open; open && $nextTick(() => $root.querySelector('input[type=search]')?.focus())"
                            aria-expanded="false" :aria-expanded="open.toString()" aria-controls="portal-branch-list"
                            class="w-full flex items-center gap-2 rounded-lg bg-white/10 border border-white/15 px-2.5 py-2 text-[12.5px] font-bold text-white hover:border-white/30 transition">
                        <span class="flex-1 min-w-0 truncate text-start">{{ $currentBranch?->name ?? __('portal.branches.all_compare') }}</span>
                        <i class="fa-solid fa-chevron-down text-[10px] text-white/50 transition-transform" :class="open && 'rotate-180'"></i>
                    </button>
                    <div id="portal-branch-list" x-show="open" x-cloak x-transition.opacity
                         class="absolute inset-x-0 top-full mt-1 z-50 rounded-xl bg-ink-elev border border-white/15 shadow-xl p-1.5 space-y-1">
                        @if ($branches->count() > 1)
                            <x-search-input dark :placeholder="__('portal.branches.search')" class="py-1.5!" />
                        @endif
                        <div class="max-h-64 overflow-y-auto overscroll-contain scrollbar-dark space-y-0.5">
                            @if ($portal->canSelectAllBranches())
                                <button type="submit" name="branch" value="{{ \App\Services\PortalSession::ALL_BRANCHES }}"
                                        @class(['w-full flex items-center gap-2 text-start rounded-lg px-2.5 py-2 text-[12.5px] font-bold transition', 'bg-white/10 text-white' => $portal->isAllBranches(), 'text-white/75 hover:bg-white/[0.07] hover:text-white' => ! $portal->isAllBranches()])>
                                    <i class="fa-solid fa-layer-group w-4 text-center text-[11px] text-white/50"></i>
                                    <span class="flex-1">{{ __('portal.branches.all_compare') }}</span>
                                    @if ($portal->isAllBranches())<i class="fa-solid fa-check text-brand text-[11px]"></i>@endif
                                </button>
                            @endif
                            @foreach ($branches as $branch)
                                <button type="submit" name="branch" value="{{ $branch->id }}" data-search="{{ $branch->name }} {{ $branch->city }} {{ $branch->code }}"
                                        @class(['w-full flex items-center gap-2 text-start rounded-lg px-2.5 py-2 text-[12.5px] font-bold transition', 'bg-white/10 text-white' => $currentBranch?->is($branch), 'text-white/75 hover:bg-white/[0.07] hover:text-white' => ! $currentBranch?->is($branch)])>
                                    <i class="fa-solid fa-store w-4 text-center text-[11px] text-white/50"></i>
                                    <span class="flex-1 min-w-0">
                                        <span class="block leading-snug">{{ $branch->name }}</span>
                                        @if ($branch->city)<span class="block text-[10.5px] font-semibold text-white/45">{{ $branch->city }}</span>@endif
                                    </span>
                                    @if ($currentBranch?->is($branch))<i class="fa-solid fa-check text-brand text-[11px]"></i>@endif
                                </button>
                            @endforeach
                            <x-search-empty dark class="py-3" />
                        </div>
                    </div>
                </form>
            @else
                <p class="mt-2 rounded-lg bg-white/10 border border-white/15 px-2.5 py-2 text-[12.5px] font-bold text-white/85 truncate">{{ $currentBranch?->name ?? __('portal.branches.all') }}</p>
            @endif

            <p class="mt-2 text-[10.5px] text-white/50"><i class="fa-solid fa-user text-[9px]"></i> {{ $user->name }} · {{ $user->roleLabel() }}</p>
        </div>
    </div>

    <nav class="flex-1 overflow-y-auto overscroll-contain scrollbar-dark p-3 lg:collapsed:px-2 space-y-1" aria-label="{{ __('portal.nav.label') }}">
        @foreach ($top as $item)
            <x-portal-nav-item :item="$item" />
        @endforeach

        @foreach ($groups as $group)
            @php
                $groupLocked = collect($group['items'])->every(fn (array $item): bool => $item['locked']);
                $groupActive = collect($group['items'])->contains(fn (array $item): bool => $item['route'] && request()->routeIs($item['route'], str_replace('.index', '.*', $item['route']), ...$item['also']));
            @endphp
            <div class="pt-2 lg:collapsed:mt-2 lg:collapsed:border-t lg:collapsed:border-white/10" x-data="{ open: {{ $groupLocked && ! $groupActive ? 'false' : 'true' }} }">
                <button type="button" @click="open = !open" :aria-expanded="open.toString()" :title="sidebarCollapsed ? @js($group['label']) : null"
                        @class(['w-full flex items-center gap-3 px-3 py-2.5 lg:collapsed:justify-center lg:collapsed:px-0 rounded-lg text-sm font-extrabold transition hover:bg-white/[0.05]', 'text-white' => $groupActive, 'text-white/45' => $groupLocked && ! $groupActive, 'text-white/90' => ! $groupLocked && ! $groupActive])>
                    <i @class(['fa-solid w-5 text-center shrink-0', $group['icon'], 'text-brand' => $groupActive, 'text-white/55' => ! $groupActive])></i>
                    <span class="flex flex-col items-start leading-tight lg:collapsed:sr-only"><span>{{ $group['label'] }}</span><span class="text-[10px] font-semibold text-white/40" dir="ltr">{{ $group['sub'] }}</span></span>
                    @if ($groupLocked)<i class="fa-solid fa-lock text-[10px] text-white/40 lg:collapsed:hidden"></i>@endif
                    <i class="fa-solid fa-chevron-down ms-auto text-[10px] text-white/50 transition-transform lg:collapsed:hidden" :class="open && 'rotate-180'"></i>
                </button>
                <div x-show="open" @if ($groupLocked && ! $groupActive) x-cloak @endif class="mt-0.5 ms-4 ps-1 border-s border-white/10 lg:collapsed:ms-0 lg:collapsed:ps-0 lg:collapsed:border-s-0 space-y-0.5">
                    @foreach ($group['items'] as $item)
                        <x-portal-nav-item :item="$item" small />
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="pt-2 mt-2 border-t border-white/10 space-y-1">
            @foreach ($bottom as $item)
                <x-portal-nav-item :item="$item" />
            @endforeach
        </div>
    </nav>

    <div class="p-4 lg:collapsed:px-2 border-t border-white/10 flex items-center gap-2 lg:collapsed:flex-col">
        <span class="w-8 h-8 shrink-0 rounded-full bg-white/10 flex items-center justify-center text-[12px] font-bold" title="{{ $user->name }}">{{ mb_substr($user->name, 0, 1) }}</span>
        <span class="text-[12px] text-white/75 truncate flex-1 lg:collapsed:hidden">{{ $user->name }}</span>
        <x-locale-switcher dark class="lg:collapsed:flex-col" />
        <form method="POST" action="{{ route('portal.logout') }}">
            @csrf
            <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/15 text-[11px] font-bold" title="{{ __('portal.nav.sign_out') }}">
                <i class="fa-solid fa-arrow-right-from-bracket rtl:rotate-180"></i> <span class="lg:collapsed:hidden">{{ __('portal.nav.sign_out') }}</span>
            </button>
        </form>
    </div>
</aside>
