{{-- Hazards (11_ClientCenter.html, hazards): one card per general hazard (LH) in the branch's product plans, with
     its Saudi-registry hazards (HZ), counts, S / L ranges, the class split, the riskiest stages and every linked product.
     Search and type filter run in the browser over all cards. --}}
@php
    use App\Enums\StageHazardClass;
    use App\Http\Controllers\Portal\PlanHazardController;
    use App\Models\StageHazard;
    use App\Services\Haccp\PlanSlice;

    $scope = $branch?->name ?? __('product_plans.all_branches');
    $classBar = ['CCP' => 'bg-rose', 'OPRP' => 'bg-amber', 'PRP' => 'bg-teal'];
    $groupTone = fn ($group): string => $group?->badgeClasses() ?? 'bg-canvas text-ink/60';
    $groupIcon = fn ($group): string => $group?->icon() ?? 'fa-layer-group';
@endphp

<x-layouts.portal :title="__('product_plans.plan_hazards.title')">
    <div class="space-y-4" x-data="{
            q: @js($filters['q'] ?? ''),
            group: @js($filters['group'] ?? ''),
            shown: {{ count($cards) }},
            apply() {
                const needle = window.normalizeSearch(this.q);
                let shown = 0;
                this.$root.querySelectorAll('[data-hazard]').forEach((card) => {
                    card.searchText ??= window.normalizeSearch(card.dataset.search);
                    const match = (needle === '' || card.searchText.includes(needle)) && (this.group === '' || card.dataset.group === this.group);
                    card.hidden = ! match;
                    shown += match ? 1 : 0;
                });
                this.shown = shown;
            },
        }" x-init="apply(); $watch('q', () => apply()); $watch('group', () => apply())">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold">{{ __('product_plans.plan_hazards.title') }}</h1>
                <p class="text-[12.5px] text-ink/65 mt-0.5 max-w-4xl">{{ __('product_plans.plan_hazards.intro', ['branch' => $scope]) }}</p>
            </div>
            <span class="px-3 py-1.5 rounded-lg bg-emerald-soft text-emerald-deep text-[12px] font-bold"><i class="fa-solid fa-boxes-stacked text-[10px]"></i> {{ __('product_plans.plan_hazards.badge', ['products' => $productCount, 'hazards' => count($cards)]) }}</span>
        </div>

        <div class="card">
            <div class="p-3 grid sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] gap-2">
                <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2">
                    <i class="fa-solid fa-magnifying-glass text-ink/50 text-xs"></i>
                    <input type="search" x-model="q" @keydown.escape="q = ''" placeholder="{{ __('product_plans.plan_hazards.search') }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/40" aria-label="{{ __('product_plans.plan_hazards.search') }}" autocomplete="off">
                </label>
                <select x-model="group" class="fld mt-0!" aria-label="{{ __('reference.fields.group') }}">
                    <option value="">{{ __('product_plans.plan_hazards.all_groups') }}</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group?->value ?? PlanHazardController::MIXED }}">{{ $group?->label() ?? __('reference.hazards.mixed_group') }}</option>
                    @endforeach
                </select>
            </div>
            <div class="px-4 pb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11.5px] text-ink/55">
                <span class="font-bold">{{ __('product_plans.plan_hazards.legend') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-emerald"></span>{{ __('product_plans.plan_hazards.legend_low') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-amber"></span>{{ __('product_plans.plan_hazards.legend_significant') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-rose"></span>{{ __('product_plans.plan_hazards.legend_high') }}</span>
                <span class="ms-auto font-mono" dir="ltr"><span x-text="shown">{{ count($cards) }}</span> / {{ count($cards) }}</span>
            </div>
        </div>

        <div class="grid xl:grid-cols-2 gap-5 items-start">
            @foreach ($cards as $card)
                @php
                    $hazard = $card['hazard'];
                    $group = $hazard?->group;
                    $saudi = $hazard?->saudiHazards ?? collect();
                    $search = implode(' ', [
                        $card['code'],
                        ...array_values($hazard?->getTranslations('name') ?? []),
                        ...$saudi->flatMap(fn ($item): array => [$item->code, ...array_values($item->getTranslations('name'))])->all(),
                    ]);
                    $productTotal = count($card['products']);
                @endphp
                <article class="card overflow-hidden flex flex-col" data-hazard data-group="{{ $group?->value ?? PlanHazardController::MIXED }}" data-search="{{ $search }}" x-data="{ open: false }">
                    <header class="p-4 flex items-start gap-3 border-b border-black/5">
                        <span class="w-11 h-11 shrink-0 rounded-xl grid place-items-center text-lg {{ $groupTone($group) }}"><i class="fa-solid {{ $groupIcon($group) }}"></i></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-mono text-[12px] font-extrabold text-ink/70" dir="ltr">{{ $card['code'] }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $groupTone($group) }}">{{ $group?->label() ?? __('reference.hazards.mixed_group') }}</span>
                            </div>
                            <h2 class="font-extrabold text-[15px] leading-snug mt-1">{{ $hazard?->getTranslation('name', 'ar', false) ?: ($hazard?->name ?? $card['code']) }}</h2>
                            @if ($english = $hazard?->getTranslation('name', 'en', false))
                                <p class="text-[11.5px] text-ink/50 leading-snug" dir="ltr" style="text-align: start">{{ $english }}</p>
                            @endif
                        </div>
                    </header>

                    <dl class="grid grid-cols-2 sm:grid-cols-4 border-b border-black/5 bg-canvas/40 text-center">
                        <div class="p-3"><dt class="text-[11px] font-bold text-ink/55"><i class="fa-solid fa-box-open"></i> {{ __('reference.fields.products') }}</dt><dd class="font-mono text-xl font-extrabold mt-0.5">{{ $productTotal }}</dd></div>
                        <div class="p-3 border-s border-black/5"><dt class="text-[11px] font-bold text-ink/55"><i class="fa-solid fa-diagram-project"></i> {{ __('reference.fields.stages') }}</dt><dd class="font-mono text-xl font-extrabold mt-0.5">{{ $card['stages'] }}</dd></div>
                        <div class="p-3 border-t sm:border-t-0 sm:border-s border-black/5"><dt class="text-[11px] font-bold text-ink/55">{{ __('product_plans.plan_hazards.severity') }}</dt><dd class="font-mono text-xl font-extrabold mt-0.5" dir="ltr">{{ $card['severity'] }}</dd></div>
                        <div class="p-3 border-t border-s sm:border-t-0 border-black/5"><dt class="text-[11px] font-bold text-ink/55">{{ __('product_plans.plan_hazards.likelihood') }}</dt><dd class="font-mono text-xl font-extrabold mt-0.5" dir="ltr">{{ $card['likelihood'] }}</dd></div>
                    </dl>

                    <div class="p-4 space-y-4 flex-1">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold font-mono {{ StageHazard::scoreBadgeClasses($card['top']) }}">{{ __('product_plans.plan_hazards.top_score') }}: <span dir="ltr">{{ $card['top'] ?? '—' }}</span></span>
                            <div class="flex-1 min-w-40">
                                <div class="flex h-2 rounded-full overflow-hidden bg-canvas" role="img" aria-label="CCP {{ $card['classes']['CCP'] }} · OPRP {{ $card['classes']['OPRP'] }} · PRP {{ $card['classes']['PRP'] }}">
                                    @foreach (['CCP', 'OPRP', 'PRP'] as $class)
                                        @if ($card['classes'][$class])<span class="{{ $classBar[$class] }}" style="width: {{ $card['classes'][$class] / max(1, $card['stages']) * 100 }}%"></span>@endif
                                    @endforeach
                                </div>
                                <div class="flex flex-wrap gap-1.5 mt-1.5">
                                    @foreach (['CCP', 'OPRP', 'PRP'] as $class)
                                        <span @class(['px-1.5 py-0.5 rounded-full font-mono text-[10.5px] font-bold', StageHazardClass::from($class)->badgeClasses() => $card['classes'][$class] > 0, 'bg-canvas text-ink/35' => $card['classes'][$class] === 0])>{{ $class }} {{ $card['classes'][$class] }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div>
                            <h3 class="text-[12px] font-extrabold text-ink/60 mb-2"><i class="fa-solid fa-microscope text-brand-deep"></i> {{ __('product_plans.plan_hazards.saudi') }} <span class="font-mono text-ink/40">({{ $saudi->count() }})</span></h3>
                            @if ($saudi->isEmpty())
                                <p class="text-[12.5px] text-ink/45">{{ __('product_plans.plan_hazards.saudi_none') }}</p>
                            @else
                                <ul class="grid sm:grid-cols-2 gap-2">
                                    @foreach ($saudi as $item)
                                        <li class="h-full flex items-start gap-2.5 rounded-xl border border-black/5 bg-white p-2.5">
                                            <span class="w-8 h-8 shrink-0 rounded-lg grid place-items-center text-[13px] {{ $groupTone($item->group) }}"><i class="fa-solid {{ $groupIcon($item->group) }}"></i></span>
                                            <span class="min-w-0">
                                                <span class="block text-[13px] font-bold leading-snug">{{ $item->name ?: $item->code }}</span>
                                                <span class="flex flex-wrap items-center gap-x-2 text-[11px] text-ink/50"><span class="font-mono font-bold" dir="ltr">{{ $item->code }}</span>@if ($item->group)<span>{{ $item->group->label() }}</span>@endif</span>
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>

                        <div>
                            <h3 class="text-[12px] font-extrabold text-ink/60 mb-2"><i class="fa-solid fa-route text-brand-deep"></i> {{ __('product_plans.plan_hazards.top_stages') }}</h3>
                            <ul class="rounded-xl border border-black/5 divide-y divide-black/5 overflow-hidden">
                                @foreach (array_slice($card['rows'], 0, 4) as $row)
                                    <li>
                                        <a href="{{ route('portal.product-plans.show', $row['product']->code).'#stage-'.$row['stage']['code'] }}" class="w-full flex flex-wrap sm:flex-nowrap items-center gap-x-3 gap-y-1.5 px-3 py-2 hover:bg-canvas/60">
                                            <span class="min-w-0 flex-1 basis-full sm:basis-0">
                                                <span class="block text-[12.5px] font-bold truncate">{{ $row['product']->getTranslation('name', 'ar', false) ?: $row['product']->name }}</span>
                                                <span class="flex items-center gap-1.5 text-[11px] text-ink/50 min-w-0"><span class="font-mono shrink-0" dir="ltr">{{ $row['stage']['code'] }}</span><span class="truncate">{{ PlanSlice::text($row['stage']['name']) }}</span></span>
                                            </span>
                                            <span class="flex items-center gap-1 shrink-0 font-mono text-[11px] font-bold" dir="ltr">
                                                <span class="px-1.5 py-0.5 rounded-full bg-canvas text-ink/70" title="{{ __('product_plans.plan_hazards.severity') }}">S {{ $row['s'] ?? '—' }}</span>
                                                <span class="px-1.5 py-0.5 rounded-full bg-canvas text-ink/70" title="{{ __('product_plans.plan_hazards.likelihood') }}">L {{ $row['l'] ?? '—' }}</span>
                                                <span class="px-1.5 py-0.5 rounded-full font-extrabold {{ StageHazard::scoreBadgeClasses($row['score']) }}" title="S×L">{{ $row['score'] ?? '—' }}</span>
                                            </span>
                                            @if ($row['cls'])<span class="px-1.5 py-0.5 rounded-full text-[10.5px] font-bold shrink-0 {{ StageHazardClass::from($row['cls'])->badgeClasses() }}">{{ $row['cls'] }}</span>@endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div x-show="open" x-cloak>
                            <h3 class="text-[12px] font-extrabold text-ink/60 mb-2"><i class="fa-solid fa-boxes-stacked text-brand-deep"></i> {{ __('product_plans.plan_hazards.all_products') }} <span class="font-mono text-ink/40">({{ $productTotal }})</span></h3>
                            <div class="max-h-72 overflow-y-auto flex flex-wrap gap-1.5">
                                @foreach ($card['products'] as $entry)
                                    <a href="{{ route('portal.product-plans.show', $entry['product']->code) }}" class="inline-flex items-center gap-1.5 px-2 py-1 rounded-full bg-canvas text-[11.5px] text-ink/75 hover:bg-brand-soft hover:text-brand-deep" title="{{ implode('، ', $entry['stages']) }}">
                                        <span class="font-mono text-[10.5px]" dir="ltr">{{ $entry['product']->code }}</span><span>{{ $entry['product']->getTranslation('name', 'ar', false) ?: $entry['product']->name }}</span>
                                        <span class="font-mono text-ink/45">×{{ $entry['count'] }}</span>
                                        <span class="px-1.5 rounded-full font-mono text-[10px] font-extrabold {{ StageHazard::scoreBadgeClasses($entry['top']) }}">{{ $entry['top'] ?? '—' }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <footer class="px-4 py-2.5 border-t border-black/5 bg-canvas/40 text-end">
                        <button type="button" @click="open = ! open" :aria-expanded="open.toString()" class="text-[12px] font-bold text-brand-deep hover:underline">
                            <span x-show="! open">{{ __('product_plans.plan_hazards.show_links', ['stages' => $card['stages'], 'products' => $productTotal]) }}</span>
                            <span x-show="open" x-cloak>{{ __('product_plans.plan_hazards.hide_links') }}</span>
                            <i class="fa-solid" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                        </button>
                    </footer>
                </article>
            @endforeach
        </div>

        @if ($cards === [])
            <div class="card border-dashed! p-10 text-center text-[13px] text-ink/65 space-y-2">
                <p>{{ $productCount === 0 ? __('product_plans.overview.no_products') : __('product_plans.plan_hazards.empty') }}</p>
                @if ($productCount === 0)<a href="{{ route('portal.products.index') }}" class="font-bold text-brand-deep underline">{{ __('product_plans.choose_products') }}</a>@endif
            </div>
        @else
            <p x-show="shown === 0" x-cloak class="card border-dashed! p-10 text-center text-[13px] text-ink/65">{{ __('common.no_results') }}</p>
        @endif
    </div>
</x-layouts.portal>
