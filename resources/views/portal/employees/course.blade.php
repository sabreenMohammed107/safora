@php
    use App\Enums\EmployeeStanding;
    use App\Enums\TrainingAudience;

    $required = $course->audience !== TrainingAudience::Optional;
    $coverage = $stats['required'] > 0 ? (int) round($stats['covered'] * 100 / $stats['required']) : null;
    $avatarTones = ['bg-teal-soft text-teal-deep', 'bg-brand-soft text-brand-deep', 'bg-emerald-soft text-emerald-deep', 'bg-amber-soft text-amber-deep', 'bg-rose-soft text-rose-deep'];
@endphp

{{-- One course, landing-page style: dark hero (title, description, meta), the cover card with the session
     button, what trainees learn, and who in view holds it / let it expire / still needs it. --}}
<x-layouts.portal :title="$course->name">
    <div class="space-y-5">
        <section class="relative overflow-hidden rounded-2xl bg-ink text-white">
            <span class="absolute -top-24 -end-16 size-72 rounded-full bg-brand/15 blur-3xl"></span>
            <span class="absolute -bottom-24 start-1/4 size-72 rounded-full bg-teal/20 blur-3xl"></span>
            <div class="relative grid gap-6 p-5 sm:p-7 lg:grid-cols-3">
                <div class="space-y-3 lg:col-span-2">
                    <nav class="flex items-center gap-2 text-[12px] font-bold text-white/60">
                        <a href="{{ route('portal.employees.courses.index') }}" class="hover:text-brand"><i class="fa-solid fa-graduation-cap"></i> {{ __('employees.courses.back') }}</a>
                        <i class="fa-solid fa-chevron-left text-[9px] ltr:rotate-180"></i>
                        <span class="font-mono" dir="ltr">{{ $course->code }}</span>
                    </nav>
                    <h1 class="text-2xl font-extrabold leading-tight sm:text-3xl">{{ $course->name }}</h1>
                    @if (filled($course->description))
                        <p class="max-w-2xl text-[14px] leading-relaxed text-white/75">{{ $course->description }}</p>
                    @endif
                    <div class="flex flex-wrap items-center gap-2 pt-1 text-[12px] font-bold">
                        @if ($required)
                            <span class="rounded-full bg-brand px-3 py-1 text-white"><i class="fa-solid fa-circle-check"></i> {{ __('employees.courses.required_badge') }} · {{ $course->audience->label() }}</span>
                        @else
                            <span class="rounded-full bg-white/10 px-3 py-1">{{ $course->audience->label() }}</span>
                        @endif
                        @if ($course->hours)
                            <span class="rounded-full bg-white/10 px-3 py-1"><i class="fa-regular fa-clock"></i> {{ __('employees.courses.hours', ['count' => $course->hours]) }}</span>
                        @endif
                        <span class="rounded-full bg-white/10 px-3 py-1"><i class="fa-solid fa-rotate"></i> {{ $course->expires() ? __('employees.courses.validity', ['count' => $course->validity_months]) : __('employees.fields.validity_none') }}</span>
                    </div>
                    <p class="text-[12.5px] text-white/60">
                        <i @class(['fa-solid', 'fa-shield-heart text-brand' => $course->isSafora(), 'fa-building text-teal' => ! $course->isSafora()])></i>
                        {{ $course->isSafora() ? __('employees.courses.by_safora') : __('employees.courses.by_company') }}
                        · <i class="fa-solid fa-code-branch"></i> {{ $branch?->name ?? __('employees.all_branches') }}
                    </p>
                    <div class="flex flex-wrap gap-6 pt-2">
                        <div><p class="font-mono text-2xl font-extrabold">{{ $stats['holders'] }}</p><p class="text-[11.5px] text-white/55">{{ __('employees.courses.holders_title') }}</p></div>
                        <div><p class="font-mono text-2xl font-extrabold">{{ $coverage === null ? '—' : $coverage.'%' }}</p><p class="text-[11.5px] text-white/55">{{ __('employees.courses.stat_coverage') }}</p></div>
                        @if ($stats['expiring'] > 0)
                            <div><p class="font-mono text-2xl font-extrabold text-amber">{{ $stats['expiring'] }}</p><p class="text-[11.5px] text-white/55">{{ __('employees.standing.expiring') }}</p></div>
                        @endif
                    </div>
                </div>

                <aside class="overflow-hidden rounded-2xl bg-white text-ink shadow-2xl lg:self-start">
                    <div class="relative grid aspect-video place-items-center overflow-hidden bg-linear-to-br {{ $course->coverClasses() }}">
                        <span class="absolute -top-10 -end-10 size-36 rounded-full bg-white/10"></span>
                        <span class="absolute -bottom-12 -start-8 size-32 rounded-full bg-white/10"></span>
                        <i class="fa-solid {{ $course->coverIcon() }} relative text-7xl text-white/90 drop-shadow-lg"></i>
                    </div>
                    <div class="space-y-3 p-4">
                        @if ($coverage !== null)
                            <div>
                                <div class="flex justify-between text-[12px] font-bold text-ink/60">
                                    <span>{{ __('employees.courses.coverage', ['covered' => $stats['covered'], 'required' => $stats['required']]) }}</span>
                                    <span class="font-mono">{{ $coverage }}%</span>
                                </div>
                                <div class="mt-1 h-2 overflow-hidden rounded-full bg-canvas">
                                    <div @class(['h-full rounded-full', 'bg-emerald' => $coverage >= 90, 'bg-amber' => $coverage >= 60 && $coverage < 90, 'bg-rose' => $coverage < 60]) style="width: {{ $coverage }}%"></div>
                                </div>
                            </div>
                        @endif
                        @if ($canManage)
                            <a href="{{ route('portal.employees.session.create', ['course' => $course->id]) }}" class="btn-primary w-full justify-center py-2.5 text-sm font-extrabold"><i class="fa-solid fa-chalkboard-user"></i> {{ __('employees.courses.record_session') }}</a>
                        @endif
                        <a href="{{ route('portal.employees.matrix') }}" class="btn-ghost w-full justify-center py-2 text-xs font-bold"><i class="fa-solid fa-table-cells"></i> {{ __('employees.actions.matrix') }}</a>
                    </div>
                </aside>
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                @if ($course->topicList() !== [])
                    <section class="card p-5">
                        <h2 class="mb-3 font-extrabold">{{ __('employees.courses.learn') }}</h2>
                        <ul class="grid gap-x-6 gap-y-2.5 sm:grid-cols-2">
                            @foreach ($course->topicList() as $topic)
                                <li class="flex items-start gap-2 text-[13px]"><i class="fa-solid fa-check mt-1 text-emerald"></i> <span>{{ $topic }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="card p-5">
                    <h2 class="mb-3 flex items-center gap-2 font-extrabold"><i class="fa-solid fa-user-graduate text-emerald"></i> {{ __('employees.courses.holders_title') }} <span class="font-mono text-[12px] text-ink/45">{{ $holders->count() }}</span></h2>
                    @forelse ($holders as $row)
                        @php $employee = $row['summary']->employee; @endphp
                        <a href="{{ route('portal.employees.show', $employee->code) }}" class="flex items-center gap-3 border-t border-black/5 py-2.5 first-of-type:border-t-0 hover:bg-canvas/60 rounded-lg px-2 -mx-2">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full font-extrabold {{ $avatarTones[$employee->id % count($avatarTones)] }}">{{ mb_substr($employee->name, 0, 1) }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-bold text-[13px]">{{ $employee->name }}</span>
                                <span class="block truncate text-[11.5px] text-ink/55">{{ $employee->job_title }} · {{ $employee->branch->name }}</span>
                            </span>
                            <span class="hidden text-end text-[11.5px] text-ink/55 sm:block">
                                {{ __('employees.courses.last_trained') }}<br><span class="font-mono" dir="ltr">{{ $row['training']->trained_on->toDateString() }}</span>
                            </span>
                            <span class="pill {{ $row['standing']->tone() }}"><i class="fa-solid {{ $row['standing']->icon() }}"></i>
                                {{ $row['training']->expires_on?->toDateString() ?? __('employees.fields.validity_none') }}</span>
                        </a>
                    @empty
                        <p class="text-[13px] text-ink/55">{{ __('employees.courses.empty_holders') }}</p>
                    @endforelse
                </section>
            </div>

            <div class="space-y-5">
                <section class="card p-5">
                    <h2 class="mb-3 flex items-center gap-2 font-extrabold"><i class="fa-solid fa-circle-exclamation text-rose"></i> {{ __('employees.courses.missing_title') }} <span class="font-mono text-[12px] text-ink/45">{{ $missing->count() }}</span></h2>
                    @forelse ($missing as $row)
                        @php $employee = $row['summary']->employee; @endphp
                        <a href="{{ route('portal.employees.show', $employee->code) }}" class="flex items-center gap-2.5 rounded-lg px-2 py-2 -mx-2 hover:bg-canvas/60">
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-rose-soft text-[12px] font-extrabold text-rose-deep">{{ mb_substr($employee->name, 0, 1) }}</span>
                            <span class="min-w-0 flex-1 truncate text-[12.5px] font-bold">{{ $employee->name }}</span>
                            <span class="text-[11px] text-ink/50">{{ $employee->branch->name }}</span>
                        </a>
                    @empty
                        <p class="text-[12.5px] text-emerald-deep"><i class="fa-solid fa-circle-check"></i> {{ __('employees.courses.empty_missing') }}</p>
                    @endforelse
                </section>

                @if ($expired->isNotEmpty())
                    <section class="card p-5">
                        <h2 class="mb-3 flex items-center gap-2 font-extrabold"><i class="fa-solid fa-circle-xmark text-rose"></i> {{ __('employees.courses.expired_title') }} <span class="font-mono text-[12px] text-ink/45">{{ $expired->count() }}</span></h2>
                        @foreach ($expired as $row)
                            @php $employee = $row['summary']->employee; @endphp
                            <a href="{{ route('portal.employees.show', $employee->code) }}" class="flex items-center gap-2.5 rounded-lg px-2 py-2 -mx-2 hover:bg-canvas/60">
                                <span class="min-w-0 flex-1 truncate text-[12.5px] font-bold">{{ $employee->name }}</span>
                                <span class="pill {{ EmployeeStanding::Expired->tone() }} font-mono" dir="ltr">{{ $row['training']->expires_on?->toDateString() }}</span>
                            </a>
                        @endforeach
                    </section>
                @endif

                <section class="card p-5">
                    <h2 class="mb-2 font-extrabold">{{ __('employees.courses.for_whom') }}</h2>
                    <p class="text-[13px] text-ink/70"><i class="fa-solid fa-user-check text-teal"></i> {{ $course->audience->label() }}</p>
                </section>
            </div>
        </div>
    </div>
</x-layouts.portal>
