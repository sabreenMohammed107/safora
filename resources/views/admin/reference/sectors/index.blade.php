<x-layouts.admin :title="__('reference.sectors.title')" :eyebrow="__('reference.eyebrow').' · SECTORS'" :heading="__('reference.sectors.title')" :intro="__('reference.sectors.intro')">
    <x-slot:breadcrumbs>
        <span class="text-ink/60">{{ __('reference.nav.group') }}</span>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('reference.nav.sectors') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="{{ route('admin.reference.sectors.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('reference.sectors.new') }}</a>
    </x-slot:actions>

    <section class="card">
        <form method="GET" class="p-4 border-b border-black/5 flex gap-3">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('library.common.search') }}" class="fld mt-0! flex-1" aria-label="{{ __('library.common.search') }}">
            <button type="submit" class="btn-dark"><i class="fa-solid fa-filter"></i> {{ __('common.apply') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[640px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.code') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.name') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.products') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.categories') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.common.status') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($sectors as $sector)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 font-mono text-[12px] font-bold whitespace-nowrap" dir="ltr">{{ $sector->key }}</td>
                            <td class="px-4 py-2.5 font-bold">{{ $sector->name }}</td>
                            <td class="px-4 py-2.5">
                                <a href="{{ route('admin.reference.products.index', ['sector' => $sector->id]) }}" class="font-mono text-brand-deep hover:underline">{{ $sector->products_count }}</a>
                            </td>
                            <td class="px-4 py-2.5 font-mono">{{ $sector->categories_count }}</td>
                            <td class="px-4 py-2.5">
                                <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $sector->active, 'bg-canvas text-ink/55' => ! $sector->active])>{{ $sector->active ? __('common.active') : __('common.inactive') }}</span>
                            </td>
                            <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                <a href="{{ route('admin.reference.sectors.edit', $sector) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}: {{ $sector->name }}"><i class="fa-solid fa-pen"></i></a>
                                @include('admin.reference.partials.delete-button', ['action' => route('admin.reference.sectors.destroy', $sector), 'name' => $sector->name])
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
