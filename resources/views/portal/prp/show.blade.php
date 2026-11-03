@php use App\Models\HaccpProgramCustom; @endphp

<x-layouts.portal :title="$program->code.' — '.$program->name">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('portal.prp.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ __('prp.title') }}</a>
            <p class="font-mono text-[11px] text-ink/50 mt-2">{{ $program->code }} · {{ $program->group?->label }}</p>
            <h1 class="text-2xl font-extrabold">{{ $program->name }}</h1>
            <p class="mt-1">
                @if ($custom)
                    <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $custom->isReviewed(), 'bg-amber-soft text-amber-deep' => ! $custom->isReviewed()])>{{ __($custom->isReviewed() ? 'prp.badges.reviewed' : 'prp.badges.customized') }} · v{{ $custom->version }}</span>
                @else
                    <span class="pill bg-canvas text-ink/60">{{ __('prp.badges.template') }}</span>
                @endif
            </p>
        </div>
        @can('prp.customize')
            <a href="{{ route('portal.prp.customize.edit', $program) }}" class="btn-ghost"><i class="fa-solid fa-pen-to-square"></i> {{ __('prp.program.customize') }}</a>
        @endcan
    </div>

    <div class="grid xl:grid-cols-[minmax(0,1fr)_380px] gap-5 items-start">
        <section class="card">
            <header class="px-5 py-3 border-b border-black/5"><h2 class="font-extrabold">{{ __('prp.program.content') }}</h2></header>
            <dl class="p-5 space-y-4 text-[13.5px] leading-relaxed">
                @foreach ($content as $field => $text)
                    @continue(blank($text))
                    <div>
                        <dt class="lbl">{{ __('haccp.fields.'.$field) }}</dt>
                        <dd class="mt-1 whitespace-pre-line">{{ $text }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <div class="space-y-5">
            <section class="card">
                <header class="px-5 py-3 border-b border-black/5"><h2 class="font-extrabold">{{ __('prp.program.forms') }} <span class="font-mono text-xs text-ink/50">{{ $forms->count() }}</span></h2></header>
                <ul class="divide-y divide-black/5">
                    @foreach ($forms as $form)
                        @php($stats = $recordCounts->get($form->id))
                        <li class="px-5 py-2.5 flex items-center gap-3 text-[13px]">
                            <span class="min-w-0 flex-1">
                                <span class="font-mono text-[10.5px] text-ink/50">{{ $form->code }}</span>
                                <span class="block font-bold leading-snug">{{ $form->title }}</span>
                                @if ($stats)
                                    <span class="text-[10.5px] text-teal-deep">{{ trans_choice('prp.program.records_count', $stats->total, ['count' => $stats->total]) }}</span>
                                    @if ($stats->open_nc > 0)<span class="text-[10.5px] text-rose-deep">· {{ trans_choice('prp.program.open_nc_count', $stats->open_nc, ['count' => $stats->open_nc]) }}</span>@endif
                                @endif
                            </span>
                            @can('records.view')
                                <a href="{{ route('portal.prp.forms.show', $form) }}" class="btn-ghost">{{ __('prp.open') }}</a>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="card">
                <header class="px-5 py-3 border-b border-black/5"><h2 class="font-extrabold">{{ __('prp.program.revisions') }}</h2></header>
                <ol class="p-5 space-y-2.5 text-[12.5px]">
                    @forelse ($revisions as $revision)
                        <li class="flex gap-2">
                            <span class="mt-1.5 w-2 h-2 shrink-0 rounded-full {{ $revision->action === 'reviewed' ? 'bg-emerald' : 'bg-teal' }}"></span>
                            <span>
                                <span class="font-bold">v{{ $revision->version }} · {{ __('prp.revision_actions.'.$revision->action) }}</span>
                                <span class="block text-[11px] text-ink/55">{{ $revision->person }} · <span class="font-mono">{{ $revision->created_at->format('Y-m-d H:i') }}</span></span>
                            </span>
                        </li>
                    @empty
                        <li class="text-ink/55">{{ __('prp.program.no_revisions') }}</li>
                    @endforelse
                </ol>
            </section>
        </div>
    </div>
</x-layouts.portal>
