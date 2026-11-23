@php
    use App\Enums\HazardGroup;
    use App\Enums\StageHazardClass;
    use App\Models\StageHazard;

    /** @var list<array{0: StageHazardClass, 1: string}> $classBars class → bar colour */
    $classBars = [[StageHazardClass::Ccp, 'bg-rose'], [StageHazardClass::Oprp, 'bg-amber'], [StageHazardClass::Prp, 'bg-teal']];
@endphp

<x-layouts.admin :title="__('reference.hazards.title')" :eyebrow="__('reference.eyebrow').' · GENERAL HAZARDS'" :heading="__('reference.hazards.title')" :intro="__('reference.hazards.intro')">
    <x-slot:breadcrumbs>
        <span class="text-ink/60">{{ __('reference.nav.group') }}</span>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('reference.nav.hazards') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="{{ route('admin.reference.general-hazards.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.hazards.new') }}</a>
    </x-slot:actions>

    <section class="card mb-5">
        <form method="GET" class="p-4 grid sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] gap-3 items-end">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('library.common.search') }}" class="fld mt-0!" aria-label="{{ __('library.common.search') }}">
            <select name="group" class="fld mt-0!" aria-label="{{ __('reference.fields.group') }}">
                <option value="">{{ __('reference.hazards.all_groups') }}</option>
                @foreach ([HazardGroup::Biological, HazardGroup::Chemical, HazardGroup::Physical, HazardGroup::Allergen] as $group)
                    <option value="{{ $group->value }}" @selected(($filters['group'] ?? '') === $group->value)>{{ $group->label() }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-dark"><i class="fa-solid fa-filter"></i> {{ __('common.apply') }}</button>
        </form>
        <div class="px-4 pb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11.5px] text-ink/55">
            <span class="font-bold">{{ __('reference.hazards.card.score_legend') }}</span>
            <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-emerald"></span>{{ __('reference.hazards.card.score_low') }}</span>
            <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-amber"></span>{{ __('reference.hazards.card.score_significant') }}</span>
            <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-rose"></span>{{ __('reference.hazards.card.score_high') }}</span>
        </div>
    </section>

    <div class="grid xl:grid-cols-2 gap-5 items-start">
        @forelse ($hazards as $hazard)
            @php
                $stats = $usage[$hazard->id] ?? null;
                $stages = $stats['stages'] ?? 0;
            @endphp
            <article @class(['card overflow-hidden flex flex-col', 'opacity-70' => ! $hazard->active]) aria-labelledby="hazard-{{ $hazard->id }}">
                {{-- Header: group icon, code, name, actions --}}
                <header class="p-4 flex items-start gap-3 border-b border-black/5">
                    <span class="w-11 h-11 shrink-0 rounded-xl grid place-items-center text-lg {{ $hazard->group?->badgeClasses() ?? 'bg-canvas text-ink/60' }}">
                        <i class="fa-solid {{ $hazard->group?->icon() ?? 'fa-layer-group' }}"></i>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="font-mono text-[12px] font-extrabold text-ink/70" dir="ltr">{{ $hazard->code }}</span>
                            <span class="pill {{ $hazard->group?->badgeClasses() ?? 'bg-canvas text-ink/70' }}">{{ $hazard->groupLabel() }}</span>
                            @unless ($hazard->active)
                                <span class="pill bg-canvas text-ink/55"><i class="fa-solid fa-pause"></i> {{ __('common.inactive') }}</span>
                            @endunless
                        </div>
                        <h2 id="hazard-{{ $hazard->id }}" class="font-extrabold text-[15px] leading-snug mt-1">{{ $hazard->name }}</h2>
                    </div>
                    <div class="flex items-center shrink-0">
                        <a href="{{ route('admin.reference.general-hazards.edit', $hazard) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $hazard->name }}"><i class="fa-solid fa-pen"></i></a>
                        @include('admin.reference.partials.delete-button', ['action' => route('admin.reference.general-hazards.destroy', $hazard), 'name' => $hazard->code])
                    </div>
                </header>

                {{-- Usage metrics --}}
                <dl class="grid grid-cols-2 sm:grid-cols-4 border-b border-black/5 bg-canvas/40 text-center">
                    <div class="p-3">
                        <dt class="text-[11px] font-bold text-ink/55"><i class="fa-solid fa-box-open"></i> {{ __('reference.fields.products') }}</dt>
                        <dd class="font-mono text-xl font-extrabold mt-0.5">{{ $stats['products'] ?? 0 }}</dd>
                    </div>
                    <div class="p-3 border-s border-black/5">
                        <dt class="text-[11px] font-bold text-ink/55"><i class="fa-solid fa-diagram-project"></i> {{ __('reference.fields.stages') }}</dt>
                        <dd class="font-mono text-xl font-extrabold mt-0.5">{{ $stages }}</dd>
                    </div>
                    <div class="p-3 border-t sm:border-t-0 sm:border-s border-black/5">
                        <dt class="text-[11px] font-bold text-ink/55">{{ __('reference.fields.severity') }}</dt>
                        <dd class="font-mono text-xl font-extrabold mt-0.5" dir="ltr">@include('admin.reference.hazards.partials.range', ['min' => $stats['severity_min'] ?? null, 'max' => $stats['severity_max'] ?? null])</dd>
                    </div>
                    <div class="p-3 border-t border-s sm:border-t-0 border-black/5">
                        <dt class="text-[11px] font-bold text-ink/55">{{ __('reference.fields.likelihood') }}</dt>
                        <dd class="font-mono text-xl font-extrabold mt-0.5" dir="ltr">@include('admin.reference.hazards.partials.range', ['min' => $stats['likelihood_min'] ?? null, 'max' => $stats['likelihood_max'] ?? null])</dd>
                    </div>
                </dl>

                <div class="p-4 space-y-4 flex-1">
                    {{-- Top score + class split --}}
                    @if ($stages > 0)
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="pill font-mono {{ StageHazard::scoreBadgeClasses($stats['top_score']) }}">
                                {{ __('reference.hazards.card.top_score') }}: <span dir="ltr">{{ $stats['top_score'] ?? '—' }}</span>
                            </span>
                            <div class="flex-1 min-w-40">
                                <div class="flex h-2 rounded-full overflow-hidden bg-canvas" role="img" aria-label="{{ __('reference.fields.plan_class') }}">
                                    @foreach ($classBars as [$class, $bar])
                                        @php($count = $stats['classes'][$class->value])
                                        @if ($count > 0)
                                            <span class="{{ $bar }}" style="width: {{ round($count / $stages * 100, 2) }}%"></span>
                                        @endif
                                    @endforeach
                                </div>
                                <div class="flex flex-wrap gap-1.5 mt-1.5">
                                    @foreach ($classBars as [$class, $bar])
                                        @php($count = $stats['classes'][$class->value])
                                        <span @class(['pill text-[10.5px] font-mono', $class->badgeClasses() => $count > 0, 'bg-canvas text-ink/35' => $count === 0])>{{ $class->label() }} {{ $count }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Specific hazards of the Saudi register --}}
                    <div>
                        <h3 class="text-[12px] font-extrabold text-ink/60 mb-2"><i class="fa-solid fa-microscope text-brand-deep"></i> {{ __('reference.hazards.card.specific') }} <span class="font-mono text-ink/40">({{ $hazard->saudiHazards->count() }})</span></h3>
                        @if ($hazard->saudiHazards->isEmpty())
                            <p class="text-[12.5px] text-ink/45">{{ __('reference.hazards.card.specific_empty') }}</p>
                        @else
                            <ul class="grid sm:grid-cols-2 gap-2">
                                @foreach ($hazard->saudiHazards as $saudi)
                                    <li>
                                        <a href="{{ route('admin.haccp.hazards.edit', $saudi) }}" class="h-full flex items-start gap-2.5 rounded-xl border border-black/5 bg-white p-2.5 hover:border-brand hover:bg-brand-soft/40 transition">
                                            <span class="w-8 h-8 shrink-0 rounded-lg grid place-items-center text-[13px] {{ $saudi->group->badgeClasses() }}"><i class="fa-solid {{ $saudi->group->icon() }}"></i></span>
                                            <span class="min-w-0">
                                                <span class="block text-[13px] font-bold leading-snug">{{ $saudi->name }}</span>
                                                <span class="flex flex-wrap items-center gap-x-2 text-[11px] text-ink/50">
                                                    <span class="font-mono font-bold" dir="ltr">{{ $saudi->code }}</span>
                                                    @if (filled($saudi->sub_type))<span>{{ $saudi->sub_type }}</span>@endif
                                                    @if ($saudi->typical_severity)<span dir="ltr">S {{ $saudi->typical_severity }}</span>@endif
                                                </span>
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    {{-- Riskiest stages and their products --}}
                    <div>
                        <h3 class="text-[12px] font-extrabold text-ink/60 mb-2"><i class="fa-solid fa-route text-brand-deep"></i> {{ __('reference.hazards.card.riskiest') }}</h3>
                        @if ($hazard->riskiestStageHazards->isEmpty())
                            <p class="text-[12.5px] text-ink/45">{{ __('reference.hazards.used_at_empty') }}</p>
                        @else
                            <ul class="rounded-xl border border-black/5 divide-y divide-black/5 overflow-hidden">
                                @foreach ($hazard->riskiestStageHazards as $row)
                                    <li>
                                        <a href="{{ route('admin.reference.products.show', $row->stage->product).'#row-'.$row->id }}" class="flex flex-wrap sm:flex-nowrap items-center gap-x-3 gap-y-1.5 px-3 py-2 hover:bg-canvas/60">
                                            <span class="min-w-0 flex-1 basis-full sm:basis-0">
                                                <span class="block text-[12.5px] font-bold truncate">{{ $row->stage->product->name }}</span>
                                                <span class="flex items-center gap-1.5 text-[11px] text-ink/50 min-w-0">
                                                    <span class="font-mono shrink-0" dir="ltr">{{ $row->stage->code }}</span>
                                                    <span class="truncate">{{ $row->stage->name }}</span>
                                                </span>
                                            </span>
                                            <span class="flex items-center gap-1 shrink-0 font-mono text-[11px]" dir="ltr">
                                                <span class="pill bg-canvas text-ink/70" title="{{ __('reference.fields.severity') }}">S {{ $row->severity ?? '—' }}</span>
                                                <span class="pill bg-canvas text-ink/70" title="{{ __('reference.fields.likelihood') }}">L {{ $row->likelihood ?? '—' }}</span>
                                                <span class="pill font-extrabold {{ StageHazard::scoreBadgeClasses($row->score()) }}" title="{{ __('reference.fields.score') }}">{{ $row->score() ?? '—' }}</span>
                                            </span>
                                            @if ($row->plan_class)
                                                <span class="pill text-[10.5px] shrink-0 {{ $row->plan_class->badgeClasses() }}">{{ $row->plan_class->label() }}</span>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>

                @if ($stages > $hazard->riskiestStageHazards->count())
                    <footer class="px-4 py-2.5 border-t border-black/5 bg-canvas/40 text-end">
                        <a href="{{ route('admin.reference.general-hazards.edit', $hazard) }}#used-at" class="text-[12px] font-bold text-brand-deep hover:underline">
                            {{ __('reference.hazards.card.view_all', ['count' => $stages]) }} <i class="fa-solid fa-arrow-left ltr:rotate-180"></i>
                        </a>
                    </footer>
                @endif
            </article>
        @empty
            <div class="card p-10 text-center text-ink/55 xl:col-span-2">{{ __('library.common.empty') }}</div>
        @endforelse
    </div>
</x-layouts.admin>
