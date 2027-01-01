{{-- «المراقبة اليومية» in all-branches mode: one row per branch (read-only); open a branch to work in it. --}}
<x-layouts.portal :title="__('monitoring.title')">
    <div class="space-y-5">
        <section class="card p-5">
            @include('portal.monitoring.partials.header', ['heading' => __('monitoring.title'), 'intro' => __('monitoring.compare.intro'), 'branch' => null])
        </section>

        <section class="card overflow-x-auto">
            <table class="w-full min-w-[720px] text-[13px]">
                <thead><tr class="bg-canvas/60 text-[11px] font-extrabold text-ink/60">
                    <th class="px-4 py-2 text-start">{{ __('monitoring.compare.branch') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.counters.points') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.counters.done_today') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.counters.deviations_today') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.counters.open_now') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.hold.title') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.compare.week') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-3 font-bold">{{ $row['branch']->name }}</td>
                            <td class="px-4 py-3 font-mono">{{ $row['points'] }}</td>
                            <td class="px-4 py-3 font-mono">{{ $row['stats']['done'] }} / {{ $row['stats']['due'] }}</td>
                            <td @class(['px-4 py-3 font-mono', 'font-bold text-rose-deep' => $row['stats']['deviation'] > 0])>{{ $row['stats']['deviation'] }}</td>
                            <td @class(['px-4 py-3 font-mono', 'font-bold text-amber-deep' => $row['stats']['open'] > 0])>{{ $row['stats']['open'] }}</td>
                            <td @class(['px-4 py-3 font-mono', 'font-bold text-amber-deep' => $row['holds'] > 0])>{{ $row['holds'] }}</td>
                            <td class="px-4 py-3">
                                @include('portal.monitoring.partials.completion', ['completion' => $row['completion']])
                            </td>
                            <td class="px-4 py-3 text-end">
                                <form method="POST" action="{{ route('portal.branch.update') }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="branch" value="{{ $row['branch']->id }}">
                                    <button type="submit" class="btn-ghost px-3 py-1.5 text-xs font-bold">{{ __('monitoring.compare.open') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    </div>
</x-layouts.portal>
