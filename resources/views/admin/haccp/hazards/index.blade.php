@php use App\Enums\HazardGroup; @endphp

<x-layouts.admin :title="__('hazards.title')" eyebrow="HACCP COMMAND CENTER · HAZARD LIBRARY" :heading="__('hazards.title')" :intro="__('hazards.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.nav.hazards') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="{{ route('admin.haccp.hazards.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('hazards.new') }}</a>
    </x-slot:actions>

    <section class="card">
        <form method="GET" class="p-4 border-b border-black/5 grid sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] gap-3 items-end">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('library.common.search') }}" class="fld mt-0!" aria-label="{{ __('library.common.search') }}">
            <select name="group" class="fld mt-0!" aria-label="{{ __('hazards.fields.group') }}">
                <option value="">{{ __('hazards.all_groups') }}</option>
                @foreach (HazardGroup::cases() as $group)<option value="{{ $group->value }}" @selected(($filters['group'] ?? '') === $group->value)>{{ $group->label() }}</option>@endforeach
            </select>
            <button type="submit" class="btn-dark"><i class="fa-solid fa-filter"></i> {{ __('common.apply') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[760px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-4 py-2 text-start">{{ __('hazards.fields.code') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('hazards.fields.name') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('hazards.fields.group') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('hazards.fields.typical_severity') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('hazards.associations.title') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($hazards as $hazard)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 font-mono text-[12px] font-bold whitespace-nowrap">{{ $hazard->code }}</td>
                            <td class="px-4 py-2.5"><span class="font-bold">{{ $hazard->name }}</span><span class="block text-[11.5px] text-ink/60">{{ $hazard->sub_type }}</span></td>
                            <td class="px-4 py-2.5 whitespace-nowrap"><span class="pill bg-canvas text-ink/70">{{ $hazard->group->label() }}</span></td>
                            <td class="px-4 py-2.5 font-mono">{{ $hazard->typical_severity ?? '—' }}</td>
                            <td class="px-4 py-2.5 text-[12px] text-ink/65">{{ trans_choice('hazards.associations_count', $hazard->associations_count, ['count' => $hazard->associations_count]) }}</td>
                            <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                <a href="{{ route('admin.haccp.hazards.edit', $hazard) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink/55">{{ __('library.common.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($hazards->hasPages())<div class="px-4 py-3 border-t border-black/5">{{ $hazards->links() }}</div>@endif
    </section>
</x-layouts.admin>
