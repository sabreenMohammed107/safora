@php
    use App\Enums\HaccpModule;
    use App\Services\Forms\FormText;

    $activeFilter = $filters['filter'] ?? 'all';
    $sectionLabel = $sections->firstWhere('key', $section)['label'];
@endphp

<x-layouts.portal :title="$forms->title($module, $item).' — '.$sectionLabel">
    <div>
        <a href="{{ route('portal.haccp.index', $module) }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ $module->label() }}</a>
    </div>

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <p class="font-mono text-[11px] text-ink/50">{{ $forms->code($module, $item) }} · {{ $branch->name }}</p>
            <h1 class="text-2xl font-extrabold">{{ $forms->title($module, $item) }}</h1>
            @if ($limit)
                <p class="text-[12.5px] text-ink/70 mt-1">
                    <b>{{ __('library.limits.fields.limit') }}:</b> <span dir="ltr" class="font-mono">{{ $limit->expression() }}</span> · {{ $limit->parameter }}
                    @if ($limit->isAutoChecked())<span class="text-ink/50">— {{ __('modules.auto_check') }}</span>@endif
                </p>
            @endif
        </div>
        @can('records.create')
            @if ($flowSteps === null)
            <a href="{{ route('portal.haccp.records.create', [$module, $item, $section]) }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('prp.workspace.add') }}</a>
            @endif
        @endcan
    </div>

    {{-- Sections of the item --}}
    <nav class="card p-2 flex gap-1 overflow-x-auto" aria-label="{{ __('modules.sections_label') }}">
        @foreach ($sections as $tab)
            <a href="{{ route('portal.haccp.show', [$module, $item, $tab['key']]) }}" @if ($tab['key'] === $section) aria-current="page" @endif
               @class(['px-3 py-1.5 rounded-lg text-[12px] font-bold whitespace-nowrap inline-flex items-center gap-1.5', 'bg-ink text-white' => $tab['key'] === $section, 'hover:bg-canvas text-ink/70' => $tab['key'] !== $section])>
                <i class="fa-solid {{ $tab['icon'] }} text-[11px] opacity-70"></i> {{ $tab['label'] }}
                <span class="font-mono text-[10px] opacity-60">{{ $sectionCounts[$tab['key']] ?? 0 }}</span>
            </a>
        @endforeach
    </nav>

    @if ($flowSteps !== null)
        @include('portal.haccp.partials.flow-diagram', ['steps' => $flowSteps])
    @else
    <section class="card">
        <form method="GET" class="p-3 border-b border-black/5 flex flex-wrap items-center gap-2">
            <h2 class="font-extrabold px-2">{{ $sectionLabel }}</h2>
            @if ($module === HaccpModule::Plan && $section === 'flow')
                <a href="{{ route('portal.haccp.show', [$module, $item, $section]) }}" class="btn-ghost text-[12px]"><i class="fa-solid fa-diagram-project"></i> {{ __('modules.flow_diagram.diagram_view') }}</a>
            @endif
            <div class="inline-flex p-1 rounded-xl bg-canvas" role="tablist" aria-label="{{ __('prp.workspace.records') }}">
                @foreach (['all', 'incomplete', 'open'] as $filter)
                    <a href="{{ route('portal.haccp.show', [$module, $item, $section, 'filter' => $filter, 'q' => $filters['q'] ?? null]) }}" role="tab" aria-selected="{{ $activeFilter === $filter ? 'true' : 'false' }}"
                       @class(['px-3 py-1.5 rounded-lg text-[12px] font-bold', 'bg-white shadow-sm' => $activeFilter === $filter, 'text-ink/60' => $activeFilter !== $filter])>{{ __('modules.filters.'.$filter) }}</a>
                @endforeach
            </div>
            <input type="hidden" name="filter" value="{{ $activeFilter }}">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('common.search') }}" class="fld mt-0! w-56 ms-auto" aria-label="{{ __('common.search') }}">
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-[12.5px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-3 py-2 text-start">#</th>
                    @foreach ($fields as $field)
                        <th class="px-3 py-2 text-start whitespace-nowrap">{{ FormText::in($field['label']) }}</th>
                    @endforeach
                    <th class="px-3 py-2 text-start">{{ __('library.common.status') }}</th>
                    <th class="px-3 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr @class(['border-t border-black/5 align-top', 'bg-rose-soft/30' => $record->open_nc])>
                            <td class="px-3 py-2 font-mono text-[11px] text-ink/50">{{ $records->firstItem() + $loop->index }}</td>
                            @foreach ($fields as $field)
                                <td @class(['px-3 py-2 min-w-24', 'whitespace-nowrap font-mono text-[11.5px]' => in_array($field['type'], ['date', 'time', 'datetime'], true)])>@include('portal.prp.partials.cell', ['field' => $field, 'value' => $record->data[$field['key']] ?? null])</td>
                            @endforeach
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $record->status === 'submitted', 'bg-amber-soft text-amber-deep' => $record->status !== 'submitted'])>{{ __('prp.workspace.status.'.$record->status) }}</span>
                                @if ($record->open_nc)<span class="block mt-1 pill bg-rose-soft text-rose-deep">{{ __('prp.workspace.open_nc') }}</span>@endif
                            </td>
                            <td class="px-3 py-2 text-end whitespace-nowrap">
                                @can('records.edit')
                                    <a href="{{ route('portal.haccp.records.edit', [$module, $item, $section, $record]) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                                @endcan
                                @can('records.delete')
                                    <form method="POST" action="{{ route('portal.haccp.records.destroy', [$module, $item, $section, $record]) }}" class="inline" onsubmit="return confirm(@js(__('prp.record.delete_confirm')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-ghost px-2.5! text-rose-deep!" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}"><i class="fa-regular fa-trash-can"></i></button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($fields) + 3 }}" class="px-4 py-10 text-center text-ink/55">{{ __('prp.workspace.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($records->hasPages())<div class="px-4 py-3 border-t border-black/5">{{ $records->links() }}</div>@endif
    </section>
    @endif
</x-layouts.portal>
