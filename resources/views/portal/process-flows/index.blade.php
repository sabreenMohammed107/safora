<x-layouts.portal :title="__('flows.title')">
    <div>
        <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">HACCP · FLOW DIAGRAMS · {{ $branch->name }}</p>
        <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-diagram-project text-brand-deep"></i> {{ __('flows.title') }}</h1>
        <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('flows.intro') }}</p>
    </div>

    @if ($products->isEmpty())
        <p class="card px-5 py-3 text-[12.5px] text-ink/70"><i class="fa-solid fa-circle-info text-teal-deep"></i> {{ __('flows.no_products') }}
            <a href="{{ route('portal.products.index') }}" class="font-bold text-teal-deep hover:underline">{{ __('portal.nav.products') }}</a></p>
    @else
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
            @foreach ($products as $product)
                @php($flow = $flows->get($product->id))
                <article class="card p-4 flex flex-col gap-2">
                    <div class="flex items-start gap-2">
                        <span class="font-mono text-[11px] text-ink/55">{{ $product->code }}</span>
                        <span class="ms-auto">
                            @if ($flow?->isVerified())
                                <span class="pill bg-emerald-soft text-emerald-deep"><i class="fa-solid fa-circle-check"></i> {{ __('flows.verified') }} · v{{ $flow->version }}</span>
                            @elseif ($flow)
                                <span class="pill bg-amber-soft text-amber-deep">{{ __('flows.not_verified') }}</span>
                            @endif
                        </span>
                    </div>
                    <h2 class="font-extrabold leading-snug">{{ $product->name }}</h2>
                    <p class="text-[12px] text-ink/60">{{ $product->sector->name }} · {{ trans_choice('flows.steps_count', $flow?->steps_count ?? 0, ['count' => $flow?->steps_count ?? 0]) }}</p>
                    @if ($flow)
                        <a href="{{ route('portal.process-flows.show', $flow) }}" class="btn-ghost mt-auto self-start"><i class="fa-solid fa-diagram-project"></i> {{ __('flows.open') }}</a>
                    @else
                        @can('records.create')
                            <form method="POST" action="{{ route('portal.process-flows.store') }}" class="mt-auto">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $product->id }}">
                                <button type="submit" class="btn-primary"><i class="fa-solid fa-pen-ruler"></i> {{ __('flows.create') }}</button>
                            </form>
                        @endcan
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</x-layouts.portal>
