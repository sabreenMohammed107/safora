{{-- A trace file's forms TR-F01 … TR-F11, the TR-F10 letter preview and the toast, inside an x-data="productTracePage(...)" scope. $planUrl: where the recipe link goes (null: no link). --}}
        {{-- Forms + content --}}
        <div class="grid grid-cols-1 lg:grid-cols-[220px_1fr] gap-5">
            <nav class="card p-3 h-fit lg:sticky lg:top-20 space-y-1" aria-label="{{ __('trace.forms') }}">
                <p class="px-2 py-1 text-[10px] font-extrabold text-ink/35 tracking-widest">{{ __('trace.forms') }}</p>
                <template x-for="(tab, key) in tabs" :key="key">
                    <button type="button" @click="section = key" :class="section === key && 'active'" class="sec-tab w-full flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-ink/70 hover:bg-canvas text-[13px] font-semibold transition text-start">
                        <i class="fa-solid w-4 text-xs" :class="tab.icon"></i> <span class="flex-1" x-text="tab.label"></span>
                        <span class="font-mono text-[10px] opacity-50" x-text="trace.records[key].length"></span>
                    </button>
                </template>
            </nav>

            <div class="bg-white rounded-2xl shadow-card p-5 lg:p-6 min-h-[420px] border-2 transition-colors min-w-0" :class="editMode ? 'border-amber/50' : 'border-black/[0.06]'">
                <div x-show="editMode" x-cloak class="flex flex-wrap items-center gap-2.5 mb-5 px-3.5 py-2.5 rounded-lg bg-amber-soft border border-amber/20 text-amber-deep text-xs font-bold">
                    <i class="fa-solid fa-pen-to-square"></i> {{ __('trace.edit_banner', ['name' => $trace['name']]) }}
                </div>

                <template x-for="(tab, key) in tabs" :key="key">
                    <div x-show="section === key" class="space-y-4">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-lg font-extrabold" x-text="tab.label"></h3>
                            <span class="badge bg-teal-soft text-teal-deep" x-text="tab.code + ' · ' + @js(__('trace.specific'))"></span>
                        </div>
                        <p class="text-xs text-ink/50" x-text="tab.desc"></p>

                        {{-- TR-F01: the recipe — each raw material is linked to a supplier batch --}}
                        <template x-if="key === 'tr01'">
                            <div class="rounded-xl border border-black/[0.06] overflow-hidden">
                                <div class="flex flex-wrap items-center gap-2 px-4 py-2.5 bg-canvas text-[11px] font-bold text-ink/55">
                                    <i class="fa-solid fa-wheat-awn text-emerald"></i> {{ __('trace.materials.title') }}
                                    @if ($planUrl)
                                        <a href="{{ $planUrl }}" class="ms-auto text-teal-deep hover:text-teal" x-text="trace.materialsEdited ? @js(__('trace.materials.edited')) : @js(__('trace.materials.suggested'))"></a>
                                    @else
                                        <span class="ms-auto" x-text="trace.materialsEdited ? @js(__('trace.materials.edited')) : @js(__('trace.materials.suggested'))"></span>
                                    @endif
                                </div>
                                <div class="flex flex-wrap gap-1.5 p-3">
                                    <template x-for="m in trace.materials" :key="m.name">
                                        <span class="badge border" :class="m.main ? 'bg-emerald-soft text-emerald-deep border-emerald/20' : 'bg-white text-ink/60 border-black/10'">
                                            <span x-text="m.name"></span><span x-show="m.pct !== null" class="font-mono ms-1 opacity-60" x-text="m.pct + '%'"></span>
                                        </span>
                                    </template>
                                    <span x-show="!trace.materials.length" class="text-xs text-ink/35">{{ __('trace.materials.empty') }}</span>
                                </div>
                            </div>
                        </template>

                        <div x-show="!trace.records[key].length" class="text-center py-12 border border-dashed border-black/10 rounded-xl text-ink/35 text-sm">
                            {{ __('trace.empty') }}
                            <span x-show="editMode" x-text="tab.mode === 'table' ? @js(__('trace.empty_edit_row')) : @js(__('trace.empty_edit_record'))"></span>
                            <span x-show="!editMode">{{ __('trace.empty_view') }}</span>
                        </div>

                        {{-- Table mode --}}
                        <template x-if="tab.mode === 'table'">
                            <div>
                                <div class="overflow-x-auto rounded-xl border border-black/[0.06]" x-show="trace.records[key].length">
                                    <table class="plan-table">
                                        <thead><tr><template x-for="f in tab.fields" :key="f.key"><th x-text="f.label"></th></template><th x-show="editMode"></th></tr></thead>
                                        <tbody>
                                            <template x-for="(row, i) in trace.records[key]" :key="row._id">
                                                <tr>
                                                    <template x-for="f in tab.fields" :key="f.key">
                                                        <td :class="f.type === 'textarea' && 'min-w-[200px]'">
                                                            <span x-show="!editMode" x-text="display(f, row[f.key]) || '—'" :class="!row[f.key] && 'text-ink/30'"></span>
                                                            <div x-show="editMode" x-cloak>@include('partials.trace-file.field', ['size' => 'table'])</div>
                                                        </td>
                                                    </template>
                                                    <td x-show="editMode" x-cloak><button type="button" @click="trace.records[key].splice(i, 1)" class="text-rose/50 hover:text-rose" aria-label="{{ __('trace.remove') }}"><i class="fa-solid fa-trash text-xs"></i></button></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                                <button type="button" x-show="editMode" x-cloak @click="addRow(key)" class="text-xs font-bold text-brand-deep hover:text-ink mt-3"><i class="fa-solid fa-plus"></i> {{ __('trace.add_row') }}</button>

                                {{-- TR-F06: quantity balance --}}
                                <div x-show="key === 'tr06' && trace.records.tr06.length" class="mt-4 rounded-xl border border-black/[0.06] overflow-hidden">
                                    <div class="px-4 py-2.5 bg-canvas text-[11px] font-bold text-ink/55">{{ __('trace.balance.title') }}</div>
                                    <div class="flex items-center justify-between px-4 py-2.5 border-b border-black/[0.05]">
                                        <span class="text-ink/50 text-[13px]">{{ __('trace.balance.production') }}</span>
                                        <span class="font-bold text-[13px]" :class="balance().first === 0 ? 'text-emerald' : 'text-rose'" x-text="balance().first + (balance().first === 0 ? @js(__('trace.balance.balanced')) : @js(__('trace.balance.unbalanced')))"></span>
                                    </div>
                                    <div class="flex items-center justify-between px-4 py-2.5">
                                        <span class="text-ink/50 text-[13px]">{{ __('trace.balance.distributed') }}</span>
                                        <span class="font-bold text-[13px]" :class="balance().second === 0 ? 'text-emerald' : 'text-rose'" x-text="balance().second + (balance().second === 0 ? @js(__('trace.balance.balanced')) : @js(__('trace.balance.unbalanced')))"></span>
                                    </div>
                                </div>

                                {{-- TR-F11: readiness --}}
                                <div x-show="key === 'tr11' && trace.records.tr11.length" class="mt-4 flex items-center gap-3 px-4 py-3 rounded-xl border border-black/[0.06] bg-canvas/60">
                                    <i class="fa-solid fa-gauge-high" :class="readiness() >= 80 ? 'text-emerald' : 'text-amber'"></i>
                                    <span class="text-[13px] text-ink/60">{{ __('trace.readiness') }}</span>
                                    <span class="font-black text-lg ms-auto" :class="readiness() >= 80 ? 'text-emerald' : 'text-amber'" x-text="readiness() + '%'"></span>
                                </div>
                            </div>
                        </template>

                        {{-- Card mode: TR-F01, TR-F03, TR-F09, TR-F10 --}}
                        <template x-if="tab.mode === 'cards'">
                            <div>
                                <div class="space-y-3">
                                    <template x-for="(row, i) in trace.records[key]" :key="row._id">
                                        <div class="rounded-xl border border-black/[0.06] overflow-hidden">
                                            <div class="flex items-center gap-2 px-4 py-3 bg-canvas border-b border-black/[0.06]">
                                                <span class="badge bg-teal text-white" x-text="tab.code + '-' + (i + 1)"></span>
                                                <button type="button" x-show="tab.preview" @click="previewRow = row" class="ms-auto text-[11px] font-bold text-teal-deep hover:text-teal"><i class="fa-regular fa-eye"></i> {{ __('trace.preview') }}</button>
                                                <button type="button" x-show="editMode" x-cloak @click="trace.records[key].splice(i, 1)" :class="!tab.preview && 'ms-auto'" class="text-rose/50 hover:text-rose" aria-label="{{ __('trace.remove') }}"><i class="fa-solid fa-trash text-xs"></i></button>
                                            </div>
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4 p-4">
                                                <template x-for="f in tab.fields" :key="f.key">
                                                    <div :class="f.full && 'md:col-span-2'">
                                                        <p class="text-[10px] font-extrabold text-ink/40 mb-1.5" x-text="f.label"></p>
                                                        <p x-show="!editMode" class="text-[13px] font-semibold text-ink/80 leading-relaxed" :class="!row[f.key] && 'text-ink/30 font-normal'" x-text="display(f, row[f.key]) || '—'"></p>
                                                        <div x-show="editMode" x-cloak>@include('partials.trace-file.field', ['size' => 'card'])</div>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                                <button type="button" x-show="editMode" x-cloak @click="addRow(key)" class="text-xs font-bold text-brand-deep hover:text-ink mt-3"><i class="fa-solid fa-plus"></i> {{ __('trace.add_record') }}</button>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>

        {{-- TR-F10 letter preview --}}
        <div x-show="previewRow" x-cloak x-transition class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @keydown.escape.window="previewRow = null">
            <template x-if="previewRow">
                <div @click.outside="previewRow = null" class="bg-white rounded-2xl shadow-card w-full max-w-xl max-h-[88vh] overflow-y-auto">
                    <div class="flex items-center gap-2 px-5 py-4 border-b border-black/[0.06]">
                        <h3 class="font-extrabold">{{ __('trace.letter.title') }}</h3>
                        <button type="button" @click="previewRow = null" class="ms-auto text-ink/40 hover:text-ink" aria-label="{{ __('common.close') }}"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                    <div class="p-6 text-[14px] leading-8">
                        <p class="text-end text-ink/35 text-xs mb-4">{{ __('trace.letter.date') }} <span x-text="previewRow.date || '____/____/____'"></span></p>
                        <p x-text="@js(__('trace.letter.to')).replace(':name', previewRow.customerName || '____________________')"></p>
                        <p class="mt-3" x-text="@js(__('trace.letter.body')).replace(':product', previewRow.productName || trace.name).replace(':size', previewRow.size ? ' — ' + previewRow.size : '').replace(':cold', trace.cold ? @js(__('trace.letter.cold')) : '')"></p>
                        <table class="w-full mt-4 border border-black/10 text-xs">
                            <tr class="bg-canvas"><td class="border border-black/10 px-2 py-1.5 font-bold">{{ __('trace.letter.product') }}</td><td class="border border-black/10 px-2 py-1.5" x-text="previewRow.productName || trace.name"></td></tr>
                            <tr><td class="border border-black/10 px-2 py-1.5 font-bold">{{ __('trace.letter.size') }}</td><td class="border border-black/10 px-2 py-1.5" x-text="previewRow.size || '—'"></td></tr>
                            <tr class="bg-canvas"><td class="border border-black/10 px-2 py-1.5 font-bold">{{ __('trace.letter.batch') }}</td><td class="border border-black/10 px-2 py-1.5" x-text="previewRow.batchNo || '—'"></td></tr>
                            <tr><td class="border border-black/10 px-2 py-1.5 font-bold">{{ __('trace.letter.qty') }}</td><td class="border border-black/10 px-2 py-1.5" x-text="previewRow.qtySent || '—'"></td></tr>
                        </table>
                        <p class="mt-4" x-text="@js(__('trace.letter.reason')).replace(':reason', previewRow.reason || '—')"></p>
                        <p class="mt-6 text-xs text-ink/45">
                            {{ __('trace.letter.responsible') }} <span x-text="previewRow.responsibleName || '__________'"></span> &nbsp;&nbsp;
                            {{ __('trace.letter.phone') }} <span x-text="previewRow.phone || '__________'"></span> &nbsp;&nbsp; {{ __('trace.letter.signature') }}
                        </p>
                    </div>
                </div>
            </template>
        </div>

        <div x-show="toastMsg" x-cloak x-transition x-text="toastMsg" class="fixed bottom-5 inset-x-0 mx-auto w-fit px-4 py-2.5 rounded-lg bg-ink text-white text-xs font-bold shadow-card z-50" role="status"></div>
