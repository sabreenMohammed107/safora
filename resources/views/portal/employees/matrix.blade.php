{{-- Training matrix: active employees × courses. ✓ valid, ⚠ expiring, ✗ expired / missing, — not required; a cell opens the training dialog on the employee page. --}}
<x-layouts.portal :title="__('employees.matrix.title')">
    <section class="card p-5">
        @include('portal.employees.partials.header', ['heading' => __('employees.matrix.title'), 'intro' => __('employees.matrix.intro'), 'active' => 'matrix'])
        <div class="mt-3 flex flex-wrap gap-3 text-[11.5px] font-bold text-ink/65">
            <span><span class="inline-grid size-5 place-items-center rounded bg-emerald-soft text-emerald-deep">✓</span> {{ __('employees.matrix.legend_valid') }}</span>
            <span><span class="inline-grid size-5 place-items-center rounded bg-amber-soft text-amber-deep">⚠</span> {{ __('employees.matrix.legend_expiring') }}</span>
            <span><span class="inline-grid size-5 place-items-center rounded bg-rose-soft text-rose-deep">✗</span> {{ __('employees.matrix.legend_problem') }}</span>
            <span><span class="inline-grid size-5 place-items-center rounded bg-canvas text-ink/40">—</span> {{ __('employees.matrix.legend_none') }}</span>
        </div>
    </section>

    <section class="card overflow-hidden">
        @if ($rows->isEmpty())
            <p class="p-10 text-center text-ink/55 font-bold">{{ __('employees.empty.list') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="text-[12px] border-collapse">
                    <thead>
                        <tr class="bg-canvas/60">
                            <th class="sticky start-0 z-10 bg-canvas px-3 py-2 text-start text-[11px] font-extrabold text-ink/60 min-w-[200px]">{{ __('employees.columns.employee') }}</th>
                            <th class="px-2 py-2 text-[10.5px] font-extrabold text-ink/60 min-w-[90px]">{{ __('employees.health_certificate') }}</th>
                            @foreach ($courses as $course)
                                <th class="px-2 py-2 align-bottom min-w-[96px]">
                                    <span class="block font-mono text-[10px] text-ink/45" dir="ltr">{{ $course->code }}</span>
                                    <span class="block text-[11px] font-bold leading-tight">{{ $course->name }}</span>
                                    @if ($canManage)
                                        <a href="{{ route('portal.employees.session.create', ['course' => $course->id]) }}" class="mt-1 inline-block text-[10px] font-bold text-teal-deep hover:underline" title="{{ __('employees.matrix.session_for') }}"><i class="fa-solid fa-chalkboard-user"></i></a>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-t border-black/5">
                                <th class="sticky start-0 bg-white px-3 py-1.5 text-start font-normal">
                                    <a href="{{ route('portal.employees.show', $row->employee) }}" class="font-bold hover:text-teal-deep">{{ $row->employee->name }}</a>
                                    <span class="block text-[10.5px] text-ink/50"><span class="font-mono" dir="ltr">{{ $row->employee->code }}</span> · {{ $row->employee->category->label() }}@if ($branch === null) · {{ $row->employee->branch->name }}@endif</span>
                                </th>
                                <td class="px-2 py-1.5 text-center">
                                    <a href="{{ route('portal.employees.show', $row->employee) }}" class="inline-grid h-7 min-w-7 place-items-center rounded px-1 font-bold {{ $row->certificateStanding->tone() }}" title="{{ $row->certificateStanding->label() }} {{ $row->certificate?->expires_on->toDateString() }}">
                                        {{ match ($row->certificateStanding->value) { 'valid' => '✓', 'expiring' => '⚠', default => '✗' } }}
                                    </a>
                                </td>
                                @foreach ($courses as $course)
                                    @php
                                        $cell = $row->course($course->id);
                                        $link = route('portal.employees.show', $canManage ? [$row->employee, 'course' => $course->id] : $row->employee);
                                    @endphp
                                    <td class="px-2 py-1.5 text-center">
                                        @if ($cell === null)
                                            <a href="{{ $link }}" class="inline-grid h-7 min-w-7 place-items-center rounded bg-canvas px-1 text-ink/35">—</a>
                                        @else
                                            <a href="{{ $link }}" class="inline-grid h-7 min-w-7 place-items-center rounded px-1 font-bold {{ $cell['standing']->tone() }}"
                                               title="{{ $cell['standing']->label() }}{{ $cell['training']?->expires_on ? ' · '.$cell['training']->expires_on->toDateString() : '' }}">
                                                {{ match ($cell['standing']->value) { 'valid' => '✓', 'expiring' => '⚠', default => '✗' } }}
                                            </a>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layouts.portal>
