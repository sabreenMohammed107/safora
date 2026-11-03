@php
    use App\Enums\ControlClass;
    use App\Enums\ProgramStatus;
    use App\Services\Forms\FormText;
@endphp

<x-layouts.admin :title="__('library.points.title')" eyebrow="HACCP COMMAND CENTER · CCP / OPRP" :heading="__('library.points.title')" :intro="__('library.points.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.nav.control_points') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="{{ route('admin.haccp.points.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('library.points.new') }}</a>
    </x-slot:actions>

    <section class="card">
        <form method="GET" class="p-4 border-b border-black/5 grid sm:grid-cols-[minmax(0,2fr)_repeat(2,minmax(0,1fr))_auto] gap-3 items-end">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('library.common.search') }}" class="fld mt-0!" aria-label="{{ __('library.common.search') }}">
            <select name="class" class="fld mt-0!" aria-label="{{ __('library.points.fields.control_class') }}">
                <option value="">{{ __('library.common.all') }}</option>
                @foreach (ControlClass::cases() as $class)<option value="{{ $class->value }}" @selected(($filters['class'] ?? '') === $class->value)>{{ $class->label() }}</option>@endforeach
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
                    <th class="px-4 py-2 text-start">{{ __('library.points.fields.step') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.points.fields.critical_limit') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.points.fields.hazard') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.points.score') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.common.status') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($points as $point)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <span class="font-mono text-[12px] font-bold">{{ $point->code }}</span>
                                <span @class(['block w-fit mt-0.5 pill', 'bg-rose-soft text-rose-deep' => $point->control_class === ControlClass::Ccp, 'bg-teal-soft text-teal-deep' => $point->control_class === ControlClass::Oprp, 'bg-canvas text-ink/60' => $point->control_class === ControlClass::Pending])>{{ $point->control_class->label() }}</span>
                            </td>
                            <td class="px-4 py-2.5 font-bold">{{ $point->step }}</td>
                            <td class="px-4 py-2.5">
                                @if ($point->criticalLimit)
                                    <span class="font-mono font-bold" dir="ltr">{{ $point->criticalLimit->expression() }}</span>
                                    <span class="block text-[11px] text-ink/55"><span class="font-mono">{{ $point->criticalLimit->code }}</span> · {{ $point->criticalLimit->product }}</span>
                                @else
                                    <span class="text-ink/45">{{ __('library.points.no_limit') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-[12px]">{{ isset($hazards[$point->hazard_code]) ? FormText::in($hazards[$point->hazard_code]['name']) : '—' }}</td>
                            <td class="px-4 py-2.5 font-mono">
                                @if ($point->riskScore())
                                    <span @class(['font-bold', 'text-rose-deep' => $point->isSignificant()])>{{ $point->riskScore() }}</span>
                                @else — @endif
                            </td>
                            <td class="px-4 py-2.5"><span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $point->status === ProgramStatus::Active, 'bg-amber-soft text-amber-deep' => $point->status !== ProgramStatus::Active])>{{ $point->status->label() }}</span></td>
                            <td class="px-4 py-2.5 text-end"><a href="{{ route('admin.haccp.points.edit', $point) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-ink/55">{{ __('library.common.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($points->hasPages())<div class="px-4 py-3 border-t border-black/5">{{ $points->links() }}</div>@endif
    </section>
</x-layouts.admin>
