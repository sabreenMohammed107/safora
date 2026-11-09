<x-layouts.portal :title="__('materials.packaging.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">HACCP · PACKAGING</p>
            <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-box text-brand-deep"></i> {{ __('materials.packaging.title') }}</h1>
            <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('materials.packaging.intro') }}</p>
        </div>
        @can('records.create')
            <a href="{{ route('portal.packaging-materials.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('materials.packaging.new') }}</a>
        @endcan
    </div>

    <section class="card">
        <form method="GET" class="p-3 border-b border-black/5 flex gap-2">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('common.search') }}" class="fld mt-0! flex-1" aria-label="{{ __('common.search') }}">
            <button type="submit" class="btn-dark">{{ __('common.search') }}</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[720px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-4 py-2 text-start">{{ __('materials.fields.code') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('materials.fields.name') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('materials.fields.material_type') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('materials.fields.closure_system') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('materials.fields.used_in') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($materials as $material)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 font-mono text-[12px] font-bold whitespace-nowrap">{{ $material->code }}</td>
                            <td class="px-4 py-2.5"><span class="font-bold">{{ $material->name }}</span>
                                @unless ($material->active)<span class="pill bg-canvas text-ink/55 ms-1">{{ __('materials.inactive') }}</span>@endunless
                                @if ($material->supplier)<span class="block text-[11.5px] text-ink/55">{{ $material->supplier }}</span>@endif</td>
                            <td class="px-4 py-2.5 whitespace-nowrap"><span class="pill bg-canvas text-ink/70">{{ $material->material_type->label() }}</span>
                                @if ($material->food_contact)<span class="pill bg-teal-soft text-teal-deep">{{ __('materials.fields.food_contact') }}</span>@endif</td>
                            <td class="px-4 py-2.5 text-ink/70">{{ $material->closure_system ?? '—' }}</td>
                            <td class="px-4 py-2.5 text-[12px] text-ink/65">{{ trans_choice('materials.used_in', $material->product_descriptions_count, ['count' => $material->product_descriptions_count]) }}</td>
                            <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                @can('records.edit')
                                    <a href="{{ route('portal.packaging-materials.edit', $material) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink/55">{{ __('materials.packaging.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($materials->hasPages())<div class="px-4 py-3 border-t border-black/5">{{ $materials->links() }}</div>@endif
    </section>
</x-layouts.portal>
