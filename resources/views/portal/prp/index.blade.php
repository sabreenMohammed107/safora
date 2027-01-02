@php
    $programTotal = $groups->sum(fn ($group) => $group->programs->count());
@endphp

<x-layouts.portal :title="__('prp.title')">
    <div class="max-w-2xl">
        <p class="text-[11.5px] font-bold text-ink/55">{{ __('prp.eyebrow') }}</p>
        <h1 class="text-xl font-extrabold">{{ __('prp.heading') }}</h1>
        @if ($programTotal > 0)
            <p class="text-[12.5px] text-ink/65 mt-0.5">{{ __('prp.lead', ['count' => $programTotal]) }}</p>
        @endif
    </div>

    @if ($programTotal === 0)
        {{-- The company's client sector has no linked PRP group (admin/haccp/program-sectors). --}}
        <div class="card p-10 text-center">
            <span class="mx-auto grid size-12 place-items-center rounded-xl bg-canvas text-ink/45"><i class="fa-solid fa-layer-group"></i></span>
            <p class="mt-3 font-extrabold">{{ __('prp.none.title') }}</p>
            <p class="mx-auto mt-1 max-w-md text-[12.5px] text-ink/65">{{ __('prp.none.body') }}</p>
        </div>
    @else

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach (['customized' => 'text-ink', 'reviewed' => 'text-emerald-deep', 'with_records' => 'text-teal-deep', 'open_nc' => $counters['open_nc'] ? 'text-rose-deep' : 'text-ink/40'] as $key => $color)
            <div class="card px-4 py-3">
                <p class="text-[11.5px] font-bold text-ink/65">{{ __('prp.counters.'.$key) }}</p>
                <p class="font-mono text-2xl font-bold mt-0.5 {{ $color }}">{{ $counters[$key] }}@if ($key === 'customized')<span class="text-ink/35 text-base"> / {{ $programTotal }}</span>@endif</p>
            </div>
        @endforeach
    </div>

    <div x-data="{ group: 'all' }" class="space-y-5">
    <div class="card p-3 flex flex-wrap items-center gap-2">
        <form method="GET" action="{{ route('portal.prp.index') }}" class="w-full sm:w-[420px]">
            <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2">
                <i class="fa-solid fa-magnifying-glass text-ink/50 text-xs"></i>
                <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('prp.search') }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/40" aria-label="{{ __('prp.search') }}">
            </label>
        </form>
        <div class="flex flex-wrap gap-1 rounded-xl bg-canvas p-1 max-w-full" role="tablist" aria-label="{{ __('prp.groups') }}">
            <button type="button" role="tab" @click="group = 'all'" :aria-selected="(group === 'all').toString()" :class="group === 'all' ? 'bg-white shadow-card text-ink' : 'text-ink/60 hover:text-ink'" class="px-3 py-1.5 rounded-lg text-[12px] font-bold">{{ __('prp.all_groups') }}</button>
            @foreach ($groups as $group)
                @continue($group->programs->isEmpty())
                <button type="button" role="tab" @click="group = '{{ $group->id }}'" :aria-selected="(group === '{{ $group->id }}').toString()" :class="group === '{{ $group->id }}' ? 'bg-white shadow-card text-ink' : 'text-ink/60 hover:text-ink'" class="px-3 py-1.5 rounded-lg text-[12px] font-bold whitespace-nowrap">{{ $group->label }}</button>
            @endforeach
        </div>
    </div>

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
        <section class="space-y-2" x-show="group === 'all' || group === '{{ $group->id }}'">
            <h2 class="flex items-center gap-2 text-[13.5px] font-extrabold text-ink/80"><i class="fa-solid {{ $group->icon }} text-brand-deep text-[12px]"></i> {{ $group->label }} <span class="font-mono text-[11px] text-ink/45">{{ $group->programs->count() }}</span></h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                @foreach ($group->programs as $program)
                    @php
                        $custom = $customs->get($program->id);
                        $stats = $recordsByProgram->get($program->id);
                    @endphp
                    <a href="{{ route('portal.prp.show', $program) }}" class="card p-4 hover:border-ink/25 transition flex flex-col gap-2">
                        <span class="flex items-start gap-3">
                            <span class="w-10 h-10 shrink-0 rounded-xl bg-brand-soft text-brand-deep flex items-center justify-center"><i class="fa-solid {{ $program->icon }}"></i></span>
                            <span class="min-w-0">
                                <span class="block font-mono text-[11px] font-bold text-brand-deep">{{ $program->code }}</span>
                                <span class="block font-extrabold leading-snug">{{ $program->name }}</span>
                                @if ($program->summary)<span class="block text-[11.5px] text-ink/60 mt-0.5">{{ $program->summary }}</span>@endif
                            </span>
                        </span>
                        <span class="mt-auto pt-1 flex flex-wrap items-center gap-1.5 text-[10.5px] font-bold">
                            <span @class(['px-1.5 py-0.5 rounded', 'bg-emerald-soft text-emerald-deep' => $custom?->isReviewed(), 'bg-teal-soft text-teal-deep' => $custom && ! $custom->isReviewed(), 'bg-canvas text-ink/60' => ! $custom])>
                                {{ $custom ? ($custom->isReviewed() ? __('prp.badges.reviewed') : __('prp.badges.version', ['version' => $custom->version])) : __('prp.badges.template') }}
                            </span>
                            <span class="px-1.5 py-0.5 rounded bg-canvas text-ink/60">{{ __('prp.badges.counts', ['forms' => $program->forms_count, 'records' => $stats->total ?? 0]) }}</span>
                            @if (($stats->open_nc ?? 0) > 0)<span class="px-1.5 py-0.5 rounded bg-rose-soft text-rose-deep">{{ trans_choice('prp.program.open_nc_count', $stats->open_nc, ['count' => $stats->open_nc]) }}</span>@endif
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach
    </div>
    @endif
</x-layouts.portal>
