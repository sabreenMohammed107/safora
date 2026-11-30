{{-- All of the signed-in user's notifications, in their own area's layout (admin, agent or portal). --}}
@php
    $tones = [
        'emerald' => 'bg-emerald-soft text-emerald-deep',
        'rose' => 'bg-rose-soft text-rose-deep',
        'amber' => 'bg-amber-soft text-amber-deep',
        'teal' => 'bg-teal-soft text-teal-deep',
    ];
    $unread = request()->user()->unreadNotifications()->count();
@endphp

<x-dynamic-component :component="'layouts.'.$area" :title="__('notifications.title')">
    <section class="card max-w-3xl">
        <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-4 border-b border-black/5">
            <div>
                <h1 class="text-xl font-extrabold"><i class="fa-regular fa-bell text-brand-deep"></i> {{ __('notifications.title') }}</h1>
                <p class="text-[12.5px] text-ink/60 mt-0.5">{{ __('notifications.intro') }}</p>
            </div>
            @if ($unread)
                <form method="POST" action="{{ route($area.'.notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="btn-ghost"><i class="fa-solid fa-check-double"></i> {{ __('notifications.mark_all') }}</button>
                </form>
            @endif
        </div>
        <ul class="divide-y divide-black/5">
            @forelse ($notifications as $notification)
                @include('notifications.partials.item', ['notification' => $notification, 'area' => $area, 'tones' => $tones, 'compact' => false])
            @empty
                <li class="px-5 py-12 text-center text-[13px] text-ink/55"><i class="fa-regular fa-bell-slash text-2xl text-ink/25 block mb-2"></i>{{ __('notifications.empty') }}</li>
            @endforelse
        </ul>
        @if ($notifications->hasPages())<div class="px-5 py-3 border-t border-black/5">{{ $notifications->links() }}</div>@endif
    </section>
</x-dynamic-component>
