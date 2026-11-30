{{--
    The right side of the top bar in the admin console, the agent area and the client portal: language,
    notifications (the latest six, unread count, mark all read) and the signed-in user's menu (profile, sign out).
    $area is the route-name prefix: admin | agent | portal.
--}}
{{-- $showEmail is false for the hidden support account an admin or agent uses inside a portal (never show its internal email). --}}
@props(['area', 'user', 'subtitle' => null, 'profileUrl', 'logoutUrl', 'showEmail' => true])

@php
    $unread = $user->unreadNotifications()->count();
    $latest = $user->notifications()->latest()->limit(6)->get();
    $tones = [
        'emerald' => 'bg-emerald-soft text-emerald-deep',
        'rose' => 'bg-rose-soft text-rose-deep',
        'amber' => 'bg-amber-soft text-amber-deep',
        'teal' => 'bg-teal-soft text-teal-deep',
    ];
    $initials = collect(preg_split('/\s+/u', trim($user->name)) ?: [])->filter()->take(2)->map(fn (string $part): string => mb_substr($part, 0, 1))->implode('');
@endphp

<div class="flex items-center gap-1.5 sm:gap-2">
    {{-- Language --}}
    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
        <button type="button" @click="open = ! open" class="topbar-btn" aria-haspopup="menu" :aria-expanded="open.toString()" title="{{ __('common.language') }}">
            <i class="fa-solid fa-globe text-[14px]"></i>
            <span class="text-[11px] font-extrabold uppercase">{{ app()->getLocale() }}</span>
        </button>
        <div x-show="open" x-cloak x-transition.opacity.scale.95.origin.top class="topbar-menu w-44" role="menu">
            @foreach (config('safora.locales') as $code => $locale)
                <form method="POST" action="{{ route('locale.update', $code) }}">
                    @csrf
                    <button type="submit" role="menuitem" lang="{{ $code }}" aria-current="{{ app()->getLocale() === $code ? 'true' : 'false' }}"
                            @class(['topbar-menu-item', 'font-extrabold text-brand-deep' => app()->getLocale() === $code])>
                        <span class="font-mono text-[11px] uppercase text-ink/45 w-6">{{ $code }}</span> {{ $locale['name'] }}
                        @if (app()->getLocale() === $code)<i class="fa-solid fa-check ms-auto text-[11px]"></i>@endif
                    </button>
                </form>
            @endforeach
        </div>
    </div>

    {{-- Notifications --}}
    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
        <button type="button" @click="open = ! open" class="topbar-btn w-9 justify-center px-0!" aria-haspopup="menu" :aria-expanded="open.toString()"
                aria-label="{{ __('notifications.title') }}{{ $unread ? ' ('.$unread.')' : '' }}" title="{{ __('notifications.title') }}">
            <i class="fa-regular fa-bell text-[15px]"></i>
            @if ($unread > 0)
                <span class="absolute -top-1.5 -end-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose text-white text-[10px] font-extrabold leading-[18px] text-center ring-2 ring-white">{{ $unread > 99 ? '99+' : $unread }}</span>
            @endif
        </button>
        <div x-show="open" x-cloak x-transition.opacity.scale.95.origin.top class="topbar-menu w-[min(22rem,calc(100vw-2rem))] p-0!" role="menu">
            <div class="flex items-center justify-between gap-2 px-4 py-3 border-b border-black/5">
                <p class="font-extrabold text-[14px]">{{ __('notifications.title') }} @if ($unread)<span class="pill bg-rose-soft text-rose-deep ms-1">{{ trans_choice('notifications.unread', $unread, ['count' => $unread]) }}</span>@endif</p>
                @if ($unread)
                    <form method="POST" action="{{ route($area.'.notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="text-[11.5px] font-bold text-teal-deep hover:underline">{{ __('notifications.mark_all') }}</button>
                    </form>
                @endif
            </div>
            <ul class="max-h-80 overflow-y-auto divide-y divide-black/5">
                @forelse ($latest as $notification)
                    @include('notifications.partials.item', ['notification' => $notification, 'area' => $area, 'tones' => $tones, 'compact' => true])
                @empty
                    <li class="px-4 py-8 text-center text-[12.5px] text-ink/55"><i class="fa-regular fa-bell-slash text-lg text-ink/30 block mb-1"></i>{{ __('notifications.empty') }}</li>
                @endforelse
            </ul>
            <a href="{{ route($area.'.notifications.index') }}" class="block px-4 py-2.5 border-t border-black/5 text-center text-[12px] font-bold text-brand-deep hover:bg-brand-soft/40 rounded-b-xl">{{ __('notifications.view_all') }}</a>
        </div>
    </div>

    {{-- The signed-in user --}}
    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
        <button type="button" @click="open = ! open" class="flex items-center gap-2 rounded-xl ps-1 pe-2 py-1 border border-transparent hover:border-black/10 hover:bg-white transition" aria-haspopup="menu" :aria-expanded="open.toString()">
            <span class="w-9 h-9 shrink-0 rounded-full bg-linear-to-br from-brand to-brand-red text-white grid place-items-center text-[13px] font-extrabold shadow-sm">{{ $initials ?: '?' }}</span>
            <span class="hidden md:block min-w-0 text-start leading-tight max-w-44">
                <span class="block text-[13px] font-extrabold truncate">{{ $user->name }}</span>
                @if ($subtitle)<span class="block text-[11px] text-ink/50 truncate">{{ $subtitle }}</span>@endif
            </span>
            <i class="fa-solid fa-chevron-down text-[10px] text-ink/40 transition" :class="open && 'rotate-180'"></i>
        </button>
        <div x-show="open" x-cloak x-transition.opacity.scale.95.origin.top class="topbar-menu w-60" role="menu">
            <div class="px-3 py-2.5 mb-1 border-b border-black/5">
                <p class="text-[13px] font-extrabold truncate">{{ $user->name }}</p>
                @if ($showEmail)
                    <p class="text-[11.5px] text-ink/50 truncate" dir="ltr" style="text-align: start">{{ $user->email }}</p>
                @elseif ($subtitle)
                    <p class="text-[11.5px] text-ink/50 truncate">{{ $subtitle }}</p>
                @endif
            </div>
            <a href="{{ $profileUrl }}" role="menuitem" class="topbar-menu-item"><i class="fa-regular fa-user w-4 text-ink/45"></i> {{ __('accounts.profile.title') }}</a>
            <a href="{{ route($area.'.notifications.index') }}" role="menuitem" class="topbar-menu-item"><i class="fa-regular fa-bell w-4 text-ink/45"></i> {{ __('notifications.title') }}
                @if ($unread)<span class="ms-auto pill bg-rose-soft text-rose-deep">{{ $unread }}</span>@endif
            </a>
            <form method="POST" action="{{ $logoutUrl }}" class="mt-1 pt-1 border-t border-black/5">
                @csrf
                <button type="submit" role="menuitem" class="topbar-menu-item text-rose-deep hover:bg-rose-soft/60!"><i class="fa-solid fa-arrow-right-from-bracket w-4 rtl:rotate-180"></i> {{ __('common.sign_out') }}</button>
            </form>
        </div>
    </div>
</div>
