<x-layouts.admin :title="__('reference.products.title')" :eyebrow="'PRODUCTS · HACCP PLANS'" :heading="__('reference.products.title')" :intro="__('reference.products.intro')">
    <x-slot:breadcrumbs>
        <span class="font-bold text-ink">{{ __('reference.nav.products') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="{{ route('admin.reference.products.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.products.new') }}</a>
    </x-slot:actions>

    <section class="card">
        <form method="GET" class="p-4 border-b border-black/5 grid sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(2,minmax(0,1fr))_auto] gap-3 items-end">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('library.common.search') }}" class="fld mt-0!" aria-label="{{ __('library.common.search') }}">
            <select name="sector" class="fld mt-0!" aria-label="{{ __('reference.fields.sector') }}">
                <option value="">{{ __('reference.products.all_sectors') }}</option>
                @foreach ($sectors as $sector)<option value="{{ $sector->id }}" @selected((int) ($filters['sector'] ?? 0) === $sector->id)>{{ $sector->key }} · {{ $sector->name }}</option>@endforeach
            </select>
            <select name="storage" class="fld mt-0!" aria-label="{{ __('reference.fields.storage_type') }}">
                <option value="">{{ __('reference.products.all_storage') }}</option>
                @foreach ($storageTypes as $storageType)<option value="{{ $storageType->id }}" @selected((int) ($filters['storage'] ?? 0) === $storageType->id)>{{ $storageType->name }}</option>@endforeach
            </select>
            <button type="submit" class="btn-dark"><i class="fa-solid fa-filter"></i> {{ __('common.apply') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[900px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.code') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.name') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.sector') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.storage_type') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.stages') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.common.status') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 whitespace-nowrap" dir="ltr">
                                <span class="font-mono text-[12px] font-bold">{{ $product->code }}</span>
                                @if ($product->batch_code)<span class="block font-mono text-[11px] text-ink/50">{{ $product->batch_code }}</span>@endif
                            </td>
                            <td class="px-4 py-2.5"><a href="{{ route('admin.reference.products.show', $product) }}" class="font-bold hover:underline hover:text-brand-deep">{{ $product->name }}</a><span class="block text-[11.5px] text-ink/60">{{ $product->activity }}</span></td>
                            <td class="px-4 py-2.5 text-[12.5px]">{{ $product->sector?->name }}</td>
                            <td class="px-4 py-2.5">@if ($product->storageType)<span class="pill bg-teal-soft text-teal-deep">{{ $product->storageType->name }}</span>@else<span class="text-ink/40">—</span>@endif</td>
                            <td class="px-4 py-2.5 text-[12.5px]">
                                <a href="{{ route('admin.reference.products.show', $product) }}" class="font-mono text-brand-deep hover:underline">{{ trans_choice('reference.stages.count', $product->stages_count, ['count' => $product->stages_count]) }}</a>
                            </td>
                            <td class="px-4 py-2.5">
                                <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $product->active, 'bg-canvas text-ink/55' => ! $product->active])>{{ $product->active ? __('common.active') : __('common.inactive') }}</span>
                            </td>
                            <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                <a href="{{ route('admin.reference.products.show', $product) }}" class="btn-ghost px-2.5!" title="{{ __('reference.products.view_plan') }}" aria-label="{{ __('reference.products.view_plan') }}: {{ $product->name }}"><i class="fa-solid fa-diagram-project"></i></a>
                                <a href="{{ route('admin.reference.products.edit', $product) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $product->name }}"><i class="fa-solid fa-pen"></i></a>
                                @include('admin.reference.partials.delete-button', ['action' => route('admin.reference.products.destroy', $product), 'name' => $product->name])
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-ink/55">{{ __('library.common.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($products->hasPages())<div class="px-4 py-3 border-t border-black/5">{{ $products->links() }}</div>@endif
    </section>
</x-layouts.admin>
