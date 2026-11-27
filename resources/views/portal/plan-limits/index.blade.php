@php
    use App\Enums\StageHazardClass;
    use App\Services\Haccp\PlanSlice;

    $scope = $branch?->name ?? __('product_plans.all_branches');
@endphp

<x-layouts.portal :title="__('product_plans.plan_limits.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest" dir="ltr">{{ __('product_plans.plan_limits.eyebrow') }}</p>
            <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-temperature-half text-brand-deep"></i> {{ __('product_plans.plan_limits.title') }}</h1>
            <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('product_plans.plan_limits.intro', ['branch' => $scope]) }}</p>
        </div>
        <span class="pill bg-canvas text-ink/70 px-3! py-1.5!"><span class="font-mono">{{ $total }}</span> · <span class="font-mono">{{ $withValue }}</span> {{ __('product_plans.plan_limits.with_value') }}</span>
    </div>

    <form method="GET" class="card p-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('common.search') }}" class="fld mt-0! w-full sm:w-64" aria-label="{{ __('common.search') }}">
        <select name="sector" class="fld mt-0! w-52" aria-label="{{ __('reference.fields.sector') }}" onchange="this.form.submit()">
            <option value="">{{ __('product_plans.all_sectors') }}</option>
            @foreach ($sectors as $sector)<option value="{{ $sector->key }}" @selected(($filters['sector'] ?? '') === $sector->key)>{{ $sector->name }}</option>@endforeach
        </select>
        <select name="class" class="fld mt-0! w-40" aria-label="{{ __('reference.fields.plan_class') }}" onchange="this.form.submit()">
            <option value="">{{ __('product_plans.plan_limits.all_classes') }}</option>
            @foreach (StageHazardClass::cases() as $class)<option value="{{ $class->value }}" @selected(($filters['class'] ?? '') === $class->value)>{{ $class->label() }}</option>@endforeach
        </select>
        <label class="inline-flex items-center gap-2 text-[12.5px] font-bold px-2"><input type="checkbox" name="temperature" value="1" @checked($filters['temperature'] ?? false) onchange="this.form.submit()" class="accent-brand"> {{ __('product_plans.plan_limits.temperature_only') }}</label>
        <label class="inline-flex items-center gap-2 text-[12.5px] font-bold px-2"><input type="checkbox" name="defaults" value="1" @checked($filters['defaults'] ?? false) onchange="this.form.submit()" class="accent-brand"> {{ __('product_plans.plan_limits.defaults_only') }}</label>
        <button type="submit" class="btn-dark ms-auto">{{ __('common.search') }}</button>
    </form>

    <div class="space-y-3">
        @foreach ($rows as $row)
            @php
                $limit = $row['limit'];
                $check = PlanSlice::standardAndDeviation($limit);
            @endphp
            <article class="card p-4 grid gap-3 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)_minmax(0,2fr)_auto] lg:items-center">
                <div class="min-w-0">
                    <p class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <span class="font-mono font-bold text-ink/55" dir="ltr">{{ $limit['code'] }}</span>
                        @if ($row['cls'])<span class="pill {{ StageHazardClass::from($row['cls'])->badgeClasses() }}">{{ $row['cls'] }}</span>@endif
                        @if ($limit['def'])<span class="pill bg-emerald-soft text-emerald-deep">{{ __('reference.limits.default') }}</span>@endif
                        @if ($row['options'] > 1)<span class="pill bg-canvas text-ink/60">{{ __('product_plans.plan_limits.option', ['index' => $row['option'], 'count' => $row['options']]) }}</span>@endif
                    </p>
                    <h2 class="font-extrabold text-[14px] mt-1 leading-snug">{{ $row['hazardName'] }} <span class="font-mono text-[11px] text-ink/45" dir="ltr">{{ $row['hazardCode'] }}</span></h2>
                    <p class="text-[12px] text-ink/60 mt-0.5">
                        <span class="font-bold">{{ $row['stage']['seq'] }}. {{ PlanSlice::text($row['stage']['name']) }}</span> ·
                        <a href="{{ route('portal.product-plans.show', $row['product']->code) }}" class="hover:underline hover:text-brand-deep">{{ $row['product']->name }}</a>
                        <span class="font-mono text-[10.5px] text-ink/40" dir="ltr">{{ $row['product']->code }}</span>
                    </p>
                    @if (PlanSlice::text($limit['label']))<p class="text-[12px] font-bold text-teal-deep mt-1">{{ PlanSlice::text($limit['label']) }}</p>@endif
                </div>
                <div class="rounded-xl bg-emerald-soft/60 px-3 py-2">
                    <p class="text-[10.5px] font-extrabold text-emerald-deep">{{ __('product_plans.plan_limits.standard') }}</p>
                    <p @class(['text-[13px]', 'font-mono font-extrabold' => PlanSlice::hasValue($limit), 'text-ink/55' => ! PlanSlice::hasValue($limit)]) dir="auto">{{ $check['standard'] }}</p>
                </div>
                <div class="rounded-xl bg-rose-soft/60 px-3 py-2">
                    <p class="text-[10.5px] font-extrabold text-rose-deep">{{ __('product_plans.plan_limits.deviation') }}</p>
                    <p class="text-[13px] font-mono font-bold" dir="auto">{{ $check['deviation'] }}</p>
                    @if (PlanSlice::text($limit['mon']))<p class="text-[11px] text-ink/60 mt-0.5">{{ PlanSlice::text($limit['mon']) }}</p>@endif
                </div>
                <a href="{{ route('portal.product-plans.show', $row['product']->code).'#stage-'.$row['stage']['code'] }}" class="btn-ghost justify-center"><i class="fa-solid fa-diagram-project"></i> {{ __('product_plans.plan_limits.edit_in_plan') }}</a>
            </article>
        @endforeach
    </div>

    @if ($rows === [])
        <div class="card border-dashed! p-10 text-center text-[13px] text-ink/65 space-y-2">
            <p>{{ $total === 0 && $sectors->isEmpty() ? __('product_plans.overview.no_products') : __('product_plans.plan_limits.empty') }}</p>
            @if ($sectors->isEmpty())<a href="{{ route('portal.products.index') }}" class="font-bold text-brand-deep underline">{{ __('product_plans.choose_products') }}</a>@endif
        </div>
    @endif
</x-layouts.portal>
