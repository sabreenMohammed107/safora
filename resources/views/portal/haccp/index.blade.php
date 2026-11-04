@php
    use App\Enums\HaccpModule;

    $canLink = $branch && auth('client')->user()->can('products.manage');
@endphp

<x-layouts.portal :title="$module->label()">
    <div>
        <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">HACCP · {{ strtoupper($module->value) }}</p>
        <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid {{ $module->icon() }} text-brand-deep"></i> {{ $module->label() }}</h1>
        <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('modules.'.$module->value.'.intro') }}</p>
    </div>

    @if (! $branch)
        <p class="card px-5 py-3 text-[12.5px] text-amber-deep bg-amber-soft/40"><i class="fa-solid fa-circle-info"></i> {{ __('modules.choose_branch') }}</p>
    @elseif ($productSectors === [])
        <p class="card px-5 py-3 text-[12.5px] text-ink/70"><i class="fa-solid fa-circle-info text-teal-deep"></i> {{ __('modules.no_products') }}
            <a href="{{ route('portal.products.index') }}" class="font-bold text-teal-deep hover:underline">{{ __('portal.nav.products') }}</a></p>
    @endif

    <form method="GET" class="card p-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('common.search') }}" class="fld mt-0! flex-1 min-w-48" aria-label="{{ __('common.search') }}">
        <select name="sector" class="fld mt-0! w-56" aria-label="{{ __('library.limits.fields.sector') }}" onchange="this.form.submit()">
            <option value="">{{ __('library.limits.all_sectors') }}</option>
            @foreach ($sectors as $sector)
                <option value="{{ $sector->key }}" @selected(($filters['sector'] ?? '') === $sector->key)>{{ $sector->name }}</option>
            @endforeach
        </select>
        @if ($branch)
            <label class="inline-flex items-center gap-2 text-[12.5px] font-bold px-2">
                <input type="checkbox" name="linked" value="1" @checked($filters['linked'] ?? false) onchange="this.form.submit()" class="accent-teal-deep"> {{ __('modules.only_linked') }}
            </label>
        @endif
        <button type="submit" class="btn-dark">{{ __('common.search') }}</button>
    </form>

    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
        @forelse ($items as $item)
            @php
                $linked = in_array($item->getKey(), $linkedIds, true);
                $matches = array_intersect($module->sectorsOf($item), $productSectors) !== [];
            @endphp
            <article @class(['card p-4 flex flex-col gap-2', 'ring-2 ring-teal/40' => $linked])>
                <div class="flex items-start gap-2">
                    <span class="font-mono text-[11px] text-ink/55">{{ $forms->code($module, $item) }}</span>
                    @if ($module === HaccpModule::ControlPoint)
                        <span @class(['pill', 'bg-rose-soft text-rose-deep' => $item->control_class->value === 'CCP', 'bg-amber-soft text-amber-deep' => $item->control_class->value !== 'CCP'])>{{ $item->control_class->value }}</span>
                    @endif
                    <span class="ms-auto flex flex-wrap gap-1 justify-end">
                        @if ($linked)<span class="pill bg-teal-soft text-teal-deep"><i class="fa-solid fa-link"></i> {{ __('modules.linked') }}</span>@endif
                        @if ($matches && ! $linked)<span class="pill bg-canvas text-ink/65">{{ __('modules.matches_products') }}</span>@endif
                    </span>
                </div>
                <h2 class="font-extrabold leading-snug">{{ $forms->title($module, $item) }}</h2>
                <p class="text-[12px] text-ink/60">
                    @switch($module)
                        @case(HaccpModule::Plan)
                            {{ __('library.plans.counts', ['flow' => count($item->flow), 'hazards' => count($item->hazards), 'ccps' => count($item->ccps), 'oprps' => count($item->oprps)]) }}
                            @break
                        @case(HaccpModule::ControlPoint)
                            <span dir="ltr" class="font-mono">{{ $item->criticalLimit->expression() }}</span> · {{ $item->criticalLimit->parameter }}
                            @break
                        @case(HaccpModule::CriticalLimit)
                            <span dir="ltr" class="font-mono">{{ $item->expression() }}</span> · {{ $item->parameter }} · {{ $item->control_class }}
                            @break
                        @case(HaccpModule::Trace)
                            {{ $item->category }}
                            @break
                    @endswitch
                </p>
                <p class="text-[11px] text-ink/50">{{ collect($module->sectorsOf($item))->map(fn ($key) => $sectorNames[$key] ?? $key)->implode(' · ') }}</p>

                <div class="mt-auto pt-2 flex flex-wrap items-center gap-2 border-t border-black/5">
                    @if ($branch)
                        @if ($linked)
                            <span class="text-[11.5px] text-ink/55 font-mono">{{ trans_choice('modules.records', $recordCounts[$item->getKey()] ?? 0, ['count' => $recordCounts[$item->getKey()] ?? 0]) }}</span>
                            @can('records.view')
                                <a href="{{ route('portal.haccp.show', [$module, $item]) }}" class="btn-primary ms-auto">{{ __('prp.open') }}</a>
                            @endcan
                            @if ($canLink)
                                <form method="POST" action="{{ route('portal.haccp.unlink', [$module, $item]) }}" onsubmit="return confirm(@js(__('modules.unlink_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-ghost px-2.5!" title="{{ __('modules.unlink') }}" aria-label="{{ __('modules.unlink') }}"><i class="fa-solid fa-link-slash"></i></button>
                                </form>
                            @endif
                        @elseif ($canLink)
                            <form method="POST" action="{{ route('portal.haccp.link', [$module, $item]) }}" class="ms-auto">
                                @csrf
                                <button type="submit" class="btn-dark"><i class="fa-solid fa-link"></i> {{ __('modules.link', ['branch' => $branch->name]) }}</button>
                            </form>
                        @else
                            <span class="text-[11.5px] text-ink/50">{{ __('modules.not_linked_short') }}</span>
                        @endif
                    @else
                        <span class="text-[11.5px] text-ink/55">{{ trans_choice('modules.linked_branches', $branchLinks[$item->getKey()] ?? 0, ['count' => $branchLinks[$item->getKey()] ?? 0]) }}</span>
                    @endif
                </div>
            </article>
        @empty
            <p class="card p-10 text-center text-ink/55 md:col-span-2 xl:col-span-3">{{ __('modules.empty') }}</p>
        @endforelse
    </div>
</x-layouts.portal>
