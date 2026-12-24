@php use App\Models\Violation; @endphp

{{-- One violation: details, photos / video, and the manager's corrective action (form while open). --}}
<x-layouts.portal :title="$violation->code">
    <a href="{{ route('portal.violations.index') }}" class="inline-flex items-center gap-1.5 text-[12.5px] font-bold text-ink/60 hover:text-ink">
        <i class="fa-solid fa-arrow-right ltr:rotate-180"></i> {{ __('violations.back') }}
    </a>

    <section class="card p-5 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <span @class(['grid size-11 shrink-0 place-items-center rounded-xl', 'bg-rose-soft text-rose' => $violation->isOpen(), 'bg-emerald-soft text-emerald-deep' => ! $violation->isOpen()])>
                    <i @class(['fa-solid text-lg', 'fa-triangle-exclamation' => $violation->isOpen(), 'fa-circle-check' => ! $violation->isOpen()])></i>
                </span>
                <div>
                    <p class="font-mono text-[12px] font-bold text-ink/50" dir="ltr">{{ $violation->code }}</p>
                    <h1 class="font-extrabold text-lg">{{ __('violations.title') }} · {{ $violation->branch->name }}</h1>
                </div>
            </div>
            <span @class(['pill', 'bg-rose-soft text-rose-deep' => $violation->isOpen(), 'bg-emerald-soft text-emerald-deep' => ! $violation->isOpen()])>{{ $violation->status->label() }}</span>
        </div>

        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                'violator_number' => ['fa-id-badge', $violation->violator_number],
                'occurred_at' => ['fa-clock', $violation->occurred_at->format('Y-m-d H:i')],
                'location' => ['fa-location-dot', $violation->location],
                'reported_by' => ['fa-user-pen', ($violation->reporter?->name ?? '—').' · '.$violation->created_at->format('Y-m-d H:i')],
            ] as $key => [$icon, $value])
                <div class="rounded-xl bg-canvas px-4 py-3">
                    <dt class="text-[11px] font-bold text-ink/55"><i class="fa-solid {{ $icon }}"></i> {{ $key === 'reported_by' ? __('violations.reported_by') : __('violations.fields.'.$key) }}</dt>
                    <dd class="mt-1 font-bold text-ink break-words" @if ($key === 'occurred_at') dir="ltr" @endif>{{ $value }}</dd>
                </div>
            @endforeach
        </dl>

        <div>
            <h2 class="text-[12px] font-extrabold text-ink/55">{{ __('violations.fields.description') }}</h2>
            <p class="mt-1 whitespace-pre-line leading-relaxed">{{ $violation->description }}</p>
        </div>

        <div>
            <h2 class="text-[12px] font-extrabold text-ink/55">{{ __('violations.fields.media') }}</h2>
            @if (empty($violation->media))
                <p class="mt-1 text-[12.5px] text-ink/50">{{ __('violations.no_media') }}</p>
            @else
                <div class="mt-2 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
                    @foreach ($violation->media as $index => $file)
                        @php
                            $url = route('portal.violations.media', [$violation, $index]);
                        @endphp
                        @if (Violation::isVideo($file))
                            <video src="{{ $url }}" controls preload="metadata" class="aspect-video w-full rounded-xl bg-ink"></video>
                        @else
                            <a href="{{ $url }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-xl bg-ink/5">
                                <img src="{{ $url }}" alt="{{ $file['name'] }}" loading="lazy" class="aspect-video w-full object-cover transition hover:scale-105">
                            </a>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>

        @if ($violation->immediate_action)
            <div class="rounded-xl border border-amber/30 bg-amber-soft/60 px-4 py-3">
                <h2 class="text-[12px] font-extrabold text-amber-deep"><i class="fa-solid fa-bolt"></i> {{ __('violations.fields.immediate_action') }}</h2>
                <p class="mt-1 whitespace-pre-line">{{ $violation->immediate_action }}</p>
            </div>
        @endif
    </section>

    <section class="card p-5">
        @if (! $violation->isOpen())
            <h2 class="font-extrabold text-emerald-deep"><i class="fa-solid fa-circle-check"></i> {{ __('violations.fields.corrective_action') }}</h2>
            <p class="mt-2 whitespace-pre-line leading-relaxed">{{ $violation->corrective_action }}</p>
            <p class="mt-2 text-[12px] text-ink/55">{{ __('violations.resolved_by', ['name' => $violation->resolver?->name ?? '—', 'date' => $violation->resolved_at?->format('Y-m-d H:i')]) }}</p>
        @elseif ($canManage)
            <form method="POST" action="{{ route('portal.violations.resolve', $violation) }}" class="space-y-3" onsubmit="return confirm(@js(__('violations.resolve_confirm')))">
                @csrf
                @method('PUT')
                <div>
                    <h2 class="font-extrabold"><i class="fa-solid fa-screwdriver-wrench text-brand-deep"></i> {{ __('violations.resolve_title') }}</h2>
                    <p class="text-[12.5px] text-ink/60 mt-0.5">{{ __('violations.resolve_intro') }}</p>
                </div>
                <label class="block">
                    <span class="lbl">{{ __('violations.fields.corrective_action') }} <span class="text-rose-deep">*</span></span>
                    <textarea name="corrective_action" rows="4" maxlength="5000" required class="fld" placeholder="{{ __('violations.hints.corrective_action') }}">{{ old('corrective_action') }}</textarea>
                    @error('corrective_action')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary px-4 py-2 text-xs font-bold"><i class="fa-solid fa-lock"></i> {{ __('violations.resolve') }}</button>
                </div>
            </form>
        @else
            <p class="font-bold text-rose-deep"><i class="fa-solid fa-hourglass-half"></i> {{ __('violations.awaiting') }}</p>
        @endif
    </section>
</x-layouts.portal>
