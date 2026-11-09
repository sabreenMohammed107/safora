<x-layouts.portal :title="__('team.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">HACCP · TEAM · {{ $branch->name }}</p>
            <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-people-group text-brand-deep"></i> {{ __('team.title') }}</h1>
            <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('team.intro') }}</p>
        </div>
        @can('records.create')
            <a href="{{ route('portal.haccp-team.create') }}" class="btn-primary"><i class="fa-solid fa-user-plus"></i> {{ __('team.new') }}</a>
        @endcan
    </div>

    @if (! $hasLeader)
        <p class="card px-5 py-3 text-[12.5px] text-amber-deep bg-amber-soft/40"><i class="fa-solid fa-triangle-exclamation"></i> {{ __('team.no_leader') }}</p>
    @endif
    @if ($expired)
        <p class="card px-5 py-3 text-[12.5px] text-rose-deep bg-rose-soft/40"><i class="fa-solid fa-calendar-xmark"></i> {{ trans_choice('team.expired_count', $expired, ['count' => $expired]) }}</p>
    @endif

    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
        @forelse ($members as $member)
            <article @class(['card p-4 flex flex-col gap-1.5', 'ring-2 ring-brand/40' => $member->isLeader()])>
                <div class="flex items-start gap-2">
                    <span @class(['pill', 'bg-brand-soft text-brand-deep' => $member->isLeader(), 'bg-canvas text-ink/70' => ! $member->isLeader()])>{{ $member->role->label() }}</span>
                    @if ($member->trainingExpired())<span class="pill bg-rose-soft text-rose-deep ms-auto">{{ __('team.training_expired') }}</span>@endif
                </div>
                <h2 class="font-extrabold leading-snug">{{ $member->name }}</h2>
                @if ($member->job_title)<p class="text-[12px] text-ink/60">{{ $member->job_title }}</p>@endif
                <p class="text-[11.5px] text-ink/55"><i class="fa-solid fa-user text-[10px]"></i> {{ $member->user ? $member->user->email : __('team.not_linked') }}</p>
                @if ($member->qualification)<p class="text-[12px]"><span class="font-bold">{{ __('team.fields.qualification') }}:</span> {{ $member->qualification }}</p>@endif
                @if ($member->training_expires_on)<p class="text-[12px]"><span class="font-bold">{{ __('team.fields.training_expires_on') }}:</span> <span class="font-mono">{{ $member->training_expires_on->toDateString() }}</span></p>@endif
                @if ($member->backup)<p class="text-[12px]"><span class="font-bold">{{ __('team.fields.backup') }}:</span> {{ $member->backup->name }}</p>@endif
                @if ($member->responsibilities)<p class="text-[12px] text-ink/70">{{ $member->responsibilities }}</p>@endif
                @can('records.edit')
                    <a href="{{ route('portal.haccp-team.edit', $member) }}" class="btn-ghost mt-auto self-start"><i class="fa-solid fa-pen"></i> {{ __('common.edit') }}</a>
                @endcan
            </article>
        @empty
            <p class="card px-5 py-10 text-center text-[13px] text-ink/55 md:col-span-2 xl:col-span-3">{{ __('team.empty') }}</p>
        @endforelse
    </div>
</x-layouts.portal>
