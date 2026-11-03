<x-layouts.portal :title="__('prp.title')">
    <div>
        <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">HACCP · PRPs</p>
        <h1 class="text-2xl font-extrabold mt-1">{{ __('prp.title') }}</h1>
        <p class="text-sm text-ink/65 mt-1 max-w-2xl">{{ __('prp.intro') }}</p>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach (['customized' => 'text-ink', 'reviewed' => 'text-emerald', 'with_records' => 'text-teal-deep', 'open_nc' => 'text-rose-deep'] as $key => $color)
            <div class="card px-4 py-3">
                <p class="text-[11px] font-bold text-ink/65">{{ __('prp.counters.'.$key) }}</p>
                <p class="font-mono text-2xl font-bold mt-0.5 {{ $color }}">{{ $counters[$key] }}</p>
            </div>
        @endforeach
    </div>

    <form method="GET" action="{{ route('portal.prp.index') }}" class="card p-3 flex gap-2">
        <label class="flex-1 flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3">
            <i class="fa-solid fa-magnifying-glass text-ink/45 text-xs"></i>
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('prp.search') }}" class="bg-transparent outline-none text-sm w-full py-2" aria-label="{{ __('prp.search') }}">
        </label>
        <button type="submit" class="btn-dark">{{ __('common.search') }}</button>
    </form>

    @if ($matches !== null)
        <section class="card">
            <header class="px-5 py-3 border-b border-black/5"><h2 class="font-extrabold">{{ __('prp.matching_forms') }} <span class="font-mono text-xs text-ink/50">{{ $matches->count() }}</span></h2></header>
            <ul class="divide-y divide-black/5">
                @forelse ($matches as $form)
                    <li class="px-5 py-2.5 flex items-center gap-3 text-[13px]">
                        <span class="font-mono text-[11.5px] font-bold w-24 shrink-0">{{ $form->code }}</span>
                        <span class="flex-1 min-w-0"><span class="font-bold">{{ $form->title }}</span>
                            <span class="block text-[11px] text-ink/55">{{ $form->program->code }} · {{ $form->program->name }} @if ($form->eib_code)· EIB {{ $form->eib_code }}@endif</span></span>
                        @can('records.view')
                            <a href="{{ route('portal.prp.forms.show', $form) }}" class="btn-ghost">{{ __('prp.open') }}</a>
                        @endcan
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-ink/55">{{ __('prp.no_match') }}</li>
                @endforelse
            </ul>
        </section>
    @endif

    @foreach ($groups as $group)
        @continue($group->programs->isEmpty())
        <section>
            <h2 class="text-[13px] font-extrabold text-ink/65 mb-2"><i class="fa-solid {{ $group->icon }} text-[11px]"></i> {{ $group->label }}</h2>
            <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3">
                @foreach ($group->programs as $program)
                    @php
                        $custom = $customs->get($program->id);
                        $stats = $recordsByProgram->get($program->id);
                    @endphp
                    <a href="{{ route('portal.prp.show', $program) }}" class="card p-4 flex gap-3 hover:ring-2 hover:ring-brand transition">
                        <span class="w-10 h-10 shrink-0 rounded-xl bg-brand-soft text-brand-deep flex items-center justify-center"><i class="fa-solid {{ $program->icon }}"></i></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-mono text-[10.5px] text-ink/50">{{ $program->code }}</span>
                            <span class="block font-extrabold leading-snug">{{ $program->name }}</span>
                            <span class="mt-1.5 flex flex-wrap gap-1 text-[10.5px]">
                                <span class="pill bg-canvas text-ink/60"><i class="fa-solid fa-table-list text-[9px]"></i> {{ $program->forms_count }}</span>
                                @if ($custom)
                                    <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $custom->isReviewed(), 'bg-amber-soft text-amber-deep' => ! $custom->isReviewed()])>{{ __($custom->isReviewed() ? 'prp.badges.reviewed' : 'prp.badges.customized') }}</span>
                                @endif
                                @if ($stats)
                                    <span class="pill bg-teal-soft text-teal-deep">{{ trans_choice('prp.program.records_count', $stats->total, ['count' => $stats->total]) }}</span>
                                    @if ($stats->open_nc > 0)<span class="pill bg-rose-soft text-rose-deep">{{ trans_choice('prp.program.open_nc_count', $stats->open_nc, ['count' => $stats->open_nc]) }}</span>@endif
                                @endif
                            </span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach
</x-layouts.portal>
