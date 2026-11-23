{{--
    Read-only flow diagram of a product's HACCP plan, drawn from its stages in order (each stage points at
    the next). A conditional stage is dashed; a stage takes the colour of its highest hazard class.
    Expects $product with stages.hazards loaded.
--}}
@php
    use App\Enums\StageHazardClass;

    $tone = fn ($stage): ?StageHazardClass => collect([StageHazardClass::Ccp, StageHazardClass::Oprp, StageHazardClass::Prp])
        ->first(fn (StageHazardClass $class): bool => $stage->hazards->contains('plan_class', $class));

    $styles = [
        'CCP' => ['border' => 'border-rose/60', 'number' => 'bg-rose'],
        'OPRP' => ['border' => 'border-amber/60', 'number' => 'bg-amber'],
        'PRP' => ['border' => 'border-teal/50', 'number' => 'bg-teal'],
        'none' => ['border' => 'border-transparent', 'number' => 'bg-linear-to-br from-brand to-brand-red'],
    ];
@endphp

<div class="rounded-2xl border border-black/5 px-4 py-8" style="background: radial-gradient(rgb(7 26 42 / 0.09) 1px, transparent 1px) 0 0 / 18px 18px, #f8f9fb;">
    <ol class="mx-auto max-w-md flex flex-col items-center" aria-label="{{ __('reference.stages.flow') }}">
        <li class="flex flex-col items-center">
            <span class="inline-flex items-center gap-2 rounded-full bg-ink text-white px-5 py-2 text-[12.5px] font-extrabold shadow-md">
                <i class="fa-solid fa-play text-[10px] text-brand"></i> {{ __('reference.stages.start') }}
            </span>
        </li>

        @forelse ($product->stages as $stage)
            @php
                $class = $tone($stage);
                $style = $styles[$class?->value ?? 'none'];
                $counts = $stage->hazards->filter(fn ($hazard) => $hazard->plan_class !== null)->countBy(fn ($hazard) => $hazard->plan_class->value);
            @endphp
            <li class="w-full flex flex-col items-center">
                <div class="relative h-10 w-full flex justify-center">
                    <span @class(['absolute inset-y-0 w-0.5', 'bg-linear-to-b from-ink/25 to-brand/60' => ! $stage->is_conditional, 'border-s-2 border-dashed border-ink/30' => $stage->is_conditional])></span>
                    <i class="fa-solid fa-caret-down absolute -bottom-1.5 text-brand text-[14px]"></i>
                </div>
                <a href="#stage-{{ $stage->id }}" @class([
                    'w-full rounded-2xl bg-white border-2 shadow-sm hover:shadow-md transition flex items-center gap-3 p-3',
                    $style['border'],
                    'border-dashed!' => $stage->is_conditional,
                ])>
                    <span class="shrink-0 w-10 h-10 rounded-xl flex items-center justify-center font-mono font-extrabold text-[14px] text-white shadow-inner {{ $style['number'] }}">{{ $stage->sequence }}</span>
                    <span class="flex-1 min-w-0">
                        <span class="block text-[14px] font-extrabold text-ink leading-snug">{{ $stage->name }}</span>
                        <span class="flex flex-wrap gap-1 mt-1">
                            @if ($stage->is_conditional)<span class="pill bg-canvas text-ink/60 text-[10px]">{{ __('reference.stages.conditional') }}</span>@endif
                            @foreach (['CCP', 'OPRP', 'PRP'] as $key)
                                @if ($counts->get($key))
                                    <span class="pill text-[10px] font-extrabold {{ StageHazardClass::from($key)->badgeClasses() }}">{{ $key }} × {{ $counts->get($key) }}</span>
                                @endif
                            @endforeach
                        </span>
                    </span>
                    <span class="shrink-0 font-mono text-[10.5px] text-ink/40" dir="ltr">{{ $stage->code }}</span>
                </a>
            </li>
        @empty
            <li class="w-full flex flex-col items-center">
                <span class="h-8 w-0.5 bg-ink/20"></span>
                <p class="w-full rounded-2xl border-2 border-dashed border-black/10 bg-white/70 px-4 py-6 text-center text-[12.5px] text-ink/50">{{ __('reference.stages.no_stages') }}</p>
            </li>
        @endforelse

        <li class="flex flex-col items-center">
            <span class="h-10 w-0.5 bg-linear-to-b from-brand/60 to-ink/25"></span>
            <span class="inline-flex items-center gap-2 rounded-full bg-emerald text-white px-5 py-2 text-[12.5px] font-extrabold shadow-md">
                <i class="fa-solid fa-flag-checkered text-[11px]"></i> {{ __('reference.stages.end') }}
            </span>
        </li>
    </ol>

    <div class="mt-6 flex flex-wrap justify-center gap-2 text-[11px]">
        <span class="font-bold text-ink/50">{{ __('reference.stages.legend') }}:</span>
        @foreach (StageHazardClass::cases() as $class)
            <span class="pill {{ $class->badgeClasses() }}">{{ $class->label() }}</span>
        @endforeach
        <span class="pill bg-brand-soft text-brand-deep">{{ __('reference.stages.legend_none') }}</span>
        <span class="pill bg-white border border-dashed border-ink/30 text-ink/60">{{ __('reference.stages.conditional') }}</span>
    </div>
</div>
