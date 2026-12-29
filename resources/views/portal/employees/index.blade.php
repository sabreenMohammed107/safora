@php
    use App\Enums\EmployeeStanding;

    $alertDays = app(\App\Services\Employees\EmployeeRegister::class)->alertDays();
@endphp

{{-- Portal «العاملون والشهادات»: counters, officer banner, tabs, live search and the employees table. --}}
<x-layouts.portal :title="__('employees.title')">
    <section class="card p-5">
        @include('portal.employees.partials.header', ['heading' => __('employees.title'), 'intro' => __('employees.intro'), 'active' => 'index'])

        <div class="mt-4 grid grid-cols-2 lg:grid-cols-5 gap-3">
            @foreach (['all' => 'text-ink', 'valid' => 'text-emerald', 'expiring' => 'text-amber-deep', 'expired' => 'text-rose', 'missing_training' => 'text-rose'] as $key => $color)
                <a href="{{ route('portal.employees.index', $key === 'valid' ? [] : ['tab' => $key]) }}" class="rounded-xl bg-canvas px-4 py-3 hover:bg-black/5">
                    <p class="text-[11px] font-bold text-ink/60">{{ __('employees.counters.'.$key, ['days' => $alertDays]) }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5 {{ $color }}">{{ $counts[$key] }}</p>
                </a>
            @endforeach
        </div>

        @if ($withoutOfficer->isNotEmpty() && $counts['all'] > 0)
            <div class="mt-4 flex items-start gap-3 rounded-xl border border-amber/30 bg-amber-soft px-4 py-3 text-[12.5px] text-amber-deep">
                <i class="fa-solid fa-user-shield mt-0.5"></i>
                <div>
                    <p class="font-bold">{{ __('employees.banner.no_officer', ['branches' => $withoutOfficer->pluck('name')->join('، ')]) }}</p>
                    <p class="opacity-80">{{ __('employees.banner.no_officer_hint') }}</p>
                </div>
            </div>
        @endif
    </section>

    <section class="card overflow-hidden" x-data="listSearch()">
        <div class="flex flex-wrap items-end justify-between gap-2 border-b border-black/5 px-3 pt-3">
            <nav class="flex flex-wrap gap-1 text-[13px]" aria-label="{{ __('employees.title') }}">
                @foreach (\App\Http\Controllers\Portal\EmployeeController::TABS as $key)
                    @php
                        $current = $tab === $key;
                    @endphp
                    <a href="{{ route('portal.employees.index', $key === 'all' ? [] : ['tab' => $key]) }}" @if ($current) aria-current="page" @endif
                       @class(['px-3 py-2 rounded-t-lg font-bold border-b-2 -mb-px', 'border-teal text-teal-deep' => $current, 'border-transparent text-ink/55 hover:text-ink' => ! $current])>
                        {{ __('employees.tabs.'.$key) }} <span class="font-mono text-[11px] opacity-60">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>
            <div class="pb-2"><x-search-input class="w-full sm:w-64 py-1.5!" /></div>
        </div>

        @if ($rows->isEmpty())
            <div class="p-10 text-center text-ink/55">
                <i class="fa-solid fa-users text-3xl text-teal"></i>
                <p class="mt-2 font-bold">{{ __('employees.empty.list') }}</p>
                @if ($canManage)
                    <a href="{{ route('portal.employees.create') }}" class="btn-primary mt-3 px-4 py-2 text-xs font-bold"><i class="fa-solid fa-user-plus"></i> {{ __('employees.actions.add') }}</a>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] text-[13px]">
                    <thead><tr class="bg-canvas/60 text-[11px] font-extrabold text-ink/60">
                        <th class="px-4 py-2 text-start">{{ __('employees.columns.employee') }}</th>
                        @if ($branch === null)<th class="px-4 py-2 text-start">{{ __('employees.fields.branch') }}</th>@endif
                        <th class="px-4 py-2 text-start">{{ __('employees.columns.food') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('employees.columns.certificate') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('employees.columns.training') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('employees.columns.status') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $employee = $row->employee;
                            @endphp
                            <tr class="border-t border-black/5 hover:bg-canvas/50" data-search="{{ $employee->code }} {{ $employee->name }} {{ $employee->job_title }} {{ $employee->category->label() }} {{ $row->certificate?->number }}">
                                <td class="px-4 py-2.5">
                                    <a href="{{ route('portal.employees.show', $employee) }}" class="group block">
                                        <span class="font-mono text-[11px] font-bold text-ink/45" dir="ltr">{{ $employee->code }}</span>
                                        <span class="font-extrabold group-hover:text-teal-deep">{{ $employee->name }}</span>
                                        @if ($employee->is_food_safety_officer)
                                            <span class="pill bg-teal-soft text-teal-deep ms-1" title="{{ __('employees.fields.officer') }}"><i class="fa-solid fa-user-shield"></i> {{ __('employees.show.officer') }}</span>
                                        @endif
                                        <span class="block text-[11.5px] text-ink/55">{{ collect([$employee->job_title, $employee->category->label()])->filter()->join(' · ') }}</span>
                                    </a>
                                </td>
                                @if ($branch === null)<td class="px-4 py-2.5 text-[12px] text-ink/70">{{ $employee->branch->name }}</td>@endif
                                <td class="px-4 py-2.5">
                                    @if ($employee->handles_food)
                                        <i class="fa-solid fa-utensils text-brand" title="{{ __('employees.yes') }}"></i>
                                    @else
                                        <span class="text-ink/35">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5">
                                    @include('portal.employees.partials.standing', ['standing' => $row->certificateStanding, 'text' => $row->certificate?->expires_on->toDateString()])
                                    @if ($row->foodBlocked())
                                        <p class="mt-1 text-[11px] font-bold text-rose-deep" title="{{ __('employees.flag.food_blocked_hint') }}"><i class="fa-solid fa-ban"></i> {{ __('employees.flag.food_blocked') }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5">
                                    @include('portal.employees.partials.standing', ['standing' => $row->trainingStanding(), 'text' => $row->heldCount().' / '.$row->requiredCount()])
                                </td>
                                <td class="px-4 py-2.5">
                                    @if ($employee->active)
                                        @include('portal.employees.partials.standing', ['standing' => $row->standing])
                                    @else
                                        <span class="pill bg-canvas text-ink/55">{{ __('employees.show.inactive') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-search-empty />
        @endif
    </section>
</x-layouts.portal>
