@php use App\Enums\ProgramStatus; @endphp

<x-layouts.admin :title="__('library.limits.title')" eyebrow="HACCP COMMAND CENTER · CRITICAL LIMITS" :heading="__('library.limits.title')" :intro="__('library.limits.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.nav.critical_limits') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="{{ route('admin.haccp.limits.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('library.limits.new') }}</a>
    </x-slot:actions>

    <section class="card">
        <form method="GET" class="p-4 border-b border-black/5 grid sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto] gap-3 items-end">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('library.common.search') }}" class="fld mt-0!" aria-label="{{ __('library.common.search') }}">
            <select name="sector" class="fld mt-0!" aria-label="{{ __('library.limits.fields.sector') }}">
                <option value="">{{ __('library.limits.all_sectors') }}</option>
                @foreach ($sectors as $sector)<option value="{{ $sector }}" @selected(($filters['sector'] ?? '') === $sector)>{{ $sector }}</option>@endforeach
            </select>
            <select name="class" class="fld mt-0!" aria-label="{{ __('library.limits.fields.control_class') }}">
                <option value="">{{ __('library.limits.all_classes') }}</option>
                @foreach ($classes as $class)<option value="{{ $class }}" @selected(($filters['class'] ?? '') === $class)>{{ $class }}</option>@endforeach
            </select>
            <select name="status" class="fld mt-0!" aria-label="{{ __('library.common.status') }}">
                <option value="">{{ __('library.common.all') }}</option>
                @foreach (ProgramStatus::cases() as $status)<option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>@endforeach
            </select>
            <button type="submit" class="btn-dark"><i class="fa-solid fa-filter"></i> {{ __('common.apply') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[860px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-4 py-2 text-start">{{ __('library.common.code') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.limits.fields.product') }} / {{ __('library.limits.fields.step') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.limits.fields.limit') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.limits.fields.control_class') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.common.status') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($limits as $limit)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 font-mono text-[12px] font-bold whitespace-nowrap">{{ $limit->code }}<span class="block font-normal text-[10.5px] text-ink/50">{{ $limit->sector }}</span></td>
                            <td class="px-4 py-2.5"><span class="font-bold">{{ $limit->product }}</span><span class="block text-[11.5px] text-ink/60">{{ $limit->step }}</span></td>
                            <td class="px-4 py-2.5"><span class="font-mono font-bold" dir="ltr">{{ $limit->expression() }}</span><span class="block text-[11px] text-ink/55">{{ $limit->parameter }}</span></td>
                            <td class="px-4 py-2.5 whitespace-nowrap"><span class="pill bg-canvas text-ink/70">{{ $limit->control_class }}</span>
                                @if ($limit->control_points_count)<span class="block text-[10.5px] text-teal-deep mt-0.5">{{ trans_choice('library.limits.linked_points', $limit->control_points_count, ['count' => $limit->control_points_count]) }}</span>@endif
                            </td>
                            <td class="px-4 py-2.5"><span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $limit->status === ProgramStatus::Active, 'bg-amber-soft text-amber-deep' => $limit->status !== ProgramStatus::Active])>{{ $limit->status->label() }}</span></td>
                            <td class="px-4 py-2.5 text-end whitespace-nowrap">
                                <a href="{{ route('admin.haccp.limits.edit', $limit) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink/55">{{ __('library.common.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($limits->hasPages())<div class="px-4 py-3 border-t border-black/5">{{ $limits->links() }}</div>@endif
    </section>
</x-layouts.admin>
