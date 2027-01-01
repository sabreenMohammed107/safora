@php
    use App\Enums\MonitoringApproval as ApprovalMode;
    use App\Enums\MonitoringFrequency;
@endphp

{{-- «إعداد المراقبة» (C4): the owner's sign-off choice for the company; the branch's round times, grace
     minutes and default quality officer; each control point's frequency, officer and place on the round. --}}
<x-layouts.portal :title="__('monitoring.settings.title')">
    <div class="space-y-5">
        <section class="card p-5">
            @include('portal.monitoring.partials.header', ['heading' => __('monitoring.settings.title'), 'intro' => __('monitoring.settings.intro'), 'active' => 'settings'])
        </section>

        <section class="card p-5">
            <h2 class="font-extrabold"><i class="fa-solid fa-file-signature text-teal"></i> {{ __('monitoring.settings.company') }}</h2>
            <p class="text-[12px] text-ink/60">{{ __('monitoring.settings.company_hint') }}</p>
            @if ($isOwner)
                <form method="POST" action="{{ route('portal.monitoring.settings.company') }}" class="mt-3 space-y-3" x-data="{ mode: @js($mode->value) }">
                    @csrf
                    @method('PUT')
                    <div class="grid gap-2 sm:grid-cols-3">
                        @foreach (ApprovalMode::cases() as $case)
                            <label class="cursor-pointer rounded-xl border border-black/10 p-3 has-checked:border-teal has-checked:bg-teal-soft/40">
                                <input type="radio" name="approval" value="{{ $case->value }}" x-model="mode" class="accent-teal" @checked($mode === $case)>
                                <span class="ms-1 font-extrabold text-[13px]">{{ $case->label() }}</span>
                                <span class="mt-1 block text-[11.5px] text-ink/60">{{ __('monitoring.approval_hint.'.$case->value) }}</span>
                            </label>
                        @endforeach
                    </div>
                    <label class="block sm:w-64" x-show="mode === 'weekly'" x-cloak>
                        <span class="lbl">{{ __('monitoring.settings.approval_day') }}</span>
                        <select name="approval_day" class="fld">
                            @foreach (range(0, 6) as $day)
                                <option value="{{ $day }}" @selected($approvalDay === $day)>{{ __('monitoring.weekdays.'.$day) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn-dark px-4 py-2 text-xs font-bold">{{ __('monitoring.settings.save_company') }}</button>
                </form>
            @else
                <p class="mt-2 text-[13px] font-bold">{{ $mode->label() }} @if ($mode === ApprovalMode::Weekly)· {{ __('monitoring.weekdays.'.$approvalDay) }}@endif</p>
                <p class="text-[11.5px] text-ink/50">{{ __('monitoring.settings.owner_only') }}</p>
            @endif
        </section>

        <form method="POST" action="{{ route('portal.monitoring.settings.update') }}" class="space-y-5">
            @csrf
            @method('PUT')
            <section class="card p-5" x-data="{ rounds: @js(old('rounds', $rounds)) }">
                <h2 class="font-extrabold"><i class="fa-regular fa-clock text-teal"></i> {{ __('monitoring.settings.branch', ['branch' => $branch->name]) }}</h2>
                <div class="mt-3 grid gap-4 lg:grid-cols-3">
                    <div>
                        <span class="lbl">{{ __('monitoring.settings.rounds') }}</span>
                        <p class="text-[11px] text-ink/50">{{ __('monitoring.settings.rounds_hint') }}</p>
                        <div class="mt-1.5 flex flex-wrap items-center gap-2">
                            <template x-for="(time, index) in rounds" :key="index">
                                <span class="inline-flex items-center gap-1">
                                    <input type="time" :name="'rounds[' + index + ']'" x-model="rounds[index]" class="fld mt-0! w-28 py-1.5! font-mono" dir="ltr">
                                    <button type="button" class="text-ink/40 hover:text-rose" @click="rounds.splice(index, 1)" x-show="rounds.length > 1" aria-label="{{ __('monitoring.settings.remove_round') }}"><i class="fa-solid fa-xmark"></i></button>
                                </span>
                            </template>
                            <button type="button" class="btn-ghost px-2.5 py-1.5 text-xs font-bold" @click="rounds.push('')" x-show="rounds.length < 12"><i class="fa-solid fa-plus"></i> {{ __('monitoring.settings.add_round') }}</button>
                        </div>
                        @error('rounds')<p class="fld-error">{{ $message }}</p>@enderror
                        @error('rounds.*')<p class="fld-error">{{ $message }}</p>@enderror
                    </div>
                    <label class="block">
                        <span class="lbl">{{ __('monitoring.settings.late_minutes') }}</span>
                        <input type="number" name="late_minutes" min="5" max="240" value="{{ old('late_minutes', $lateMinutes) }}" class="fld w-32 font-mono" dir="ltr">
                        <p class="mt-1 text-[11px] text-ink/50">{{ __('monitoring.settings.late_hint') }}</p>
                        @error('late_minutes')<p class="fld-error">{{ $message }}</p>@enderror
                    </label>
                    <label class="block">
                        <span class="lbl">{{ __('monitoring.settings.officer') }}</span>
                        <select name="officer_id" class="fld">
                            <option value="">{{ __('monitoring.settings.any_officer') }}</option>
                            @foreach ($officers as $officer)
                                <option value="{{ $officer->id }}" @selected((int) old('officer_id', $branch->monitoring_officer_id) === $officer->id)>{{ $officer->name }}</option>
                            @endforeach
                        </select>
                        @if ($officers->isEmpty())
                            <p class="mt-1 text-[11px] font-bold text-amber-deep"><i class="fa-solid fa-triangle-exclamation"></i> {{ __('monitoring.settings.no_officers') }}</p>
                        @endif
                    </label>
                </div>
            </section>

            <section class="card">
                <header class="border-b border-black/5 px-5 py-3">
                    <h2 class="font-extrabold"><i class="fa-solid fa-crosshairs text-rose"></i> {{ __('monitoring.settings.points') }} <span class="font-mono text-[12px] text-ink/55">{{ $points->count() }}</span></h2>
                    <p class="text-[11.5px] text-ink/55">{{ __('monitoring.settings.points_hint') }}</p>
                </header>
                @if ($points->isEmpty())
                    <p class="px-5 py-6 text-[13px] text-ink/55">{{ __('monitoring.empty.hint') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[980px] text-[12.5px]">
                            <thead><tr class="bg-canvas/60 text-[11px] font-extrabold text-ink/60">
                                <th class="px-3 py-2 text-start">{{ __('monitoring.settings.on') }}</th>
                                <th class="px-3 py-2 text-start">{{ __('monitoring.settings.point') }}</th>
                                <th class="px-3 py-2 text-start">{{ __('monitoring.limit') }}</th>
                                <th class="px-3 py-2 text-start">{{ __('monitoring.frequency_label') }}</th>
                                <th class="px-3 py-2 text-start">{{ __('monitoring.point.officer') }}</th>
                                <th class="px-3 py-2 text-start">{{ __('monitoring.location') }}</th>
                                <th class="px-3 py-2 text-start">{{ __('monitoring.settings.order') }}</th>
                            </tr></thead>
                            <tbody>
                                @foreach ($points as $point)
                                    <tr class="border-t border-black/5 align-top" x-data="{ frequency: @js($point->followsLibrary() ? '' : $point->frequency->value), library: @js($point->libraryFrequency->value) }">
                                        <td class="px-3 py-2">
                                            <input type="hidden" name="points[{{ $point->key }}][active]" value="0">
                                            <input type="checkbox" name="points[{{ $point->key }}][active]" value="1" class="mt-1 size-4 accent-emerald" @checked($point->active)>
                                        </td>
                                        <td class="px-3 py-2">
                                            <span @class(['pill text-[10.5px] font-extrabold', 'bg-rose-soft text-rose-deep' => $point->cls === 'CCP', 'bg-amber-soft text-amber-deep' => $point->cls !== 'CCP'])>{{ $point->number }}</span>
                                            <span class="font-bold">{{ $point->product->name }}</span>
                                            <span class="block text-[11.5px] text-ink/55">{{ $point->stageName() }} · {{ $point->hazardName }}</span>
                                        </td>
                                        <td class="px-3 py-2" dir="auto">{{ $point->summary() }}</td>
                                        <td class="px-3 py-2">
                                            <div class="flex flex-wrap gap-1">
                                                <select name="points[{{ $point->key }}][frequency]" x-model="frequency" class="fld mt-0! w-56 py-1.5! text-[12px]">
                                                    <option value="">{{ __('monitoring.settings.library_default', ['frequency' => $point->libraryFrequencyLabel()]) }}</option>
                                                    @foreach (MonitoringFrequency::cases() as $case)
                                                        <option value="{{ $case->value }}">{{ __('monitoring.frequency_short.'.$case->value) }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="number" min="1" max="12" name="points[{{ $point->key }}][hours]" value="{{ $point->hours ?? 2 }}" x-show="frequency === 'hours'" class="fld mt-0! w-16 py-1.5! font-mono text-[12px]" dir="ltr" aria-label="{{ __('monitoring.settings.hours') }}">
                                                <select name="points[{{ $point->key }}][weekday]" x-show="frequency === 'weekly' || (frequency === '' && library === 'weekly')" class="fld mt-0! w-28 py-1.5! text-[12px]">
                                                    @foreach (range(0, 6) as $day)
                                                        <option value="{{ $day }}" @selected($point->weekday === $day)>{{ __('monitoring.weekdays.'.$day) }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2">
                                            <select name="points[{{ $point->key }}][officer_id]" class="fld mt-0! w-40 py-1.5! text-[12px]">
                                                <option value="">{{ __('monitoring.settings.branch_officer') }}</option>
                                                @foreach ($officers as $officer)
                                                    <option value="{{ $officer->id }}" @selected($point->setting?->officer_id === $officer->id)>{{ $officer->name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="px-3 py-2"><input name="points[{{ $point->key }}][location]" value="{{ $point->location }}" maxlength="100" dir="auto" class="fld mt-0! w-36 py-1.5! text-[12px]" placeholder="{{ __('monitoring.settings.location_hint') }}"></td>
                                        <td class="px-3 py-2"><input type="number" min="0" max="999" name="points[{{ $point->key }}][sort]" value="{{ $point->setting?->sort ?: '' }}" class="fld mt-0! w-16 py-1.5! font-mono text-[12px]" dir="ltr"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary px-5 py-2.5 text-sm font-extrabold"><i class="fa-solid fa-floppy-disk"></i> {{ __('monitoring.settings.save') }}</button>
            </div>
        </form>
    </div>
</x-layouts.portal>
