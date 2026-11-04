@php
    use App\Enums\FormLayout;
    use App\Models\HaccpFormHeader;
    use App\Services\Forms\FormText;

    $config = $form->config;
    $activeFilter = $filters['filter'] ?? 'all';
@endphp

<x-layouts.portal :title="$form->code.' — '.$form->title">
    <div>
        <a href="{{ route('portal.prp.show', $form->program) }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ $form->program->code }} · {{ $form->program->name }}</a>
    </div>

    {{-- Forms of the same program --}}
    <nav class="card p-2 flex gap-1 overflow-x-auto" aria-label="{{ __('prp.program.forms') }}">
        @foreach ($siblings as $sibling)
            <a href="{{ route('portal.prp.forms.show', $sibling) }}" @if ($sibling->is($form)) aria-current="page" @endif
               @class(['px-3 py-1.5 rounded-lg text-[12px] font-bold whitespace-nowrap', 'bg-ink text-white' => $sibling->is($form), 'hover:bg-canvas text-ink/70' => ! $sibling->is($form)])>
                <span class="font-mono text-[10px] opacity-60">{{ substr($sibling->code, -3) }}</span> {{ $sibling->title }}
            </a>
        @endforeach
    </nav>

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <p class="font-mono text-[11px] text-ink/50">{{ $form->code }} @if ($form->eib_code)· EIB {{ $form->eib_code }}@endif · {{ $branch->name }}</p>
            <h1 class="text-2xl font-extrabold">{{ $form->title }}</h1>
            @if (filled($config['acceptance']['ar'] ?? null))
                <p class="text-[12.5px] text-ink/70 mt-1 max-w-3xl"><b>{{ __('forms.print.acceptance') }}:</b> {{ FormText::in($config['acceptance']) }}</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('portal.prp.forms.print', $form) }}" target="_blank" rel="noopener" class="btn-ghost"><i class="fa-solid fa-print"></i> {{ __('prp.workspace.print') }}</a>
            @can('records.create')
                @if ($form->layout_type !== FormLayout::ReferenceTable)
                    <a href="{{ route('portal.prp.records.create', [$form, 'copy' => 1]) }}" class="btn-ghost"><i class="fa-regular fa-copy"></i> {{ __('prp.workspace.copy_last') }}</a>
                @endif
                <a href="{{ route('portal.prp.records.create', $form) }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('prp.workspace.add') }}</a>
            @endcan
        </div>
    </div>

    {{-- Branch form header --}}
    <details class="card group" @if ($errors->has('header.*')) open @endif>
        <summary class="px-5 py-3 flex items-center gap-2 cursor-pointer font-extrabold">
            <i class="fa-solid fa-heading text-brand-deep"></i> {{ __('prp.workspace.header') }}
            <span class="text-[11.5px] font-normal text-ink/55">— {{ __('prp.workspace.header_hint') }}</span>
            <i class="fa-solid fa-chevron-down ms-auto text-xs text-ink/40 group-open:rotate-180 transition"></i>
        </summary>
        <form method="POST" action="{{ route('portal.prp.forms.header', $form) }}" class="px-5 pb-5 grid sm:grid-cols-3 lg:grid-cols-5 gap-3">
            @csrf
            @method('PUT')
            @foreach (HaccpFormHeader::FIELDS as $field)
                <label class="block">
                    <span class="lbl">{{ __('prp.header_fields.'.$field) }}</span>
                    <input name="header[{{ $field }}]" value="{{ old('header.'.$field, $header[$field] ?? '') }}" @cannot('records.edit') disabled @endcannot
                           @if (in_array($field, HaccpFormHeader::DATE_FIELDS, true)) type="date" dir="ltr" @else maxlength="255" @endif class="fld">
                    @error('header.'.$field)<p class="fld-error">{{ $message }}</p>@enderror
                </label>
            @endforeach
            @can('records.edit')
                <div class="sm:col-span-3 lg:col-span-5 flex justify-end"><button type="submit" class="btn-dark"><i class="fa-solid fa-floppy-disk"></i> {{ __('prp.workspace.save_header') }}</button></div>
            @endcan
        </form>
    </details>

    @if ($form->layout_type === FormLayout::TrendReport)
        @if ($trend)
            @include('portal.prp.partials.trend-chart', ['trend' => $trend])
        @else
            <p class="card p-5 text-[12.5px] text-ink/60 text-center"><i class="fa-solid fa-chart-line text-ink/30"></i> {{ __('prp.trend.empty') }}</p>
        @endif
    @endif

    @if ($form->layout_type === FormLayout::ReferenceTable && $seedRows !== [])
        <p class="text-[12px] text-ink/60">{{ __('prp.workspace.not_supported') }}</p>
    @endif

    {{-- Records --}}
    <section class="card">
        <form method="GET" class="p-3 border-b border-black/5 flex flex-wrap items-center gap-2">
            <div class="inline-flex p-1 rounded-xl bg-canvas" role="tablist" aria-label="{{ __('prp.workspace.records') }}">
                @foreach (['all', 'today', 'incomplete', 'nonconforming'] as $filter)
                    <a href="{{ route('portal.prp.forms.show', [$form, 'filter' => $filter, 'q' => $filters['q'] ?? null]) }}" role="tab" aria-selected="{{ $activeFilter === $filter ? 'true' : 'false' }}"
                       @class(['px-3 py-1.5 rounded-lg text-[12px] font-bold', 'bg-white shadow-sm' => $activeFilter === $filter, 'text-ink/60' => $activeFilter !== $filter])>{{ __('prp.workspace.filters.'.$filter) }}</a>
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
                            <td class="px-3 py-2 font-mono text-[11px] text-ink/50">{{ $records->total() - ($records->firstItem() + $loop->index) + 1 }}</td>
                            @foreach ($fields as $field)
                                <td @class(['px-3 py-2 min-w-24', 'whitespace-nowrap font-mono text-[11.5px]' => in_array($field['type'], ['date', 'time'], true)])>@include('portal.prp.partials.cell', ['field' => $field, 'value' => $record->data[$field['key']] ?? null])</td>
                            @endforeach
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $record->status === 'submitted', 'bg-amber-soft text-amber-deep' => $record->status !== 'submitted'])>{{ __('prp.workspace.status.'.$record->status) }}</span>
                                @if ($record->open_nc)<span class="block mt-1 pill bg-rose-soft text-rose-deep">{{ __('prp.workspace.open_nc') }}</span>
                                @elseif ($record->nonconforming)<span class="block mt-1 pill bg-canvas text-ink/60">{{ __('prp.workspace.nc') }}</span>@endif
                                <span class="block text-[10.5px] text-ink/45 mt-1">{{ $record->author?->name }}</span>
                            </td>
                            <td class="px-3 py-2 text-end whitespace-nowrap">
                                @can('records.edit')
                                    <a href="{{ route('portal.prp.records.edit', [$form, $record]) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                                @endcan
                                @can('records.delete')
                                    <form method="POST" action="{{ route('portal.prp.records.destroy', [$form, $record]) }}" class="inline" onsubmit="return confirm(@js(__('prp.record.delete_confirm')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-ghost px-2.5! text-rose-deep!" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}"><i class="fa-regular fa-trash-can"></i></button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        @forelse ($seedRows as $row)
                            <tr class="border-t border-black/5">
                                <td class="px-3 py-2 font-mono text-[11px] text-ink/50">{{ $loop->iteration }}</td>
                                @foreach ($fields as $field)<td class="px-3 py-2">{{ $row[$field['key']] ?? '' }}</td>@endforeach
                                <td></td><td></td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($fields) + 3 }}" class="px-4 py-10 text-center text-ink/55">{{ __('prp.workspace.empty') }}</td></tr>
                        @endforelse
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($records->hasPages())<div class="px-4 py-3 border-t border-black/5">{{ $records->links() }}</div>@endif
    </section>
</x-layouts.portal>
