<x-layouts.portal :title="__('materials.description.title')">
    <div>
        <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">HACCP · PRODUCT DESCRIPTION · {{ $branch->name }}</p>
        <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-box-open text-brand-deep"></i> {{ __('materials.description.title') }}</h1>
        <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('materials.description.intro') }}</p>
    </div>

    @if ($products->isEmpty())
        <p class="card px-5 py-3 text-[12.5px] text-ink/70"><i class="fa-solid fa-circle-info text-teal-deep"></i> {{ __('materials.description.no_products') }}
            <a href="{{ route('portal.products.index') }}" class="font-bold text-teal-deep hover:underline">{{ __('portal.nav.products') }}</a></p>
    @else
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
            @foreach ($products as $product)
                @php($description = $descriptions->get($product->id))
                <article @class(['card p-4 flex flex-col gap-2', 'ring-2 ring-teal/40' => $description])>
                    <div class="flex items-start gap-2">
                        <span class="font-mono text-[11px] text-ink/55">{{ $product->code }}</span>
                        <span class="ms-auto">
                            @if ($description)
                                <span class="pill bg-teal-soft text-teal-deep">{{ __('materials.description.version', ['version' => $description->version]) }}</span>
                            @else
                                <span class="pill bg-amber-soft text-amber-deep">{{ __('materials.description.not_started') }}</span>
                            @endif
                        </span>
                    </div>
                    <h2 class="font-extrabold leading-snug">{{ $product->name }}</h2>
                    <p class="text-[12px] text-ink/60">{{ $product->sector->name }}</p>
                    @if ($description)
                        <p class="text-[12px] text-ink/65">{{ $description->rawMaterials->pluck('name')->join(__('common.list_separator')) ?: '—' }}</p>
                        <div class="flex flex-wrap gap-1">
                            @forelse ($description->allergens() as $allergen)
                                <span class="pill bg-amber-soft text-amber-deep">{{ $allergen->label() }}</span>
                            @empty
                                <span class="text-[11.5px] text-ink/45">{{ __('materials.no_allergens') }}</span>
                            @endforelse
                        </div>
                    @endif
                    <a href="{{ route('portal.product-descriptions.edit', $product) }}" class="btn-ghost mt-auto self-start"><i class="fa-solid fa-pen-to-square"></i> {{ __('materials.description.describe') }}</a>
                </article>
            @endforeach
        </div>
    @endif
</x-layouts.portal>
