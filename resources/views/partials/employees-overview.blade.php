{{-- Read-only employees card for SAFORA staff and agents (admin / agent client page). Expects $overview from EmployeeRegister::branchOverview(). --}}
<section class="card">
    <header class="px-5 py-4 border-b border-black/5">
        <h2 class="font-extrabold"><i class="fa-solid fa-id-card-clip text-teal"></i> {{ __('employees.card.title') }}</h2>
        <p class="text-[11.5px] text-ink/55">{{ __('employees.card.intro') }}</p>
    </header>
    @if (collect($overview)->sum('employees') === 0)
        <p class="px-5 py-4 text-[13px] text-ink/55">{{ __('employees.card.empty') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[640px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-4 py-2 text-start">{{ __('employees.fields.branch') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('employees.card.employees') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('employees.card.valid') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('employees.card.expiring') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('employees.card.expired') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('employees.card.missing_training') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('employees.card.officer') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($overview as $row)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 font-bold">{{ $row['branch']->name }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ $row['employees'] }}</td>
                            <td class="px-4 py-2.5 font-mono text-emerald-deep">{{ $row['valid'] }}</td>
                            <td @class(['px-4 py-2.5 font-mono', 'text-amber-deep font-bold' => $row['expiring'] > 0])>{{ $row['expiring'] }}</td>
                            <td @class(['px-4 py-2.5 font-mono', 'text-rose-deep font-bold' => $row['expired'] > 0])>{{ $row['expired'] }}</td>
                            <td @class(['px-4 py-2.5 font-mono', 'text-rose-deep font-bold' => $row['missing_training'] > 0])>{{ $row['missing_training'] }}</td>
                            <td class="px-4 py-2.5">
                                @if ($row['officer'])
                                    {{ $row['officer'] }}
                                @else
                                    <span class="font-bold text-rose-deep">{{ __('employees.none') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
