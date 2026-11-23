<x-layouts.admin :title="__('reference.storage_types.title')" :eyebrow="__('reference.eyebrow').' · STORAGE'" :heading="__('reference.storage_types.title')" :intro="__('reference.storage_types.intro')">
    <x-slot:breadcrumbs>
        <span class="text-ink/60">{{ __('reference.nav.group') }}</span>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('reference.nav.storage_types') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="{{ route('admin.reference.storage-types.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.storage_types.new') }}</a>
    </x-slot:actions>

    <section class="card">
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[600px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.sort_order') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.code') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.name') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.products') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.common.status') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($storageTypes as $storageType)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 font-mono text-ink/60">{{ $storageType->sort_order }}</td>
                            <td class="px-4 py-2.5 font-mono text-[12px] font-bold whitespace-nowrap" dir="ltr">{{ $storageType->code }}</td>
                            <td class="px-4 py-2.5 font-bold">{{ $storageType->name }}</td>
                            <td class="px-4 py-2.5">
                                <a href="{{ route('admin.reference.products.index', ['storage' => $storageType->id]) }}" class="font-mono text-brand-deep hover:underline">{{ $storageType->products_count }}</a>
                            </td>
                            <td class="px-4 py-2.5">
                                <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $storageType->active, 'bg-canvas text-ink/55' => ! $storageType->active])>{{ $storageType->active ? __('common.active') : __('common.inactive') }}</span>
                            </td>
                            <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                <a href="{{ route('admin.reference.storage-types.edit', $storageType) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $storageType->name }}"><i class="fa-solid fa-pen"></i></a>
                                @include('admin.reference.partials.delete-button', ['action' => route('admin.reference.storage-types.destroy', $storageType), 'name' => $storageType->name])
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink/55">{{ __('library.common.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.admin>
