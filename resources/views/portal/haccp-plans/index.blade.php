<x-layouts.portal :title="__('haccp_plan.title')">
    <div>
        <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">HACCP · PLAN BUILDER · {{ $branch->name }}</p>
        <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-wand-magic-sparkles text-brand-deep"></i> {{ __('haccp_plan.title') }}</h1>
        <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('haccp_plan.intro') }}</p>
    </div>

    @if ($products->isEmpty())
        <p class="card px-5 py-3 text-[12.5px] text-ink/70"><i class="fa-solid fa-circle-info text-teal-deep"></i> {{ __('haccp_plan.no_products') }}
            <a href="{{ route('portal.products.index') }}" class="font-bold text-teal-deep hover:underline">{{ __('portal.nav.products') }}</a></p>
    @else
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
            @foreach ($products as $product)
                @php($plan = $plans->get($product->id))
                <article @class(['card p-4 flex flex-col gap-2', 'ring-2 ring-emerald-deep/30' => $plan?->isApproved()])>
                    <div class="flex items-start gap-2">
                        <span class="font-mono text-[11px] text-ink/55">{{ $product->code }}</span>
                        @if ($plan)
                            <span @class(['pill ms-auto', 'bg-emerald-soft text-emerald-deep' => $plan->isApproved(), 'bg-amber-soft text-amber-deep' => ! $plan->isApproved()])>
                                {{ $plan->status->label() }}@if ($plan->version) · v{{ $plan->version }}@endif
                            </span>
                        @endif
                    </div>
                    <h2 class="font-extrabold leading-snug">{{ $product->name }}</h2>
                    <p class="text-[12px] text-ink/60">{{ $product->sector->name }}</p>
                    @if ($plan)
                        <a href="{{ route('portal.haccp-plans.show', $plan) }}" class="btn-ghost mt-auto self-start"><i class="fa-solid fa-folder-open"></i> {{ __('haccp_plan.open') }}</a>
                    @else
                        @can('records.create')
                            <form method="POST" action="{{ route('portal.haccp-plans.store') }}" class="mt-auto">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $product->id }}">
                                <button type="submit" class="btn-primary"><i class="fa-solid fa-wand-magic-sparkles"></i> {{ __('haccp_plan.create') }}</button>
                            </form>
                        @endcan
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</x-layouts.portal>
