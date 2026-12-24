@php use App\Enums\ViolationStatus; @endphp

{{-- Portal «المخالفات»: counters, status tabs and the list (managers: the branch's violations, reporters: their own). --}}
<x-layouts.portal :title="__('violations.title')">
    <section class="card p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-rose-soft text-rose"><i class="fa-solid fa-triangle-exclamation text-lg"></i></span>
                <div>
                    <h1 class="font-extrabold text-lg">{{ __('violations.title') }}</h1>
                    <p class="text-[12.5px] text-ink/65 mt-0.5 max-w-2xl">{{ __('violations.intro') }}</p>
                    @unless ($managing)
                        <p class="text-[11.5px] text-ink/50 mt-1"><i class="fa-solid fa-circle-info"></i> {{ __('violations.own_only') }}</p>
                    @endunless
                </div>
            </div>
            @if ($canReport)
                @if ($branchOpen)
                    <a href="{{ route('portal.violations.create') }}" class="btn-danger px-4 py-2 text-xs font-bold"><i class="fa-solid fa-plus"></i> {{ __('violations.new') }}</a>
                @else
                    <span class="text-[12px] font-bold text-ink/55"><i class="fa-solid fa-code-branch"></i> {{ __('violations.choose_branch') }}</span>
                @endif
            @endif
        </div>

        <div class="mt-4 grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach (['all' => 'text-ink', 'open' => 'text-rose', 'closed' => 'text-emerald', 'month' => 'text-teal-deep'] as $key => $color)
                <div class="rounded-xl bg-canvas px-4 py-3">
                    <p class="text-[11px] font-bold text-ink/60">{{ __('violations.stats.'.$key) }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5 {{ $color }}">{{ $counts[$key] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="card overflow-hidden">
        <nav class="flex gap-1 border-b border-black/5 px-3 pt-3 text-[13px]" aria-label="{{ __('violations.title') }}">
            @foreach (['all' => null, 'open' => ViolationStatus::Open, 'closed' => ViolationStatus::Closed] as $key => $tab)
                @php
                    $current = $status === $tab;
                @endphp
                <a href="{{ route('portal.violations.index', $tab ? ['status' => $tab->value] : []) }}" @if ($current) aria-current="page" @endif
                   @class(['px-3 py-2 rounded-t-lg font-bold border-b-2 -mb-px', 'border-rose text-rose-deep' => $current, 'border-transparent text-ink/55 hover:text-ink' => ! $current])>
                    {{ __('violations.tabs.'.$key) }} <span class="font-mono text-[11px] opacity-60">{{ $counts[$key] }}</span>
                </a>
            @endforeach
        </nav>

        @forelse ($violations as $violation)
            <a href="{{ route('portal.violations.show', $violation) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-black/5 px-5 py-3.5 hover:bg-canvas transition">
                <span @class(['grid size-9 shrink-0 place-items-center rounded-lg', 'bg-rose-soft text-rose' => $violation->isOpen(), 'bg-emerald-soft text-emerald-deep' => ! $violation->isOpen()])>
                    <i @class(['fa-solid', 'fa-triangle-exclamation' => $violation->isOpen(), 'fa-circle-check' => ! $violation->isOpen()])></i>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-[11.5px] font-bold text-ink/50" dir="ltr">{{ $violation->code }}</span>
                        <span class="font-extrabold text-ink truncate">{{ \Illuminate\Support\Str::limit($violation->description, 90) }}</span>
                    </p>
                    <p class="mt-0.5 flex flex-wrap gap-x-3 gap-y-0.5 text-[11.5px] text-ink/60">
                        <span><i class="fa-solid fa-id-badge"></i> {{ $violation->violator_number }}</span>
                        <span><i class="fa-solid fa-location-dot"></i> {{ $violation->location }}</span>
                        <span><i class="fa-regular fa-clock"></i> <span dir="ltr">{{ $violation->occurred_at->format('Y-m-d H:i') }}</span></span>
                        <span><i class="fa-solid fa-code-branch"></i> {{ $violation->branch->name }}</span>
                        <span><i class="fa-solid fa-paperclip"></i> {{ trans_choice('violations.media_count', count($violation->media ?? []), ['count' => count($violation->media ?? [])]) }}</span>
                    </p>
                </div>
                <span @class(['pill shrink-0', 'bg-rose-soft text-rose-deep' => $violation->isOpen(), 'bg-emerald-soft text-emerald-deep' => ! $violation->isOpen()])>{{ $violation->status->label() }}</span>
            </a>
        @empty
            <div class="p-10 text-center text-ink/55">
                <i class="fa-solid fa-shield-halved text-3xl text-emerald"></i>
                <p class="mt-2 font-bold">{{ __('violations.empty') }}</p>
                @if ($canReport)<p class="text-[12px] mt-1">{{ __('violations.empty_hint') }}</p>@endif
            </div>
        @endforelse

        @if ($violations->hasPages())<div class="px-4 py-3">{{ $violations->links() }}</div>@endif
    </section>
</x-layouts.portal>
