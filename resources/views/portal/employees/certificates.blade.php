@php
    use App\Enums\EmployeeStanding;

    $headers = [
        'valid' => 'from-emerald to-emerald-deep',
        'expiring' => 'from-amber to-amber-deep',
        'expired' => 'from-rose to-rose-deep',
        'missing' => 'from-ink-soft to-ink',
    ];
    $avatarTones = ['bg-teal-soft text-teal-deep', 'bg-brand-soft text-brand-deep', 'bg-emerald-soft text-emerald-deep', 'bg-amber-soft text-amber-deep', 'bg-rose-soft text-rose-deep'];
@endphp

{{-- «الشهادات الصحية»: one ID-card style card per active employee in view with the health certificate
     that counts (or none); standing chips filter, search by name / code / number. --}}
<x-layouts.portal :title="__('employees.certificates.title')">
    <div class="space-y-5" x-data="{ filter: 'all', ...listSearch() }">
        <section class="card p-5">
            @include('portal.employees.partials.header', ['heading' => __('employees.certificates.title'), 'intro' => __('employees.certificates.intro'), 'active' => 'certificates'])
        </section>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([EmployeeStanding::Valid, EmployeeStanding::Expiring, EmployeeStanding::Expired, EmployeeStanding::Missing] as $standing)
                <button type="button" class="flex items-center gap-3 rounded-2xl bg-white p-4 text-start shadow-card ring-1 transition hover:-translate-y-0.5"
                        :class="filter === @js($standing->value) ? 'ring-2 ring-ink' : 'ring-black/5'"
                        @click="filter = filter === @js($standing->value) ? 'all' : @js($standing->value)">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-linear-to-br {{ $headers[$standing->value] }} text-white"><i class="fa-solid {{ $standing->icon() }} text-lg"></i></span>
                    <span>
                        <span class="block font-mono text-2xl font-extrabold leading-none">{{ $counts[$standing->value] }}</span>
                        <span class="mt-1 block text-[12px] font-bold text-ink/60">{{ $standing->label() }}</span>
                    </span>
                </button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="rounded-full border px-4 py-1.5 text-[12.5px] font-bold transition"
                        :class="filter === 'all' ? 'border-ink bg-ink text-white' : 'border-black/10 bg-white text-ink/70 hover:border-ink/40'" @click="filter = 'all'">
                    {{ __('employees.certificates.filter_all') }} <span class="font-mono">{{ $rows->count() }}</span>
                </button>
                <span class="text-[11.5px] text-ink/50"><i class="fa-regular fa-bell"></i> {{ __('employees.certificates.window', ['days' => $alertDays]) }}</span>
            </div>
            <x-search-input class="w-full bg-white! sm:w-72" :placeholder="__('employees.certificates.search')" />
        </div>

        @if ($rows->isEmpty())
            <div class="card p-8 text-center text-[13px] text-ink/55">{{ __('employees.empty.list') }}</div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($rows as $row)
                    @php
                        $employee = $row->employee;
                        $certificate = $row->certificate;
                        $standing = $row->certificateStanding;
                        $daysLeft = $certificate ? (int) today()->diffInDays($certificate->expires_on, false) : null;
                        $remaining = null;

                        if ($certificate?->issued_on !== null) {
                            $total = max(1, (int) $certificate->issued_on->diffInDays($certificate->expires_on));
                            $remaining = (int) max(0, min(100, round(max(0, $daysLeft) * 100 / $total)));
                        }
                    @endphp
                    <article class="group relative flex flex-col overflow-hidden rounded-2xl bg-white shadow-card ring-1 ring-black/5 transition duration-200 hover:-translate-y-1 hover:shadow-xl"
                             data-search="{{ $employee->code }} {{ $employee->name }} {{ $employee->job_title }} {{ $certificate?->number }} {{ $employee->branch->name }}"
                             x-show="filter === 'all' || filter === @js($standing->value)">
                        <header class="relative overflow-hidden bg-linear-to-br {{ $headers[$standing->value] }} px-4 py-3 text-white">
                            <span class="absolute -top-8 -end-6 size-24 rounded-full bg-white/10"></span>
                            <span class="absolute -bottom-10 end-16 size-20 rounded-full bg-white/10"></span>
                            <div class="relative flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="grid size-8 place-items-center rounded-lg bg-white/15"><i class="fa-solid fa-id-card"></i></span>
                                    <div>
                                        <p class="text-[13px] font-extrabold leading-tight">{{ __('employees.certificates.card_title') }}</p>
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-white/70" dir="ltr">{{ __('employees.certificates.card_subtitle') }}</p>
                                    </div>
                                </div>
                                <span class="rounded-full bg-white/20 px-2.5 py-0.5 text-[11px] font-extrabold backdrop-blur-sm"><i class="fa-solid {{ $standing->icon() }}"></i> {{ $standing->label() }}</span>
                            </div>
                        </header>

                        <div class="flex items-center gap-3 px-4 pt-4">
                            <span class="grid size-14 shrink-0 place-items-center rounded-xl text-xl font-extrabold {{ $avatarTones[$employee->id % count($avatarTones)] }}">{{ mb_substr($employee->name, 0, 1) }}</span>
                            <div class="min-w-0">
                                <h3 class="truncate font-extrabold">{{ $employee->name }}</h3>
                                <p class="truncate text-[12px] text-ink/60">{{ $employee->job_title ?: $employee->category->label() }}</p>
                                <p class="truncate text-[11px] text-ink/45"><span class="font-mono" dir="ltr">{{ $employee->code }}</span> · {{ $employee->branch->name }}@if ($employee->nationality) · {{ $employee->nationality }}@endif</p>
                            </div>
                        </div>

                        @if ($certificate !== null)
                            <dl class="mx-4 mt-3 grid grid-cols-2 gap-x-3 gap-y-2 rounded-xl bg-canvas/70 p-3 text-[11.5px]">
                                <div class="col-span-2">
                                    <dt class="text-ink/50">{{ __('employees.fields.certificate_number') }}</dt>
                                    <dd class="font-mono text-[13px] font-extrabold tracking-wider" dir="ltr">{{ $certificate->number }}</dd>
                                </div>
                                <div>
                                    <dt class="text-ink/50">{{ __('employees.fields.issued_on') }}</dt>
                                    <dd class="font-mono font-bold" dir="ltr">{{ $certificate->issued_on?->toDateString() ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-ink/50">{{ __('employees.fields.expires_on') }}</dt>
                                    <dd class="font-mono font-bold" dir="ltr">{{ $certificate->expires_on->toDateString() }}</dd>
                                </div>
                                @if ($certificate->issuer)
                                    <div class="col-span-2">
                                        <dt class="text-ink/50">{{ __('employees.fields.issuer') }}</dt>
                                        <dd class="truncate font-bold">{{ $certificate->issuer }}</dd>
                                    </div>
                                @endif
                            </dl>
                            <div class="px-4 pt-3">
                                <div class="flex items-center justify-between text-[11.5px] font-extrabold">
                                    <span @class(['text-emerald-deep' => $standing === EmployeeStanding::Valid, 'text-amber-deep' => $standing === EmployeeStanding::Expiring, 'text-rose-deep' => $standing === EmployeeStanding::Expired])>
                                        @if ($daysLeft > 0)
                                            {{ __('employees.certificates.days_left', ['days' => $daysLeft]) }}
                                        @elseif ($daysLeft === 0)
                                            {{ __('employees.certificates.expires_today') }}
                                        @else
                                            {{ __('employees.certificates.expired_ago', ['days' => abs($daysLeft)]) }}
                                        @endif
                                    </span>
                                    @if ($employee->certificates->count() > 1)
                                        <span class="text-ink/45">{{ __('employees.certificates.renewals', ['count' => $employee->certificates->count() - 1]) }}</span>
                                    @endif
                                </div>
                                @if ($remaining !== null)
                                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-canvas">
                                        <div @class(['h-full rounded-full', 'bg-emerald' => $standing === EmployeeStanding::Valid, 'bg-amber' => $standing === EmployeeStanding::Expiring, 'bg-rose' => $standing === EmployeeStanding::Expired]) style="width: {{ $remaining }}%"></div>
                                    </div>
                                @endif
                            </div>
                        @else
                            <div class="mx-4 mt-3 grid flex-1 place-items-center rounded-xl border-2 border-dashed border-black/10 p-4 text-center">
                                <div>
                                    <i class="fa-solid fa-id-card text-2xl text-ink/25"></i>
                                    <p class="mt-1 text-[12.5px] font-extrabold text-ink/60">{{ __('employees.certificates.none') }}</p>
                                    <p class="text-[11.5px] text-ink/45">{{ __('employees.certificates.none_hint') }}</p>
                                </div>
                            </div>
                        @endif

                        <div class="mt-auto flex items-center justify-between gap-2 px-4 pb-4 pt-3">
                            @if ($row->foodBlocked())
                                <span class="pill bg-rose-soft text-rose-deep" title="{{ __('employees.flag.food_blocked_hint') }}"><i class="fa-solid fa-ban"></i> {{ __('employees.flag.food_blocked') }}</span>
                            @else
                                <span></span>
                            @endif
                            <a href="{{ route('portal.employees.show', $employee->code) }}" class="text-[12px] font-extrabold text-brand-deep after:absolute after:inset-0">
                                @if ($canManage && $branch?->id === $employee->branch_id && $standing !== EmployeeStanding::Valid)
                                    {{ $certificate ? __('employees.certificates.renew') : __('employees.certificates.add') }}
                                @else
                                    {{ __('employees.certificates.open') }}
                                @endif
                                <i class="fa-solid fa-arrow-left ltr:rotate-180"></i>
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>
            <x-search-empty />
        @endif
    </div>
</x-layouts.portal>
