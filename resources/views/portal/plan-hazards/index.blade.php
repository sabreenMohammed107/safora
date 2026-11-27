@php
    use App\Enums\StageHazardClass;
    use App\Models\StageHazard;
    use App\Services\Haccp\PlanSlice;

    $scope = $branch?->name ?? __('product_plans.all_branches');
    $classTone = ['CCP' => 'bg-rose', 'OPRP' => 'bg-amber', 'PRP' => 'bg-teal'];
@endphp

<x-layouts.portal :title="__('product_plans.plan_hazards.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest" dir="ltr">{{ __('product_plans.plan_hazards.eyebrow') }}</p>
            <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-triangle-exclamation text-brand-deep"></i> {{ __('product_plans.plan_hazards.title') }}</h1>
            <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('product_plans.plan_hazards.intro', ['branch' => $scope]) }}</p>
        </div>
        <span class="pill bg-canvas text-ink/70 px-3! py-1.5!"><span class="font-mono">{{ $total }}</span> · {{ $productCount }} {{ __('product_plans.overview.products') }}</span>
    </div>

    <form method="GET" class="card p-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('common.search') }}" class="fld mt-0! w-full sm:w-64" aria-label="{{ __('common.search') }}">
        <select name="group" class="fld mt-0! w-48" aria-label="{{ __('reference.fields.group') }}" onchange="this.form.submit()">
            <option value="">{{ __('product_plans.plan_hazards.all_groups') }}</option>
            @foreach ($groups as $group)
                @php
                    $value = $group?->value ?? \App\Http\Controllers\Portal\PlanHazardController::MIXED;
                @endphp
                <option value="{{ $value }}" @selected(($filters['group'] ?? '') === $value)>{{ $group?->label() ?? __('reference.hazards.mixed_group') }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-dark ms-auto">{{ __('common.search') }}</button>
    </form>

    <div class="grid md:grid-cols-2 gap-4">
        @foreach ($cards as $card)
            @php
                $hazard = $card['hazard'];
                $classed = array_sum($card['classes']);
            @endphp
            <article class="card" x-data="{ more: false }">
                <div class="p-4 flex items-start gap-3">
                    <span class="shrink-0 w-10 h-10 rounded-xl flex items-center justify-center {{ $hazard?->group?->badgeClasses() ?? 'bg-canvas text-ink/60' }}"><i class="fa-solid {{ $hazard?->group?->icon() ?? 'fa-layer-group' }}"></i></span>
                    <div class="min-w-0 flex-1">
                        <p class="font-mono text-[11px] font-bold text-ink/50"><span dir="ltr">{{ $card['code'] }}</span> · {{ $hazard?->groupLabel() ?? __('reference.hazards.mixed_group') }}</p>
                        <h2 class="font-extrabold text-[15px] leading-snug mt-1">{{ $hazard?->name ?? $card['code'] }}</h2>
                        @if (app()->getLocale() !== 'en' && $hazard?->getTranslation('name', 'en', false))
                            <p class="text-[11.5px] text-ink/50 leading-snug" dir="ltr">{{ $hazard->getTranslation('name', 'en', false) }}</p>
                        @endif
                    </div>
                    <div class="text-end shrink-0">
                        <span class="block text-[10.5px] text-ink/50 font-bold">{{ __('product_plans.plan_hazards.top_score') }}</span>
                        <span class="pill font-mono font-extrabold {{ StageHazard::scoreBadgeClasses($card['top']) }}">{{ $card['top'] ?? '—' }}</span>
                    </div>
                </div>

                <dl class="px-4 grid grid-cols-4 gap-2 text-center text-[12px]">
                    <div class="rounded-lg bg-canvas/70 py-2"><dt class="text-ink/50 text-[10.5px]">{{ __('reference.fields.products') }}</dt><dd class="font-mono font-extrabold">{{ count($card['products']) }}</dd></div>
                    <div class="rounded-lg bg-canvas/70 py-2"><dt class="text-ink/50 text-[10.5px]">{{ __('reference.fields.stages') }}</dt><dd class="font-mono font-extrabold">{{ $card['stages'] }}</dd></div>
                    <div class="rounded-lg bg-canvas/70 py-2"><dt class="text-ink/50 text-[10.5px]">S</dt><dd class="font-mono font-extrabold" dir="ltr">{{ $card['severity'] }}</dd></div>
                    <div class="rounded-lg bg-canvas/70 py-2"><dt class="text-ink/50 text-[10.5px]">L</dt><dd class="font-mono font-extrabold" dir="ltr">{{ $card['likelihood'] }}</dd></div>
                </dl>

                <div class="px-4 mt-3">
                    <p class="text-[11px] font-bold text-ink/55 mb-1">{{ __('product_plans.plan_hazards.class_split') }}</p>
                    <div class="h-2 rounded-full bg-canvas overflow-hidden flex" role="img" aria-label="CCP {{ $card['classes']['CCP'] }} · OPRP {{ $card['classes']['OPRP'] }} · PRP {{ $card['classes']['PRP'] }}">
                        @foreach (['CCP', 'OPRP', 'PRP'] as $class)
                            @if ($card['classes'][$class])<span class="{{ $classTone[$class] }}" style="width: {{ $card['classes'][$class] / max(1, $card['stages']) * 100 }}%"></span>@endif
                        @endforeach
                    </div>
                    <div class="mt-1.5 flex flex-wrap gap-1.5 text-[11px]">
                        @foreach (['CCP', 'OPRP', 'PRP'] as $class)
                            @if ($card['classes'][$class])<span class="pill {{ StageHazardClass::from($class)->badgeClasses() }}">{{ $class }} × {{ $card['classes'][$class] }}</span>@endif
                        @endforeach
                        @if ($card['stages'] > $classed)<span class="pill bg-canvas text-ink/55">— × {{ $card['stages'] - $classed }}</span>@endif
                    </div>
                </div>

                <div class="px-4 mt-3">
                    <p class="text-[11px] font-bold text-ink/55 mb-1">{{ __('product_plans.plan_hazards.top_stages') }}</p>
                    <ul class="rounded-xl border border-black/5 divide-y divide-black/5 text-[12.5px]">
                        @foreach ($card['rows'] as $row)
                            <li @if ($loop->index >= 4) x-show="more" x-cloak @endif>
                                <a href="{{ route('portal.product-plans.show', $row['product']->code).'#stage-'.$row['stage']['code'] }}" class="flex flex-wrap sm:flex-nowrap items-center gap-x-3 gap-y-1 px-3 py-2 hover:bg-canvas/60">
                                    <span class="font-mono text-[10.5px] text-ink/45 shrink-0" dir="ltr">{{ $row['product']->code }}</span>
                                    <span class="min-w-0 flex-1 truncate"><span class="font-bold">{{ PlanSlice::text($row['stage']['name']) }}</span> <span class="text-ink/50">· {{ $row['product']->name }}</span></span>
                                    @if ($row['cls'])<span class="pill text-[10.5px] shrink-0 {{ StageHazardClass::from($row['cls'])->badgeClasses() }}">{{ $row['cls'] }}</span>@endif
                                    <span class="pill font-mono shrink-0 {{ StageHazard::scoreBadgeClasses($row['score']) }}" dir="ltr">{{ $row['score'] ?? '—' }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="px-4 mt-3">
                    <p class="text-[11px] font-bold text-ink/55 mb-1">{{ __('product_plans.plan_hazards.in_products') }}</p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($card['products'] as $entry)
                            <a href="{{ route('portal.product-plans.show', $entry['product']->code) }}" class="inline-flex items-center gap-1.5 px-2 py-1 rounded-full bg-canvas text-[11.5px] text-ink/75 hover:bg-brand-soft hover:text-brand-deep" title="{{ implode('، ', $entry['stages']) }}">
                                {{ $entry['product']->name }} <span class="font-mono text-[10px] text-ink/45">× {{ $entry['count'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <div class="px-4 mt-3 pb-4">
                    <p class="text-[11px] font-bold text-ink/55 mb-1">{{ __('product_plans.plan_hazards.saudi') }}</p>
                    @if ($hazard && $hazard->saudiHazards->isNotEmpty())
                        <div class="flex flex-wrap gap-1">
                            @foreach ($hazard->saudiHazards as $saudi)<span class="pill bg-white border border-black/10 font-mono text-[10.5px] text-ink/65" dir="ltr">{{ $saudi->code }}</span>@endforeach
                        </div>
                    @else
                        <p class="text-[12px] text-ink/45">{{ __('product_plans.plan_hazards.saudi_none') }}</p>
                    @endif
                </div>

                @if (count($card['rows']) > 4)
                    <footer class="px-4 py-2.5 border-t border-black/5 bg-canvas/40 text-end">
                        <button type="button" @click="more = !more" class="text-[12px] font-bold text-brand-deep hover:underline">
                            <span x-show="!more">{{ __('product_plans.plan_hazards.more', ['count' => count($card['rows'])]) }}</span>
                            <span x-show="more" x-cloak>{{ __('product_plans.plan_hazards.less') }}</span>
                        </button>
                    </footer>
                @endif
            </article>
        @endforeach
    </div>

    @if ($cards === [])
        <div class="card border-dashed! p-10 text-center text-[13px] text-ink/65 space-y-2">
            <p>{{ $productCount === 0 ? __('product_plans.overview.no_products') : __('product_plans.plan_hazards.empty') }}</p>
            @if ($productCount === 0)<a href="{{ route('portal.products.index') }}" class="font-bold text-brand-deep underline">{{ __('product_plans.choose_products') }}</a>@endif
        </div>
    @endif
</x-layouts.portal>
