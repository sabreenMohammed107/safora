{{-- Training course card, catalogue style (portal «الدورات», admin course library): cover (icon + colour,
     code, required badge, hours), title, provider line, description, meta and the coverage bar.
     Expects $course; optional $stats (EmployeeRegister::courseStats row), $href, $popular, $used (records,
     admin), $edit (Alpine payload for an `edit` dialog) and $kinds (filter keys for the portal chips). --}}
@php
    $stats ??= null;
    $required = $course->audience !== \App\Enums\TrainingAudience::Optional;
    $coverage = $stats !== null && $stats['required'] > 0 ? (int) round($stats['covered'] * 100 / $stats['required']) : null;
    $barTone = $coverage === null ? '' : ($coverage >= 90 ? 'bg-emerald' : ($coverage >= 60 ? 'bg-amber' : 'bg-rose'));
@endphp

<article @class(['group relative flex flex-col overflow-hidden rounded-2xl bg-white shadow-card ring-1 ring-black/5 transition duration-200 hover:-translate-y-1 hover:shadow-xl', 'opacity-60' => ! $course->active])
         data-search="{{ $course->code }} {{ $course->getTranslation('name', 'ar', false) }} {{ $course->getTranslation('name', 'en', false) }} {{ $course->audience->label() }}"
         @isset($kinds) x-show="filter === 'all' || @js($kinds).includes(filter)" @endisset>
    <div class="relative aspect-video overflow-hidden bg-linear-to-br {{ $course->coverClasses() }}">
        <span class="absolute -top-10 -end-10 size-36 rounded-full bg-white/10"></span>
        <span class="absolute -bottom-12 -start-8 size-32 rounded-full bg-white/10"></span>
        <span class="absolute top-1/2 start-1/4 size-3 rounded-full bg-white/25"></span>
        <div class="absolute inset-0 grid place-items-center">
            <i class="fa-solid {{ $course->coverIcon() }} text-6xl text-white/90 drop-shadow-lg transition duration-300 group-hover:scale-110 group-hover:-rotate-3"></i>
        </div>
        <span class="absolute top-3 start-3 rounded-md bg-black/25 px-2 py-0.5 font-mono text-[11px] font-bold text-white backdrop-blur-sm" dir="ltr">{{ $course->code }}</span>
        <span @class(['absolute top-3 end-3 rounded-full px-2.5 py-0.5 text-[10.5px] font-extrabold shadow-sm', 'bg-white text-ink' => $required, 'bg-black/25 text-white backdrop-blur-sm' => ! $required])>
            @if ($required)<i class="fa-solid fa-circle-check text-emerald"></i> {{ __('employees.courses.required_badge') }}@else{{ $course->audience->label() }}@endif
        </span>
        @if ($course->hours)
            <span class="absolute bottom-3 start-3 rounded-md bg-white/90 px-2 py-0.5 text-[11px] font-bold text-ink"><i class="fa-regular fa-clock"></i> {{ __('employees.courses.hours', ['count' => $course->hours]) }}</span>
        @endif
        @unless ($course->active)
            <span class="absolute bottom-3 end-3 rounded-md bg-black/40 px-2 py-0.5 text-[11px] font-bold text-white">{{ __('employees.courses.inactive') }}</span>
        @endunless
    </div>

    <div class="flex flex-1 flex-col gap-2 p-4">
        @if ($popular ?? false)
            <span class="pill w-fit bg-amber-soft text-amber-deep"><i class="fa-solid fa-fire"></i> {{ __('employees.courses.popular') }}</span>
        @endif
        <h3 class="font-extrabold text-[15px] leading-snug line-clamp-2">
            @isset($href)
                <a href="{{ $href }}" class="after:absolute after:inset-0 hover:text-brand-deep">{{ $course->name }}</a>
            @else
                {{ $course->name }}
            @endisset
        </h3>
        <p class="text-[11.5px] text-ink/55 -mt-1">
            <i @class(['fa-solid', 'fa-shield-heart text-brand' => $course->isSafora(), 'fa-building text-teal' => ! $course->isSafora()])></i>
            {{ $course->isSafora() ? __('employees.courses.by_safora') : __('employees.courses.by_company') }}
        </p>
        @if (filled($course->description))
            <p class="text-[12px] leading-relaxed text-ink/65 line-clamp-2">{{ $course->description }}</p>
        @endif

        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11.5px] font-bold text-ink/60">
            <span><i class="fa-solid fa-rotate"></i> {{ $course->expires() ? __('employees.courses.validity', ['count' => $course->validity_months]) : __('employees.fields.validity_none') }}</span>
            @if ($required)
                <span><i class="fa-solid fa-user-check"></i> {{ $course->audience->label() }}</span>
            @endif
        </div>

        <div class="mt-auto space-y-2 pt-2">
            @if ($stats !== null)
                @if ($coverage !== null)
                    <div>
                        <div class="flex items-center justify-between text-[11px] font-bold text-ink/60">
                            <span>{{ __('employees.courses.coverage', ['covered' => $stats['covered'], 'required' => $stats['required']]) }}</span>
                            <span class="font-mono">{{ $coverage }}%</span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-canvas"><div class="h-full rounded-full {{ $barTone }}" style="width: {{ $coverage }}%"></div></div>
                    </div>
                @else
                    <p class="text-[11px] font-bold text-ink/45">{{ __('employees.courses.coverage_none') }}</p>
                @endif
            @endif
            <div class="flex items-center justify-between gap-2 border-t border-black/5 pt-2.5">
                <span class="flex items-center gap-1.5 text-[12px] font-extrabold">
                    @if ($stats !== null)
                        <i class="fa-solid fa-user-graduate text-ink/40"></i> {{ __('employees.courses.holders', ['count' => $stats['holders']]) }}
                        @if ($stats['expiring'] > 0)
                            <span class="pill bg-amber-soft text-amber-deep">{{ __('employees.courses.expiring_count', ['count' => $stats['expiring']]) }}</span>
                        @endif
                    @elseif (isset($used))
                        <i class="fa-solid fa-file-lines text-ink/40"></i> {{ __('employees.courses.records', ['count' => $used]) }}
                    @endif
                </span>
                @isset($edit)
                    <button type="button" class="btn-ghost relative z-10 px-2.5 py-1 text-[11px] font-bold" @click="edit = @js($edit)" aria-label="{{ __('employees.admin.edit', ['code' => $course->code]) }}"><i class="fa-solid fa-pen"></i> {{ __('employees.actions.edit') }}</button>
                @elseif (isset($href))
                    <span class="text-[12px] font-extrabold text-brand-deep">{{ __('employees.courses.view') }} <i class="fa-solid fa-arrow-left ltr:rotate-180"></i></span>
                @endisset
            </div>
        </div>
    </div>
</article>
