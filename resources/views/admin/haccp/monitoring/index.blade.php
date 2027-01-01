@php
    use App\Enums\MonitoringApproval as ApprovalMode;
@endphp

{{-- HACCP center «متابعة المراقبة»: each active client's daily monitoring (last 7 days) and SAFORA's default setup. --}}
<x-layouts.admin :title="__('monitoring.admin.title')" :eyebrow="__('monitoring.admin.eyebrow')" :heading="__('monitoring.admin.title')" :intro="__('monitoring.admin.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.nav.monitoring') }}</span>
    </x-slot:breadcrumbs>

    <div class="space-y-5" x-data="listSearch()">
        <div class="grid gap-3 sm:grid-cols-3">
            @foreach ([
                ['fa-building', 'bg-ink text-white', $counts['all'], __('monitoring.admin.client')],
                ['fa-triangle-exclamation', 'bg-rose-soft text-rose-deep', $counts['risk'], __('monitoring.admin.filter_risk')],
                ['fa-circle-pause', 'bg-amber-soft text-amber-deep', $stopped, __('monitoring.admin.stopped')],
            ] as [$icon, $tone, $value, $label])
                <div class="flex items-center gap-3 rounded-2xl bg-white p-4 shadow-card ring-1 ring-black/5">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $tone }}"><i class="fa-solid {{ $icon }} text-lg"></i></span>
                    <span>
                        <span class="block font-mono text-2xl font-extrabold leading-none">{{ $value }}</span>
                        <span class="mt-1 block text-[12px] font-bold text-ink/60">{{ $label }}</span>
                    </span>
                </div>
            @endforeach
        </div>

        <section class="card">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-black/5 px-5 py-3">
                <div class="flex flex-wrap items-center gap-2">
                    @foreach (['all', 'risk', 'never'] as $key)
                        <a href="{{ route('admin.haccp.monitoring.index', $key === 'all' ? [] : ['filter' => $key]) }}"
                           @class(['rounded-full border px-4 py-1.5 text-[12.5px] font-bold', 'border-ink bg-ink text-white' => $filter === $key, 'border-black/10 bg-white text-ink/70' => $filter !== $key])>
                            {{ __('monitoring.admin.filter_'.$key) }} <span class="font-mono">{{ $counts[$key] }}</span>
                        </a>
                    @endforeach
                </div>
                <x-search-input :placeholder="__('monitoring.admin.search')" class="w-full sm:w-64" />
            </header>
            <p class="px-5 pt-3 text-[11.5px] text-ink/55">{{ __('monitoring.admin.stopped_hint', ['days' => \App\Http\Controllers\Admin\MonitoringController::STOPPED_DAYS]) }}</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[860px] text-[13px]">
                    <thead><tr class="bg-canvas/60 text-[11px] font-extrabold text-ink/60">
                        <th class="px-4 py-2 text-start">{{ __('monitoring.admin.client') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('monitoring.admin.branches') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('monitoring.overview.points') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('monitoring.overview.week') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('monitoring.overview.deviations') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('monitoring.overview.holds') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('monitoring.overview.last') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('monitoring.overview.approval') }}</th>
                        <th class="px-4 py-2"></th>
                    </tr></thead>
                    <tbody data-search-group>
                        @forelse ($rows as $row)
                            @php
                                $overview = $row['overview'];
                            @endphp
                            <tr class="border-t border-black/5" data-search="{{ $row['client']->code }} {{ $row['client']->company }} {{ $row['client']->typed('company_en') }}">
                                <td class="px-4 py-2.5">
                                    <span class="font-bold">{{ $row['client']->company }}</span>
                                    <span class="block font-mono text-[11px] text-ink/50">{{ $row['client']->code }}</span>
                                    @if ($row['risk'])<span class="pill bg-rose-soft text-rose-deep text-[10.5px]"><i class="fa-solid fa-triangle-exclamation"></i> {{ __('monitoring.admin.filter_risk') }}</span>@endif
                                </td>
                                <td class="px-4 py-2.5 font-mono">{{ count($overview['rows']) }}</td>
                                <td class="px-4 py-2.5 font-mono">{{ $overview['points'] }}</td>
                                <td class="px-4 py-2.5">@include('portal.monitoring.partials.completion', ['completion' => ['percent' => $overview['percent']]])</td>
                                <td @class(['px-4 py-2.5 font-mono', 'font-bold text-rose-deep' => $overview['deviations'] > 0])>{{ $overview['deviations'] }}</td>
                                <td @class(['px-4 py-2.5 font-mono', 'font-bold text-amber-deep' => $overview['holds'] > 0])>{{ $overview['holds'] }}</td>
                                <td @class(['px-4 py-2.5 text-[12px]', 'font-bold text-rose-deep' => $overview['points'] > 0 && ($row['days_ago'] === null || $row['days_ago'] >= \App\Http\Controllers\Admin\MonitoringController::STOPPED_DAYS)])>
                                    @if ($overview['last'])
                                        <span class="whitespace-nowrap font-mono">{{ $overview['last']->format('Y-m-d H:i') }}</span>
                                        @if ($row['days_ago'] > 0)<span class="block text-[11px]">{{ __('monitoring.overview.days_ago', ['days' => $row['days_ago']]) }}</span>@endif
                                    @else
                                        {{ __('monitoring.overview.never') }}
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 text-[12px]">{{ $overview['mode']->label() }}</td>
                                <td class="px-4 py-2.5 text-end"><a href="{{ route('admin.clients.show', $row['client']) }}" class="btn-ghost px-3 py-1.5 text-xs font-bold">{{ __('monitoring.admin.open_client') }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-8 text-center text-ink/55">{{ __('monitoring.overview.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 pb-4"><x-search-empty /></div>
        </section>

        @if ($canEditDefaults)
            <form method="POST" action="{{ route('admin.haccp.monitoring.defaults') }}" class="card space-y-4 p-5">
                @csrf
                @method('PUT')
                <div>
                    <h2 class="font-extrabold"><i class="fa-solid fa-sliders text-teal"></i> {{ __('monitoring.admin.defaults') }}</h2>
                    <p class="text-[12px] text-ink/60">{{ __('monitoring.admin.defaults_hint') }}</p>
                </div>
                <div class="grid gap-4 lg:grid-cols-3">
                    <label class="block">
                        <span class="lbl">{{ __('monitoring.admin.default_approval') }}</span>
                        <select name="approval" class="fld">
                            @foreach (ApprovalMode::cases() as $case)
                                <option value="{{ $case->value }}" @selected(old('approval', $defaults['approval']->value) === $case->value)>{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="lbl">{{ __('monitoring.admin.default_rounds') }}</span>
                        <input name="rounds" value="{{ old('rounds', implode(', ', $defaults['rounds'])) }}" maxlength="200" class="fld font-mono" dir="ltr">
                        <span class="mt-1 block text-[11px] text-ink/50">{{ __('monitoring.admin.default_rounds_hint') }}</span>
                        @error('rounds')<p class="fld-error">{{ $message }}</p>@enderror
                    </label>
                    <label class="block">
                        <span class="lbl">{{ __('monitoring.admin.default_late') }}</span>
                        <input type="number" name="late_minutes" min="5" max="240" value="{{ old('late_minutes', $defaults['late_minutes']) }}" class="fld w-32 font-mono" dir="ltr">
                        @error('late_minutes')<p class="fld-error">{{ $message }}</p>@enderror
                    </label>
                </div>
                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('monitoring.admin.save') }}</button>
            </form>
        @endif
    </div>
</x-layouts.admin>
