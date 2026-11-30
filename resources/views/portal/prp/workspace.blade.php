{{-- PRP form workspace (11_ClientCenter.html, ws.formCode): sibling forms, the branch's form header, then the
     records as an Excel-like grid (filters, live search, value bar, pinned columns, inline rows saved with
     Enter). The grid component lives in partials/grid-script. --}}
@php
    use App\Enums\FormLayout;
    use App\Models\HaccpFormHeader;
    use App\Services\Forms\FormText;

    $config = $form->config;
    $user = auth('client')->user();
    $canCreate = $user->can('records.create');
    $canEdit = $user->can('records.edit');
    $canDelete = $user->can('records.delete');
    $gridConfig = [
        'formCode' => $form->code,
        'columns' => $columns,
        'rows' => $rows,
        'seedRows' => $form->layout_type === FormLayout::ReferenceTable ? $seedRows : [],
        'filter' => $filters['filter'] ?? 'all',
        'q' => $filters['q'] ?? '',
        'today' => today()->toDateString(),
        'storeUrl' => route('portal.prp.records.store', $form),
        'canCreate' => $canCreate,
        'canEdit' => $canEdit,
        'canDelete' => $canDelete,
        'i18n' => [
            'saved' => __('prp.grid.saved'),
            'missing' => __('prp.grid.missing'),
            'missingTip' => __('prp.grid.missing_tip'),
            'nonconforming' => __('prp.grid.nonconforming'),
            'unsaved' => __('prp.grid.unsaved'),
            'saving' => __('prp.grid.saving'),
            'error' => __('prp.grid.error'),
            'newRow' => __('prp.grid.new_row'),
            'templateRow' => __('prp.grid.template_row'),
            'copiedLast' => __('prp.grid.copied_last'),
            'fixCells' => __('prp.grid.fix_cells'),
            'sessionExpired' => __('prp.grid.session_expired'),
            'network' => __('prp.grid.network'),
        ],
    ];
    $headerSummary = [
        'facility' => $user->client->company,
        'branch' => $branch->name,
        'owner' => $header['record_owner'] ?? null,
        'state' => $header['approval_status'] ?? null,
    ];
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

    <div class="min-w-0">
        <p class="font-mono text-[11px] text-ink/50">{{ $form->code }} @if ($form->eib_code)· EIB {{ $form->eib_code }}@endif · {{ $branch->name }}</p>
        <h1 class="text-2xl font-extrabold">{{ $form->title }}</h1>
        @if (filled($config['acceptance']['ar'] ?? null))
            <p class="text-[12.5px] text-ink/70 mt-1 max-w-3xl"><b>{{ __('forms.print.acceptance') }}:</b> {{ FormText::in($config['acceptance']) }}</p>
        @endif
    </div>

    {{-- Branch form header: one-line summary, opens to edit (mockup «رأس النموذج»). --}}
    <section class="card" x-data="{ open: {{ $errors->has('header.*') ? 'true' : 'false' }} }">
        <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-controls="form-header-fields"
                class="w-full px-4 py-2.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-start text-[12px]">
            <span class="font-extrabold text-[13px]"><i class="fa-solid fa-heading text-brand-deep text-[11px]"></i> {{ __('prp.grid.head.title') }}</span>
            @foreach ($headerSummary as $key => $value)
                <span class="text-ink/60">{{ __('prp.grid.head.'.$key) }}: <b class="text-ink">{{ $value ?: '—' }}</b></span>
            @endforeach
            <span class="ms-auto text-teal-deep font-bold">
                <span x-text="open ? @js(__('prp.grid.head.hide')) : @js(__($canEdit ? 'prp.grid.head.edit' : 'prp.grid.head.view'))">{{ __($canEdit ? 'prp.grid.head.edit' : 'prp.grid.head.view') }}</span>
                <i class="fa-solid fa-chevron-down text-[9px] transition" :class="open && 'rotate-180'"></i>
            </span>
        </button>
        <form id="form-header-fields" x-show="open" x-cloak method="POST" action="{{ route('portal.prp.forms.header', $form) }}" class="px-4 pb-4 border-t border-black/5">
            @csrf
            @method('PUT')
            <p class="pt-3 text-[11.5px] text-ink/55">{{ __('prp.workspace.header_hint') }}</p>
            <div class="pt-2 grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                @foreach (HaccpFormHeader::FIELDS as $field)
                    <label class="block">
                        <span class="lbl">{{ __('prp.header_fields.'.$field) }}</span>
                        <input name="header[{{ $field }}]" value="{{ old('header.'.$field, $header[$field] ?? '') }}" @disabled(! $canEdit)
                               @if (in_array($field, HaccpFormHeader::DATE_FIELDS, true)) type="date" dir="ltr" @else maxlength="255" @endif class="fld">
                        @error('header.'.$field)<p class="fld-error">{{ $message }}</p>@enderror
                    </label>
                @endforeach
            </div>
            @if ($canEdit)
                <div class="mt-3 flex justify-end"><button type="submit" class="btn-dark"><i class="fa-solid fa-floppy-disk"></i> {{ __('prp.workspace.save_header') }}</button></div>
            @endif
        </form>
    </section>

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

    @include('portal.prp.partials.grid-script')

    {{-- Records grid --}}
    <div x-data="prpGrid(@js($gridConfig))" class="space-y-3">
        {{-- Toolbar: filters, live search, today, add (row / form), copy last, print. --}}
        <div class="card px-3 py-2 flex flex-wrap items-center gap-2">
            <div class="seg" role="tablist" aria-label="{{ __('prp.grid.filters_label') }}">
                @foreach (['all', 'today', 'incomplete', 'nonconforming'] as $filter)
                    <button type="button" role="tab" :aria-selected="(filter === @js($filter)).toString()" @click="filter = @js($filter)">
                        {{ __('prp.workspace.filters.'.$filter) }} <span class="font-mono text-[10px] opacity-60" x-text="count(@js($filter))"></span>
                    </button>
                @endforeach
            </div>
            <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-1.5 w-full sm:w-52">
                <i class="fa-solid fa-magnifying-glass text-ink/50 text-[11px]"></i>
                <input type="search" x-model="q" @keydown.escape="q = ''" placeholder="{{ __('prp.grid.search') }}" aria-label="{{ __('prp.grid.search') }}" class="bg-transparent outline-none text-[12.5px] w-full placeholder:text-ink/45">
            </label>

            <button type="button" @click="filter = filter === 'today' ? 'all' : 'today'" :aria-pressed="(filter === 'today').toString()"
                    class="ms-auto inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-emerald-soft text-emerald-deep text-[11.5px] font-bold hover:ring-2 hover:ring-emerald/20 aria-pressed:ring-2 aria-pressed:ring-emerald/40">
                <i class="fa-solid fa-calendar-day text-[10px]"></i> {{ __('prp.grid.today') }} <span class="font-mono" x-text="count('today')"></span>
            </button>
            @if ($canCreate)
                <button type="button" @click="addRow()" class="px-3 py-1.5 rounded-lg border border-black/10 bg-white hover:bg-canvas text-[12px] font-bold"><i class="fa-solid fa-table-cells text-[10px]"></i> {{ __('prp.grid.add_row') }}</button>
                <a href="{{ route('portal.prp.records.create', $form) }}" class="px-3 py-1.5 rounded-lg bg-brand text-ink hover:bg-brand-deep hover:text-white text-[12px] font-bold"><i class="fa-regular fa-file-lines text-[11px]"></i> {{ __('prp.grid.add_form') }}</a>
                @if ($form->layout_type !== FormLayout::ReferenceTable)
                    <button type="button" x-show="savedCount" @click="copyLast()" class="px-3 py-1.5 rounded-lg border border-black/10 bg-white hover:bg-canvas text-[12px] font-bold"><i class="fa-regular fa-copy text-[10px]"></i> {{ __('prp.workspace.copy_last') }}</button>
                @endif
            @else
                <span class="px-2.5 py-1.5 rounded-lg bg-canvas text-[11.5px] font-bold text-ink/55"><i class="fa-solid fa-eye text-[10px]"></i> {{ __('prp.grid.read_only') }}</span>
            @endif
            <a href="{{ route('portal.prp.forms.print', $form) }}" target="_blank" rel="noopener" title="{{ __('prp.grid.print_hint') }}" class="px-3 py-1.5 rounded-lg bg-ink text-white hover:bg-ink-elev text-[12px] font-bold"><i class="fa-solid fa-print text-[11px]"></i> {{ __('prp.workspace.print') }}</a>
        </div>

        @if ($totalRecords > count($rows))
            <p class="text-[11.5px] text-ink/55"><i class="fa-solid fa-circle-info text-teal"></i> {{ __('prp.grid.limited', ['shown' => count($rows), 'total' => $totalRecords]) }}</p>
        @endif

        <div class="xl-wrap">
            {{-- Value (fx) bar: reference and full value of the active cell, two-way. --}}
            <div class="xl-fbar">
                <span class="xl-namebox" x-text="cellRef()" dir="ltr">—</span>
                <span class="xl-fx" dir="ltr">fx</span>
                <span class="xl-flabel" x-text="activeCol ? activeCol.label : @js(__('prp.grid.choose_cell'))">{{ __('prp.grid.choose_cell') }}</span>
                <input class="xl-finput" :value="activeValue()" @input="setActiveValue($event.target.value)"
                       :disabled="! activeCol || ['select', 'passfail'].includes(activeCol.type)" :readonly="activeCol && fxLocked()"
                       :placeholder="activeCol ? (['select', 'passfail'].includes(activeCol.type) ? @js(__('prp.grid.pick_in_cell')) : @js(__('prp.grid.full_value'))) : ''"
                       @keydown.enter.prevent="activeRow && isEditable(activeRow) && save(activeRow)" aria-label="{{ __('prp.grid.value_bar') }}">
            </div>

            <div x-ref="gridBox" class="overflow-auto max-h-[calc(100vh-260px)] min-h-[320px]">
                <table class="xl-grid" :style="'width:' + gridWidth + 'px; min-width:100%'" @focusin="trackCell($event)" @keydown="onKey($event)">
                    <colgroup>
                        <col style="width:44px"><col style="width:118px">
                        <template x-for="col in columns" :key="'w' + col.key"><col :style="'width:' + colWidth(col) + 'px'"></template>
                        <col style="width:84px">
                    </colgroup>
                    <thead class="sticky top-0 z-[2]">
                        <tr class="xl-letters">
                            <th class="xl-corner sticky start-0 z-[3]"></th>
                            <th></th>
                            <template x-for="(col, c) in columns" :key="'L' + col.key"><th :class="active.c === c && 'is-on'" x-text="colLetter(c)"></th></template>
                            <th></th>
                        </tr>
                        <tr>
                            <th class="sticky start-0 z-[3] !px-0 !text-center">#</th>
                            <th>{{ __('prp.grid.status') }}</th>
                            <template x-for="col in columns" :key="'H' + col.key">
                                <th>
                                    <div class="flex items-start gap-1.5">
                                        <span class="line-clamp-2 min-w-0" :title="col.label">
                                            <span x-show="col.section" class="block text-[9.5px] font-bold text-teal-deep" x-text="col.section"></span>
                                            <span x-text="col.label"></span><span x-show="col.unit" class="text-ink/45" dir="ltr" x-text="' (' + col.unit + ')'"></span><span x-show="col.required" class="text-rose"> *</span>
                                        </span>
                                        @if ($canCreate)
                                            <button x-show="! ['date', 'time'].includes(col.key)" type="button" tabindex="-1" @click="togglePin(col.key)" :aria-pressed="isPinned(col.key).toString()"
                                                    :title="isPinned(col.key) ? @js(__('prp.grid.pinned')) : @js(__('prp.grid.pin'))" :aria-label="(isPinned(col.key) ? @js(__('prp.grid.pinned')) : @js(__('prp.grid.pin'))) + ' — ' + col.label"
                                                    class="ms-auto shrink-0 w-5 h-5 rounded text-[9px]" :class="isPinned(col.key) ? 'bg-teal text-white' : 'text-ink/30 hover:text-ink/60'">
                                                <i class="fa-solid fa-thumbtack"></i>
                                            </button>
                                        @endif
                                    </div>
                                </th>
                            </template>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, r) in visibleRows" :key="row.uid">
                            <tr :class="{ 'is-new': row.isNew, 'is-editing': row.editing && ! row.isNew, 'is-active': active.r === r, 'is-del': deleting === row.uid, 'is-flash': flashUid === row.uid }">
                                <td class="xl-num sticky start-0 z-[1]" :title="row.id ? '#' + row.id : @js(__('prp.grid.new_row'))">
                                    <template x-if="row.isNew"><i class="fa-solid fa-plus text-[10px]"></i></template>
                                    <template x-if="! row.isNew"><span x-text="r + 1"></span></template>
                                </td>
                                <td class="px-2" :title="rowState(row).tip || null">
                                    <span class="xl-pill pill !px-2 !py-0.5 !text-[10.5px]" :class="rowState(row).cls"><i class="fa-solid text-[9px]" :class="rowState(row).icon"></i><span x-text="rowState(row).label"></span></span>
                                </td>
                                <template x-for="(col, c) in columns" :key="col.key">
                                    <td :class="cellClass(row, col)" :title="row.errors[col.key] || null">
                                        <template x-if="! isEditable(row)">
                                            <input class="cell" readonly :class="isMono(col) && 'font-mono'" :data-r="r" :data-c="c" :value="display(row, col)" :title="display(row, col)"
                                                   @dblclick="startEdit(row, c)" :aria-label="col.label + ' — ' + @js(__('prp.grid.row', ['row' => ''])) + (r + 1)">
                                        </template>
                                        <template x-if="isEditable(row) && ['select', 'passfail'].includes(col.type)">
                                            <select class="cell" :data-r="r" :data-c="c" x-model="row.data[col.key]" :aria-label="col.label + ' — ' + @js(__('prp.grid.row', ['row' => ''])) + (r + 1)">
                                                <option value=""></option>
                                                <template x-for="option in col.options" :key="option.value"><option :value="option.value" :selected="row.data[col.key] === option.value" x-text="option.label"></option></template>
                                            </select>
                                        </template>
                                        <template x-if="isEditable(row) && ! ['select', 'passfail'].includes(col.type)">
                                            <input class="cell" :class="isMono(col) && 'font-mono'" :data-r="r" :data-c="c" :type="inputType(col)" :step="col.type === 'number' ? 'any' : null"
                                                   :dir="isMono(col) ? 'ltr' : null" :maxlength="col.type === 'textarea' ? 5000 : (isMono(col) ? null : 1000)"
                                                   :placeholder="row.isNew && c === firstEditableCol(row) ? @js(__('prp.grid.type_here')) : ''"
                                                   x-model="row.data[col.key]" :title="row.data[col.key] || null" :aria-label="col.label + ' — ' + @js(__('prp.grid.row', ['row' => ''])) + (r + 1)">
                                        </template>
                                    </td>
                                </template>
                                <td class="text-center whitespace-nowrap">
                                    <template x-if="deleting === row.uid">
                                        <span class="flex flex-col gap-0.5 p-0.5">
                                            <button type="button" @click="destroy(row)" class="rounded bg-rose text-white text-[10px] font-bold py-0.5">{{ __('prp.grid.delete') }}</button>
                                            <button type="button" @click="deleting = null" class="rounded border border-black/15 bg-white text-[10px] font-bold py-0.5">{{ __('prp.grid.no') }}</button>
                                        </span>
                                    </template>
                                    <template x-if="deleting !== row.uid && isEditable(row)">
                                        <span class="inline-flex">
                                            <button type="button" tabindex="-1" @click="save(row).then((ok) => ok && focusRow(emptyNewRow() || row))" :disabled="! isDirty(row) || row.saving"
                                                    class="w-7 h-7 rounded text-emerald-deep hover:bg-emerald-soft disabled:opacity-30" :aria-label="@js(__('prp.grid.save_row', ['row' => ''])) + (r + 1)" :title="@js(__('prp.grid.save_row', ['row' => ''])) + (r + 1)"><i class="fa-solid fa-check text-[11px]"></i></button>
                                            <button type="button" tabindex="-1" x-show="! row.isNew || isDirty(row) || row.template" @click="cancelEdit(row)"
                                                    class="w-7 h-7 rounded text-ink/40 hover:text-ink hover:bg-canvas" :aria-label="row.isNew ? @js(__('prp.grid.clear_row')) : @js(__('prp.grid.cancel_edit'))" :title="row.isNew ? @js(__('prp.grid.clear_row')) : @js(__('prp.grid.cancel_edit'))"><i class="fa-solid text-[11px]" :class="row.isNew ? 'fa-eraser' : 'fa-rotate-left'"></i></button>
                                        </span>
                                    </template>
                                    <template x-if="deleting !== row.uid && ! isEditable(row)">
                                        <span class="inline-flex">
                                            @if ($canEdit)
                                                <button type="button" tabindex="-1" @click="startEdit(row)" class="w-7 h-7 rounded text-ink/35 hover:text-teal-deep hover:bg-teal-soft" :aria-label="@js(__('prp.grid.edit_row', ['row' => ''])) + (r + 1)" :title="@js(__('prp.grid.edit_row', ['row' => ''])) + (r + 1)"><i class="fa-regular fa-pen-to-square text-[11px]"></i></button>
                                            @endif
                                            @if ($canDelete)
                                                <button type="button" tabindex="-1" @click="deleting = row.uid" class="w-7 h-7 rounded text-ink/35 hover:text-rose hover:bg-rose-soft" :aria-label="@js(__('prp.grid.delete_row', ['row' => ''])) + (r + 1)" :title="@js(__('prp.grid.delete_row', ['row' => ''])) + (r + 1)"><i class="fa-solid fa-trash-can text-[11px]"></i></button>
                                            @endif
                                        </span>
                                    </template>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="visibleRows.length === 0" x-cloak>
                            <td :colspan="columns.length + 3" class="px-4 py-10 text-center text-ink/55">
                                <span x-text="q || filter !== 'all' ? @js(__('common.no_results')) : @js(__('prp.workspace.empty'))">{{ __('prp.workspace.empty') }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Shortcuts bar --}}
            <div class="px-4 py-2.5 border-t border-[#e8edf3] bg-[#f8fafc] flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-ink/60">
                <span><kbd class="font-mono font-bold">Enter</kbd> {{ __('prp.grid.keys.enter') }}</span>
                <span><kbd class="font-mono font-bold">Tab</kbd> {{ __('prp.grid.keys.tab') }}</span>
                <span><kbd class="font-mono font-bold">↑ ↓</kbd> {{ __('prp.grid.keys.arrows') }}</span>
                <span><kbd class="font-mono font-bold">Ctrl+D</kbd> {{ __('prp.grid.keys.ctrl_d') }}</span>
                <span><i class="fa-solid fa-thumbtack text-teal-deep"></i> {{ __('prp.grid.keys.pin') }}</span>
                <span class="ms-auto" x-text="@js(__('prp.grid.row_count', ['count' => '__n__'])).replace('__n__', savedCount)"></span>
            </div>
        </div>

        {{-- Save / error messages --}}
        <div x-show="toast.text" x-cloak x-transition.opacity role="status" aria-live="polite"
             class="fixed bottom-5 inset-x-0 mx-auto w-fit max-w-[90vw] z-50 rounded-xl px-4 py-2.5 text-[12.5px] font-bold shadow-xl"
             :class="toast.tone === 'error' ? 'bg-rose text-white' : 'bg-ink text-white'">
            <i class="fa-solid" :class="toast.tone === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check text-emerald'"></i> <span x-text="toast.text"></span>
        </div>
    </div>
</x-layouts.portal>
