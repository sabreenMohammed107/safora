@php
    use App\Enums\StageHazardClass;
    use App\Services\Haccp\PlanSlice;

    $scope = $branch?->name ?? __('product_plans.all_branches');
    $query = fn (?string $class): array => array_filter(['q' => $filters['q'] ?? null, 'sector' => $filters['sector'] ?? null, 'class' => $class]);
@endphp

<x-layouts.portal :title="__('product_plans.plan_controls.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest" dir="ltr">{{ __('product_plans.plan_controls.eyebrow') }}</p>
            <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-crosshairs text-brand-deep"></i> {{ __('product_plans.plan_controls.title') }}</h1>
            <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('product_plans.plan_controls.intro', ['branch' => $scope]) }}</p>
        </div>
        <div class="flex gap-2">
            <span class="pill bg-rose-soft text-rose-deep px-3! py-1.5!">CCP <span class="font-mono">{{ $counts['CCP'] }}</span></span>
            <span class="pill bg-amber-soft text-amber-deep px-3! py-1.5!">OPRP <span class="font-mono">{{ $counts['OPRP'] }}</span></span>
        </div>
    </div>

    <form method="GET" class="card p-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('common.search') }}" class="fld mt-0! w-full sm:w-64" aria-label="{{ __('common.search') }}">
        <select name="sector" class="fld mt-0! w-52" aria-label="{{ __('reference.fields.sector') }}" onchange="this.form.submit()">
            <option value="">{{ __('product_plans.all_sectors') }}</option>
            @foreach ($sectors as $sector)<option value="{{ $sector->key }}" @selected(($filters['sector'] ?? '') === $sector->key)>{{ $sector->name }}</option>@endforeach
        </select>
        <nav class="flex gap-1.5" aria-label="{{ __('reference.fields.plan_class') }}">
            @foreach ([null => __('product_plans.plan_controls.all'), 'CCP' => 'CCP', 'OPRP' => 'OPRP'] as $class => $label)
                @php($current = ($filters['class'] ?? null) === ($class ?: null))
                <a href="{{ route('portal.plan-controls.index', $query($class ?: null)) }}" @class(['pill px-3! py-1.5!', 'bg-ink text-white' => $current, 'bg-canvas text-ink/70 hover:bg-black/5' => ! $current]) @if ($current) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @if (filled($filters['class'] ?? null))<input type="hidden" name="class" value="{{ $filters['class'] }}">@endif
        <button type="submit" class="btn-dark ms-auto">{{ __('common.search') }}</button>
    </form>

    <div class="grid md:grid-cols-2 gap-3">
        @foreach ($rows as $row)
            @php($score = $row['hazard']['s'] !== null && $row['hazard']['l'] !== null ? $row['hazard']['s'] * $row['hazard']['l'] : null)
            <article class="card p-4 flex items-start gap-3">
                <span class="shrink-0 pill font-mono {{ StageHazardClass::from($row['cls'])->badgeClasses() }}">{{ $row['number'] }}</span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-extrabold leading-snug">{{ $row['stage']['seq'] }}. {{ PlanSlice::text($row['stage']['name']) }}</h2>
                    <p class="text-[11.5px] text-ink/60 mt-0.5">
                        <a href="{{ route('portal.product-plans.show', $row['product']->code) }}" class="font-bold hover:underline hover:text-brand-deep">{{ $row['product']->name }}</a>
                        · {{ $row['hazardName'] }} <span class="font-mono text-ink/45" dir="ltr">{{ $row['hazard']['hazard'] }}</span>
                        @if ($score) · <span class="font-mono" dir="ltr">S×L {{ $score }}</span>@endif
                    </p>
                    <p class="mt-2 text-[12.5px]">
                        <span class="lbl inline">{{ __('reference.plan.limit') }}:</span>
                        @if ($row['limit'])
                            <span @class(['font-mono font-bold' => PlanSlice::hasValue($row['limit']), 'text-ink/50' => ! PlanSlice::hasValue($row['limit'])]) dir="auto">{{ PlanSlice::hasValue($row['limit']) ? PlanSlice::summarize($row['limit']) : __('reference.limits.no_value') }}</span>
                        @else
                            <span class="text-ink/40">{{ __('reference.plan.no_limit') }}</span>
                        @endif
                    </p>
                </div>
                <a href="{{ route('portal.product-plans.show', $row['product']->code).'#stage-'.$row['stage']['code'] }}" class="btn-ghost px-2.5! shrink-0" aria-label="{{ __('product_plans.plan_limits.edit_in_plan') }}"><i class="fa-solid fa-diagram-project"></i></a>
            </article>
        @endforeach
    </div>

    @if ($rows === [])
        <div class="card border-dashed! p-10 text-center text-[13px] text-ink/65 space-y-2">
            <p>{{ $sectors->isEmpty() ? __('product_plans.overview.no_products') : __('product_plans.plan_controls.empty') }}</p>
            @if ($sectors->isEmpty())<a href="{{ route('portal.products.index') }}" class="font-bold text-brand-deep underline">{{ __('product_plans.choose_products') }}</a>@endif
        </div>
    @endif
</x-layouts.portal>
