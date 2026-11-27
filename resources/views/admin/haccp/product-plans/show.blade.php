{{-- HACCP plans (docs/html-assets/5_HACCPPlans.html): one product's HACCP plan as a 14-section document. --}}
@php
    use App\Services\Forms\FormText;
    use App\Services\Haccp\LibrarySchema;
    use App\Services\Haccp\RawMaterialLibrary;

    $docNo = collect($picker)->firstWhere('code', $product->code)['doc'] ?? '';
    $locale = app()->getLocale();
    $refTables = LibrarySchema::refTables();
    $cell = fn (array $row, string $key): string => FormText::in(is_array($row[$key] ?? null) ? $row[$key] : (string) ($row[$key] ?? ''), $locale);
    $sections = [
        'doc' => 'fa-file-shield', 'team' => 'fa-people-group', 'product' => 'fa-box-open', 'raw' => 'fa-wheat-awn', 'flow' => 'fa-diagram-project',
        'method' => 'fa-scale-balanced', 'hazards' => 'fa-biohazard', 'decision' => 'fa-code-branch', 'ccp' => 'fa-crosshairs', 'oprp' => 'fa-gears',
        'prp' => 'fa-list-check', 'monitor' => 'fa-clipboard-list', 'verify' => 'fa-stamp', 'deviation' => 'fa-triangle-exclamation',
    ];
    $config = [
        'plan' => $plan,
        'docNo' => $docNo,
        'hazards' => $generalHazards,
        'library' => $library,
        'sections' => array_keys($sections),
        'saveUrl' => route('admin.haccp.product-plans.update', $product->code),
        'materialUrl' => route('admin.haccp.product-plans.material', '__KEY__'),
        'suggestedUrl' => route('admin.haccp.product-plans.suggested', $product->code),
        'roles' => __('plans.raw.roles'),
        'allergens' => __('plans.allergens'),
        'items' => __('plans.product.items'),
        't' => [
            'rows' => __('plans.product.rows'),
            'errors' => __('plans.errors'),
            'cancelled' => __('plans.flash.cancelled'),
            'removeStage' => __('plans.flow.remove_confirm'),
            'restoreRaw' => __('plans.raw.restore_confirm'),
            'noNumber' => __('plans.flow.no_number'),
            'validated' => __('reference.limits.validated'),
        ],
    ];
@endphp

<x-layouts.admin :title="__('plans.title')" eyebrow="HACCP PLANS · ISO 22000:2018 / Amd 1:2024" :heading="__('plans.heading')" :intro="__('plans.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('plans.title') }}</span>
        <span class="font-mono text-[11px] text-ink/40">{{ $docNo }}</span>
    </x-slot:breadcrumbs>

    @include('admin.haccp.partials.document-styles')

    <div x-data="haccpPlanPage(@js($config))" class="space-y-5">
        {{-- Toolbar --}}
        <div class="flex flex-wrap items-center gap-2">
            <span class="pill bg-white border border-black/5 text-ink/60"><i class="fa-solid fa-file-lines text-teal"></i> {{ __('plans.count', ['count' => count($picker)]) }}</span>
            <div class="ms-auto flex flex-wrap items-center gap-2">
                <button type="button" x-show="!editMode" @click="startEdit()" class="btn-dark text-xs"><i class="fa-solid fa-pen"></i> {{ __('plans.edit') }}</button>
                <button type="button" x-show="editMode" x-cloak @click="cancelEdit()" class="btn-ghost text-xs"><i class="fa-solid fa-rotate-left"></i> {{ __('plans.cancel') }}</button>
                <button type="button" x-show="editMode" x-cloak @click="saveEdit()" :disabled="saving" class="px-4 py-2 rounded-lg bg-amber hover:bg-amber-deep text-white text-xs font-bold transition disabled:opacity-60"><i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-check'"></i> {{ __('plans.save') }}</button>
                <a href="{{ route('admin.reference.products.index') }}" x-show="!editMode" title="{{ __('plans.add_product_hint') }}" class="btn-primary text-xs"><i class="fa-solid fa-plus"></i> {{ __('plans.add_product') }}</a>
            </div>
        </div>

        @include('admin.haccp.partials.product-picker', ['current' => $product->code, 'route' => 'admin.haccp.product-plans.show', 'title' => __('plans.picker.title')])

        {{-- Active product header --}}
        <div class="card overflow-hidden">
            <div class="grid grid-cols-1 xl:grid-cols-3">
                <div class="xl:col-span-2 p-6 border-b xl:border-b-0 xl:border-e border-black/[0.06]">
                    <div class="flex flex-wrap items-center gap-2 mb-3">
                        <span class="w-11 h-11 rounded-xl bg-emerald-soft text-emerald flex items-center justify-center text-lg"><i class="fa-solid {{ $plan['icon'] }}"></i></span>
                        <div>
                            <p class="font-mono text-[11px] text-teal-deep font-bold tracking-widest">{{ $docNo }} <span class="text-ink/30">· {{ $plan['id'] }}</span></p>
                            <h2 class="text-xl font-extrabold">{{ $plan['nameAr'] }}@if ($plan['nameEn']) · <span dir="ltr">{{ $plan['nameEn'] }}</span>@endif</h2>
                        </div>
                        <span class="ms-auto sm:ms-3 badge bg-amber-soft text-amber-deep">{{ __('plans.header.draft') }}</span>
                        <span class="badge bg-teal-soft text-teal-deep font-mono">Codex CXC 1-1969 · ISO 22000</span>
                        <a href="{{ route('admin.reference.products.show', $product) }}" class="badge bg-canvas text-ink/60 border border-black/10 hover:border-brand/50 hover:text-brand-deep"><i class="fa-solid fa-arrow-up-right-from-square text-[9px] me-1"></i> {{ __('plans.header.stages_link') }}</a>
                        <a href="{{ route('admin.haccp.product-trace.show', $product->code) }}" class="badge bg-canvas text-ink/60 border border-black/10 hover:border-brand/50 hover:text-brand-deep"><i class="fa-solid fa-route text-[9px] me-1"></i> {{ __('admin.nav.traceability') }}</a>
                    </div>
                    <p class="text-sm text-ink/60 leading-relaxed" x-text="plan.docStatus"></p>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <span class="badge bg-canvas text-ink/60 border border-black/10"><i class="fa-solid fa-sitemap text-[9px] me-1"></i> {{ $plan['sectorName'] ?: '—' }}</span>
                        <span class="badge bg-canvas text-ink/60 border border-black/10"><i class="fa-solid fa-warehouse text-[9px] me-1"></i> {{ $plan['storageName'] ?: '—' }}</span>
                        <span class="badge bg-canvas text-ink/60 border border-black/10 font-mono">BATCH {{ $plan['batch'] }}</span>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-5">
                        @foreach (['version' => 'version', 'issueDate' => 'issue_date', 'reviewCycle' => 'review_cycle', 'scope' => 'scope'] as $field => $label)
                            <div class="px-3 py-2.5 rounded-lg bg-canvas">
                                <p class="text-[10px] font-bold text-ink/40 mb-0.5">{{ __('plans.header.'.$label) }}</p>
                                <p @class(['text-sm font-bold', 'font-mono' => $field === 'issueDate']) x-text="plan.{{ $field }} || '—'"></p>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="p-6 flex flex-col justify-center gap-3">
                    @foreach ([['fa-biohazard text-rose', 'hazards', 'plan.hazards.length'], ['fa-crosshairs text-rose', 'ccp', 'ccpRows.length'], ['fa-gears text-amber', 'oprp', 'oprpRows.length'], ['fa-diagram-project text-teal', 'flow', 'plan.flow.length']] as [$icon, $label, $expression])
                        <div class="flex items-center justify-between px-3 py-2.5 rounded-lg bg-canvas">
                            <span class="text-xs font-semibold text-ink/60"><i class="fa-solid {{ $icon }} w-4"></i> {{ __('plans.header.'.$label) }}</span>
                            <span class="font-mono font-extrabold text-sm" x-text="{{ $expression }}"></span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Section tabs + content --}}
        <div class="grid grid-cols-1 lg:grid-cols-[220px_1fr] gap-5">
            <nav class="card p-3 h-fit lg:sticky lg:top-20 space-y-1" aria-label="{{ __('plans.template', ['count' => count($sections)]) }}">
                <p class="px-2 py-1 text-[10px] font-extrabold text-ink/35 tracking-widest">{{ __('plans.template', ['count' => count($sections)]) }}</p>
                @foreach ($sections as $key => $icon)
                    <button type="button" @click="section = '{{ $key }}'" :class="section === '{{ $key }}' && 'active'" :aria-current="section === '{{ $key }}' ? 'true' : null"
                            class="sec-tab w-full flex items-center gap-2.5 px-3 py-2.5 rounded-lg text-ink/70 hover:bg-canvas text-[13px] font-semibold transition text-start">
                        <i class="fa-solid {{ $icon }} w-4 text-xs"></i> {{ __('plans.sections.'.$key) }}
                    </button>
                @endforeach
                @can('haccp.manage')
                    <a href="{{ route('admin.haccp.plans.shared') }}" class="block px-3 pt-2 text-[11px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-pen text-[9px]"></i> {{ __('plans.shared_link') }}</a>
                @endcan
            </nav>

            <div class="bg-white rounded-2xl shadow-card p-5 lg:p-6 min-h-[420px] border-2 transition-colors min-w-0" :class="editMode ? 'border-amber/50' : 'border-black/[0.06]'">
                <div x-show="editMode" x-cloak class="flex flex-wrap items-center gap-2.5 mb-5 px-3.5 py-2.5 rounded-lg bg-amber-soft border border-amber/20 text-amber-deep text-xs font-bold">
                    <i class="fa-solid fa-pen-to-square"></i> {{ __('plans.edit_banner', ['name' => $plan['nameAr']]) }}
                    <span class="ms-auto text-[10px] font-bold text-amber-deep/60">{{ __('plans.edit_banner_hint') }}</span>
                </div>

                {{-- 00 document control --}}
                <div x-show="section === 'doc'" class="space-y-5">
                    <div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.doc.title') }}</h3><span class="badge bg-teal-soft text-teal-deep">HACCP-00</span></div>
                    <div class="rounded-xl bg-amber-soft border border-amber/20 p-4 flex gap-3">
                        <i class="fa-solid fa-triangle-exclamation text-amber mt-0.5"></i>
                        <p class="text-xs text-amber-deep leading-relaxed">{{ __('plans.doc.warning') }}</p>
                    </div>
                    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
                        <div class="p-3.5 rounded-lg bg-canvas"><p class="text-[10px] font-bold text-ink/40 mb-1">{{ __('plans.doc.number') }}</p><p class="text-sm font-bold font-mono">{{ $docNo }}</p></div>
                        @foreach (__('plans.doc.fields') as $field => [$label, $hint])
                            <div @class(['p-3.5 rounded-lg bg-canvas', 'col-span-2' => $field === 'scope', 'col-span-2 lg:col-span-3' => $field === 'docStatus'])>
                                <p class="text-[10px] font-bold text-ink/40 mb-1">{{ $label }}</p>
                                <input x-model="plan.{{ $field }}" :disabled="!editMode" :placeholder="editMode ? @js($hint) : '—'" maxlength="{{ in_array($field, ['version', 'issueDate'], true) ? 32 : 2000 }}"
                                       @class(['w-full text-sm font-bold bg-transparent outline-none placeholder:text-ink/30 disabled:cursor-default', 'font-mono' => $field === 'issueDate'])
                                       :class="editMode && 'border border-black/10 rounded-lg px-2 py-1.5 bg-white'">
                            </div>
                        @endforeach
                    </div>
                    <div>
                        <p class="text-xs font-extrabold text-ink/60 mb-2">{{ __('plans.doc.references') }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach (['Codex CXC 1-1969', 'ISO 22000:2018/Amd 1:2024', 'ISO 22002-100:2025 + ISO 22002-1:2025'] as $reference)
                                <span class="badge bg-canvas text-ink/60 border border-black/10">{{ $reference }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- 01 team (fixed) --}}
                <div x-show="section === 'team'" x-cloak class="space-y-4">
                    <div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.team.title') }}</h3><span class="badge bg-teal-soft text-teal-deep">HACCP-01 · {{ __('plans.fixed') }}</span></div>
                    <p class="text-xs text-ink/50">{{ __('plans.team.intro') }}</p>
                    @include('admin.haccp.product-plans.ref-table', ['key' => 'team'])
                </div>

                {{-- 02 product description --}}
                <div x-show="section === 'product'" x-cloak class="space-y-4">
                    <div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.product.title') }}</h3><span class="badge bg-rose-soft text-rose-deep">HACCP-02 · {{ __('plans.specific') }}</span></div>
                    <p class="text-xs text-ink/50">{{ __('plans.product.intro') }}</p>
                    <div class="divide-y divide-black/[0.05] rounded-xl border border-black/[0.06] overflow-hidden">
                        <template x-for="row in productInfoRows" :key="row.item">
                            <div class="grid grid-cols-1 sm:grid-cols-[180px_1fr_auto] gap-1 sm:gap-3 items-start px-4 py-2.5 bg-teal-soft/25">
                                <p class="text-xs font-extrabold text-teal-deep pt-0.5" x-text="row.item"></p>
                                <p class="text-sm text-ink/75 leading-relaxed" x-text="row.value || '—'"></p>
                                <button type="button" @click="row.src === 'raw' && (section = 'raw')" class="badge bg-teal-soft text-teal-deep shrink-0" :class="row.src === 'raw' ? 'hover:bg-teal hover:text-white cursor-pointer' : 'cursor-default'">
                                    <i class="fa-solid fa-link text-[8px] me-1"></i> <span x-text="row.src === 'raw' ? @js(__('plans.product.from_raw')) : @js(__('plans.product.from_product'))"></span>
                                </button>
                            </div>
                        </template>
                        <template x-for="(row, i) in plan.product" :key="i">
                            <div class="grid grid-cols-1 sm:grid-cols-[180px_1fr_auto] gap-1 sm:gap-3 items-center px-4 py-2.5 odd:bg-canvas/50">
                                <template x-if="!row.custom"><p class="text-xs font-extrabold text-teal-deep" x-text="items[row.item] || row.item"></p></template>
                                <template x-if="row.custom"><input x-model="row.item" :disabled="!editMode" placeholder="{{ __('plans.product.item') }}" maxlength="255" class="text-xs font-extrabold text-teal-deep bg-transparent outline-none disabled:cursor-default" :class="editMode && 'border border-black/10 rounded-lg px-2 py-1.5 bg-white'"></template>
                                <textarea x-model="row.value" :disabled="!editMode" rows="1" maxlength="2000" :placeholder="editMode ? @js(__('plans.product.value')) : @js(__('plans.product.no_value'))" class="text-sm text-ink/75 leading-relaxed bg-transparent outline-none resize-none disabled:cursor-default w-full placeholder:text-ink/30" :class="editMode && 'border border-black/10 rounded-lg px-2 py-1.5 bg-white'"></textarea>
                                <button type="button" x-show="editMode && row.custom" x-cloak @click="plan.product.splice(i, 1)" class="text-rose/50 hover:text-rose shrink-0" aria-label="{{ __('common.delete') }}"><i class="fa-solid fa-trash text-xs"></i></button>
                            </div>
                        </template>
                    </div>
                    <button type="button" x-show="editMode" x-cloak @click="plan.product.push({ item: '', value: '', custom: true })" class="text-xs font-bold text-brand-deep hover:text-ink"><i class="fa-solid fa-plus"></i> {{ __('plans.product.add_row') }}</button>
                </div>

                {{-- 02b raw materials --}}
                <div x-show="section === 'raw'" x-cloak class="space-y-4">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-lg font-extrabold">{{ __('plans.raw.title') }}</h3>
                        <span class="badge bg-rose-soft text-rose-deep">HACCP-02b · {{ __('plans.specific') }}</span>
                        <span class="badge" :class="plan.rawEdited ? 'bg-teal-soft text-teal-deep' : 'bg-amber-soft text-amber-deep'" x-text="plan.rawEdited ? @js(__('plans.raw.edited')) : @js(__('plans.raw.suggested'))"></span>
                        <button type="button" x-show="!editMode && plan.raw.length" @click="openRaw = allRawOpen ? [] : plan.raw.map((r, i) => i)" class="ms-auto text-[11px] font-bold text-teal-deep hover:text-ink">
                            <i class="fa-solid" :class="allRawOpen ? 'fa-compress' : 'fa-expand'"></i> <span x-text="allRawOpen ? @js(__('plans.raw.collapse')) : @js(__('plans.raw.expand'))"></span>
                        </button>
                    </div>
                    <p class="text-xs text-ink/50 leading-relaxed">{{ __('plans.raw.intro') }}</p>
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div class="p-3.5 rounded-lg bg-canvas"><p class="text-[10px] font-bold text-ink/40 mb-1">{{ __('plans.raw.count') }}</p><p class="font-mono text-xl font-bold" x-text="plan.raw.length"></p></div>
                        <div class="p-3.5 rounded-lg" :class="rawTotal > 100.01 ? 'bg-rose-soft' : 'bg-canvas'">
                            <p class="text-[10px] font-bold mb-1" :class="rawTotal > 100.01 ? 'text-rose-deep' : 'text-ink/40'">{{ __('plans.raw.total') }}</p>
                            <p class="font-mono text-xl font-bold" :class="rawTotal > 100.01 && 'text-rose-deep'" x-text="fmtPct(rawTotal) + '%'"></p>
                        </div>
                        <div class="p-3.5 rounded-lg bg-canvas"><p class="text-[10px] font-bold text-ink/40 mb-1">{{ __('plans.raw.halal') }}</p><p class="font-mono text-xl font-bold text-amber-deep" x-text="plan.raw.filter(r => r.halal).length"></p></div>
                        <div class="p-3.5 rounded-lg bg-canvas"><p class="text-[10px] font-bold text-ink/40 mb-1">{{ __('plans.raw.allergens') }}</p><p class="font-mono text-xl font-bold text-rose-deep" x-text="rawAllergens.length"></p></div>
                    </div>
                    <div class="rounded-xl p-3.5 flex flex-wrap items-center gap-2" :class="rawAllergens.length ? 'bg-rose-soft/60 border border-rose/15' : 'bg-emerald-soft/60 border border-emerald/15'">
                        <i class="fa-solid" :class="rawAllergens.length ? 'fa-triangle-exclamation text-rose' : 'fa-circle-check text-emerald'"></i>
                        <span class="text-xs font-extrabold" :class="rawAllergens.length ? 'text-rose-deep' : 'text-emerald-deep'" x-text="rawAllergens.length ? @js(__('plans.raw.contains')) : @js(__('plans.raw.no_allergens'))"></span>
                        <template x-for="a in rawAllergens" :key="a"><span class="badge bg-white text-rose-deep border border-rose/20" x-text="allergens[a]"></span></template>
                    </div>
                    <div class="overflow-x-auto rounded-xl border border-black/[0.06]">
                        <table class="plan-table">
                            <thead><tr>
                                @foreach (__('plans.raw.columns') as $label)<th>{{ $label }}</th>@endforeach
                                <th></th><th x-show="editMode"></th>
                            </tr></thead>
                            <template x-for="(r, i) in plan.raw" :key="i">
                                <tbody>
                                    <tr>
                                        <td class="font-mono text-[11px] font-bold text-ink/45 whitespace-nowrap" dir="ltr" x-text="'RM-' + String(i + 1).padStart(2, '0')"></td>
                                        <td class="min-w-[210px]">
                                            <template x-if="!editMode"><div><p class="font-bold text-ink" x-text="r.name || '—'"></p><p class="text-[11px] text-ink/45" x-text="r.nature"></p></div></template>
                                            <template x-if="editMode">
                                                <div class="space-y-1">
                                                    <input x-model="r.name" placeholder="{{ __('plans.raw.name') }}" maxlength="255" class="w-full border border-black/10 rounded-md px-1.5 py-1 bg-white outline-none font-bold">
                                                    <input x-model="r.nature" placeholder="{{ __('plans.raw.nature') }}" maxlength="255" class="w-full border border-black/10 rounded-md px-1.5 py-0.5 bg-white outline-none text-[11px]">
                                                </div>
                                            </template>
                                        </td>
                                        <td class="whitespace-nowrap">
                                            <span x-show="!editMode" class="badge" :class="rolePill(r.role)" x-text="roles[r.role] || r.role"></span>
                                            <select x-show="editMode" x-cloak x-model="r.role" class="border border-black/10 rounded-md px-1.5 py-1 bg-white outline-none text-[12px]">
                                                <template x-for="(label, role) in roles" :key="role"><option :value="role" :selected="role === r.role" x-text="label"></option></template>
                                            </select>
                                        </td>
                                        <td><input x-model="r.pct" :disabled="!editMode" type="number" min="0" max="100" step="any" :placeholder="editMode ? '%' : '< 1'" class="w-16 font-mono text-center bg-transparent outline-none disabled:cursor-default placeholder:text-ink/35" :class="editMode && 'border border-black/10 rounded-md py-1 bg-white'"></td>
                                        <td class="min-w-[130px]">
                                            <div class="flex flex-wrap gap-1">
                                                <template x-for="a in r.allergens" :key="a"><span class="badge bg-rose-soft text-rose-deep" x-text="allergens[a]"></span></template>
                                                <span x-show="!r.allergens.length" class="text-ink/30">—</span>
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap">
                                            <span x-show="!editMode" class="badge" :class="r.halal ? 'bg-amber-soft text-amber-deep' : 'bg-canvas text-ink/40'" x-text="r.halal ? @js(__('plans.raw.certificate')) : '—'"></span>
                                            <label x-show="editMode" x-cloak class="inline-flex items-center gap-1 text-[11px] font-bold"><input type="checkbox" x-model="r.halal" class="w-3.5 h-3.5 accent-brand"> {{ __('plans.raw.required') }}</label>
                                        </td>
                                        <td><button type="button" @click="toggle(openRaw, i)" class="w-7 h-7 rounded-lg text-ink/45 hover:bg-canvas hover:text-ink" :aria-expanded="openRaw.includes(i)" aria-label="{{ __('plans.raw.details') }}"><i class="fa-solid fa-chevron-down text-[10px] transition" :class="openRaw.includes(i) && 'rotate-180'"></i></button></td>
                                        <td x-show="editMode" x-cloak><button type="button" @click="plan.raw.splice(i, 1); openRaw = []" class="text-rose/50 hover:text-rose" aria-label="{{ __('plans.raw.remove') }}"><i class="fa-solid fa-trash text-xs"></i></button></td>
                                    </tr>
                                    <tr x-show="openRaw.includes(i)" x-cloak>
                                        <td colspan="8" class="bg-canvas/60">
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 py-1">
                                                @foreach (__('plans.raw.fields') as $field => [$label, $hint])
                                                    <label @class(['block', 'md:col-span-2' => $field === 'hazards'])>
                                                        <span class="text-[10px] font-extrabold text-ink/45">{{ $label }}</span>
                                                        <textarea x-model="r.{{ $field }}" :disabled="!editMode" rows="2" maxlength="2000" :placeholder="editMode ? @js($hint) : @js(__('plans.raw.site'))" class="mt-0.5 w-full text-[12.5px] leading-relaxed text-ink/80 bg-transparent outline-none resize-none disabled:cursor-default placeholder:text-ink/30" :class="editMode && 'border border-black/10 rounded-md px-2 py-1 bg-white'"></textarea>
                                                    </label>
                                                @endforeach
                                                <div x-show="editMode" x-cloak class="md:col-span-2">
                                                    <p class="text-[10px] font-extrabold text-ink/45 mb-1">{{ __('plans.raw.allergens') }}</p>
                                                    <div class="flex flex-wrap gap-1.5">
                                                        <template x-for="(label, a) in allergens" :key="a">
                                                            <button type="button" @click="toggle(r.allergens, a)" class="badge border transition" :class="r.allergens.includes(a) ? 'bg-rose text-white border-rose' : 'bg-white text-ink/55 border-black/10 hover:border-rose/40'" x-text="label"></button>
                                                        </template>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </template>
                            <tbody x-show="!plan.raw.length"><tr><td colspan="8" class="text-center text-ink/40 py-6">{{ __('plans.raw.empty') }}<span x-show="!editMode">{{ __('plans.raw.empty_hint') }}</span>.</td></tr></tbody>
                        </table>
                    </div>
                    <div x-show="editMode" x-cloak class="flex flex-wrap items-center gap-2">
                        <select @change="addRawFromLibrary($event.target.value); $event.target.value = ''" class="border border-black/10 rounded-lg px-2.5 py-1.5 bg-white outline-none text-xs font-bold text-brand-deep max-w-full">
                            <option value="">{{ __('plans.raw.from_library') }}</option>
                            <template x-for="m in library" :key="m.key"><option :value="m.key" x-text="m.name + ' — ' + m.nature"></option></template>
                        </select>
                        <button type="button" @click="addRawBlank()" class="text-xs font-bold text-brand-deep hover:text-ink"><i class="fa-solid fa-plus"></i> {{ __('plans.raw.blank') }}</button>
                        <button type="button" @click="restoreRaw()" class="ms-auto text-xs font-bold text-ink/45 hover:text-rose"><i class="fa-solid fa-rotate-left"></i> {{ __('plans.raw.restore') }}</button>
                    </div>
                </div>

                {{-- 03 flow --}}
                <div x-show="section === 'flow'" x-cloak class="space-y-4">
                    @include('admin.haccp.product-plans.flow')
                </div>

                {{-- 04 methodology (fixed) --}}
                <div x-show="section === 'method'" x-cloak class="space-y-6">
                    <div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.method.title') }}</h3><span class="badge bg-teal-soft text-teal-deep">HACCP-04 · {{ __('plans.fixed') }}</span></div>
                    <p class="text-xs text-ink/50">{{ __('plans.method.intro') }}</p>
                    @include('admin.haccp.product-plans.ref-table', ['key' => 'method'])
                    <div>
                        <p class="text-xs font-extrabold text-ink/60 mb-2">{{ __('plans.method.decision_tree') }}</p>
                        @include('admin.haccp.product-plans.ref-table', ['key' => 'decision'])
                    </div>
                </div>

                {{-- 05 hazard analysis --}}
                <div x-show="section === 'hazards'" x-cloak class="space-y-4">
                    @include('admin.haccp.product-plans.hazards')
                </div>

                {{-- 06 decision --}}
                <div x-show="section === 'decision'" x-cloak class="space-y-4">
                    <div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.decision.title') }}</h3><span class="badge bg-rose-soft text-rose-deep">HACCP-06 · {{ __('plans.specific') }}</span></div>
                    <p class="text-xs text-ink/50">{{ __('plans.decision.intro') }}</p>
                    <div class="overflow-x-auto rounded-xl border border-black/[0.06]">
                        <table class="plan-table">
                            <thead><tr>@foreach (__('plans.decision.columns') as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                            <tbody>
                                <template x-for="(h, i) in sortedHazards.filter(h => h.cls === 'CCP' || h.cls === 'OPRP')" :key="h.id">
                                    <tr>
                                        <td class="font-mono text-ink/40" x-text="i + 1"></td>
                                        <td class="font-semibold whitespace-nowrap" x-text="stageName(h.stage)"></td>
                                        <td class="min-w-[220px]" x-text="hazardName(h.hazard)"></td>
                                        <td>{{ __('plans.decision.yes') }}</td>
                                        <td>{{ __('plans.decision.yes') }}</td>
                                        <td x-text="h.cls === 'CCP' ? @js(__('plans.decision.yes')) : @js(__('plans.decision.no'))"></td>
                                        <td x-text="h.cls === 'CCP' ? '—' : @js(__('plans.decision.yes'))"></td>
                                        <td><span class="badge" :class="h.cls === 'CCP' ? 'bg-rose-soft text-rose-deep' : 'bg-amber-soft text-amber-deep'" x-text="h.cls"></span></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- 07 CCP / 08 OPRP --}}
                <div x-show="section === 'ccp'" x-cloak class="space-y-4">
                    @include('admin.haccp.product-plans.ccp')
                </div>
                <div x-show="section === 'oprp'" x-cloak class="space-y-4">
                    @include('admin.haccp.product-plans.oprp')
                </div>

                {{-- PRP matrix (fixed) --}}
                <div x-show="section === 'prp'" x-cloak class="space-y-4">
                    <div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.prp.title') }}</h3><span class="badge bg-teal-soft text-teal-deep">ISO 22002 · {{ __('plans.fixed') }}</span></div>
                    <p class="text-xs text-ink/50">{{ __('plans.prp.intro') }}</p>
                    <div class="overflow-x-auto rounded-xl border border-black/[0.06]">
                        <table class="plan-table">
                            <thead><tr><th>#</th><th>{{ __('library.columns.name') }}</th><th>{{ __('library.columns.controls') }}</th><th>{{ __('library.columns.frequency') }}</th><th>{{ __('plans.prp.owner') }}</th><th>{{ __('plans.prp.record') }}</th></tr></thead>
                            <tbody>
                                @foreach ($refs['prp'] ?? [] as $row)
                                    <tr>
                                        <td class="font-mono text-ink/40">{{ $loop->iteration }}</td>
                                        <td class="font-semibold whitespace-nowrap">{{ $cell($row, 'name') }}</td>
                                        <td>{{ $cell($row, 'controls') }}</td>
                                        <td>{{ $cell($row, 'frequency') }}</td>
                                        <td>{{ __('plans.prp.owner_value') }}</td>
                                        <td class="font-mono text-[11px]">{{ __('plans.prp.record_value', ['code' => sprintf('PRP-%02d', $loop->iteration)]) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- 09 monitoring log / 11 deviation (fixed blank forms) --}}
                @foreach (['monitor' => ['HACCP-09', 10], 'deviation' => ['HACCP-11', 6]] as $key => [$code, $blankRows])
                    <div x-show="section === '{{ $key }}'" x-cloak class="space-y-4">
                        <div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.'.$key.'.title') }}</h3><span class="badge bg-teal-soft text-teal-deep">{{ $code }} · {{ __('plans.fixed_form') }}</span></div>
                        @if ($key === 'monitor')
                            <p class="text-xs text-ink/50">{{ __('plans.monitor.intro') }}</p>
                        @else
                            <div class="rounded-xl bg-rose-soft border border-rose/15 p-3.5"><p class="text-xs text-rose-deep leading-relaxed"><i class="fa-solid fa-ban"></i> {{ __('plans.deviation.warning') }}</p></div>
                        @endif
                        <div class="overflow-x-auto rounded-xl border border-black/[0.06]">
                            <table class="plan-table">
                                <thead><tr>@foreach ($refs[$key] ?? [] as $column)<th>{{ $cell($column, 'label') }}</th>@endforeach</tr></thead>
                                <tbody>
                                    @for ($row = 0; $row < $blankRows; $row++)
                                        <tr>@foreach ($refs[$key] ?? [] as $column)<td>&nbsp;</td>@endforeach</tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach

                {{-- 10 verification (fixed) --}}
                <div x-show="section === 'verify'" x-cloak class="space-y-4">
                    <div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.verify.title') }}</h3><span class="badge bg-teal-soft text-teal-deep">HACCP-10 · {{ __('plans.fixed') }}</span></div>
                    <p class="text-xs text-ink/50">{{ __('plans.verify.intro') }}</p>
                    @include('admin.haccp.product-plans.ref-table', ['key' => 'verify'])
                </div>
            </div>
        </div>

        <div x-show="toastMsg" x-cloak x-transition x-text="toastMsg" class="fixed bottom-5 inset-x-0 mx-auto w-fit px-4 py-2.5 rounded-lg bg-ink text-white text-xs font-bold shadow-card z-50" role="status"></div>
    </div>

    @include('admin.haccp.product-plans.script')
</x-layouts.admin>
