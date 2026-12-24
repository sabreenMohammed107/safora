{{--
    The raw-material library (RawMaterialLibrary::catalogue()) as read-only cards with search and filters
    (category, role, allergen, halal certificate). Expects $materials, $categories (key → nature) and
    $productNames (product code → name).
--}}
@php
    use App\Services\Haccp\RawMaterialLibrary;

    $roleStyles = [
        'ingredient' => ['bg-emerald-soft text-emerald-deep', 'fa-wheat-awn'],
        'additive' => ['bg-amber-soft text-amber-deep', 'fa-flask'],
        'aid' => ['bg-teal-soft text-teal-deep', 'fa-gears'],
        'culture' => ['bg-brand-soft text-brand-deep', 'fa-bacteria'],
    ];
    $typeCounts = array_count_values(array_column($materials, 'type'));
    $roleCounts = array_count_values(array_column($materials, 'role'));
    $allergenCounts = array_count_values(array_merge(...array_column($materials, 'allergens')));
    $meta = array_map(fn (array $material): array => [
        'search' => $material['key'].' '.$material['name'].' '.$material['nature'],
        'type' => $material['type'],
        'role' => $material['role'],
        'allergens' => $material['allergens'],
        'halal' => $material['halal'],
    ], $materials);
    $stats = [
        'materials' => [count($materials), 'text-ink'],
        'categories' => [count($categories), 'text-teal-deep'],
        'allergens' => [count(array_filter($materials, fn (array $material): bool => $material['allergens'] !== [])), 'text-rose-deep'],
        'halal' => [count(array_filter($materials, fn (array $material): bool => $material['halal'])), 'text-amber-deep'],
        'unused' => [count(array_filter($materials, fn (array $material): bool => $material['products'] === [])), 'text-ink/50'],
    ];
@endphp

<x-layouts.admin :title="__('haccp.raw_materials.title')" eyebrow="HACCP COMMAND CENTER · RAW MATERIALS" :heading="__('haccp.raw_materials.title')" :intro="__('haccp.raw_materials.intro')">
    <x-slot:breadcrumbs>
        <span class="font-bold text-ink">{{ __('admin.nav.haccp_center') }}</span>
        <span class="text-ink/30">/</span>
        <span>{{ __('admin.nav.raw_materials') }}</span>
    </x-slot:breadcrumbs>

    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        @foreach ($stats as $key => [$value, $color])
            <div class="card px-4 py-3">
                <p class="text-[11px] font-bold text-ink/65">{{ __('haccp.raw_materials.stats.'.$key) }}</p>
                <p class="font-mono text-2xl font-bold mt-0.5 {{ $color }}">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div x-data="{
             q: '',
             type: '',
             role: '',
             allergen: '',
             halal: false,
             items: @js($meta),
             fold(text) {
                 return String(text).toLowerCase()
                     .replace(/[\u064B-\u0652\u0640]/g, '')
                     .replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
             },
             match(item) {
                 return (this.type === '' || item.type === this.type)
                     && (this.role === '' || item.role === this.role)
                     && (this.allergen === '' || item.allergens.includes(this.allergen))
                     && (! this.halal || item.halal)
                     && (this.q.trim() === '' || this.fold(item.search).includes(this.fold(this.q.trim())));
             },
             shown() { return this.items.filter(item => this.match(item)).length; },
             get filtered() { return this.q !== '' || this.type !== '' || this.role !== '' || this.allergen !== '' || this.halal; },
             reset() { this.q = ''; this.type = ''; this.role = ''; this.allergen = ''; this.halal = false; },
         }" class="space-y-4">
        <section class="card p-4 space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2 flex-1 min-w-60">
                    <i class="fa-solid fa-magnifying-glass text-ink/40 text-xs"></i>
                    <input type="search" x-model="q" @keydown.escape.stop="q = ''" placeholder="{{ __('haccp.raw_materials.search') }}" aria-label="{{ __('haccp.raw_materials.search') }}" autocomplete="off"
                           class="bg-transparent outline-none text-[13px] w-full min-w-0 placeholder:text-ink/40">
                </label>
                <select x-model="type" class="fld w-auto! text-[13px]" aria-label="{{ __('haccp.raw_materials.all_categories') }}">
                    <option value="">{{ __('haccp.raw_materials.all_categories') }}</option>
                    @foreach (collect($categories)->sort() as $key => $nature)
                        <option value="{{ $key }}">{{ $nature }} ({{ $typeCounts[$key] ?? 0 }})</option>
                    @endforeach
                </select>
                <select x-model="allergen" class="fld w-auto! text-[13px]" aria-label="{{ __('haccp.raw_materials.allergen_filter') }}">
                    <option value="">{{ __('haccp.raw_materials.allergen_filter') }}: {{ __('haccp.raw_materials.any_allergen') }}</option>
                    @foreach (RawMaterialLibrary::ALLERGENS as $code)
                        @if (isset($allergenCounts[$code]))
                            <option value="{{ $code }}">{{ __('plans.allergens.'.$code) }} ({{ $allergenCounts[$code] }})</option>
                        @endif
                    @endforeach
                </select>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-[12.5px]">
                <button type="button" @click="role = ''" class="pill transition" :class="role === '' ? 'bg-ink text-white' : 'bg-canvas text-ink/70 hover:bg-black/5'">{{ __('haccp.raw_materials.all_roles') }}</button>
                @foreach ($roleStyles as $role => [$style, $icon])
                    <button type="button" @click="role = role === '{{ $role }}' ? '' : '{{ $role }}'" class="pill transition"
                            :class="role === '{{ $role }}' ? 'bg-ink text-white' : 'bg-canvas text-ink/70 hover:bg-black/5'">
                        <i class="fa-solid {{ $icon }}"></i> {{ __('plans.raw.roles.'.$role) }} <span class="font-mono opacity-60">{{ $roleCounts[$role] ?? 0 }}</span>
                    </button>
                @endforeach
                <label class="ms-2 inline-flex items-center gap-1.5 font-bold text-ink/70 cursor-pointer">
                    <input type="checkbox" x-model="halal" class="accent-brand"> {{ __('haccp.raw_materials.halal_only') }}
                </label>
                <span class="ms-auto font-mono text-ink/50" x-text="@js(__('haccp.raw_materials.shown', ['shown' => '__S__', 'total' => count($materials)])).replace('__S__', shown())"></span>
                <button type="button" x-show="filtered" x-cloak @click="reset()" class="font-bold text-brand-deep hover:underline">
                    <i class="fa-solid fa-xmark"></i> {{ __('haccp.raw_materials.reset') }}
                </button>
            </div>
        </section>

        <p class="text-[12px] text-ink/55"><i class="fa-solid fa-circle-info"></i> {{ __('haccp.raw_materials.read_only') }}</p>

        <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3 items-start">
            @foreach ($materials as $index => $material)
                @php
                    [$roleStyle, $roleIcon] = $roleStyles[$material['role']] ?? $roleStyles['ingredient'];
                @endphp
                <article x-show="match(items[{{ $index }}])" class="card p-4 flex flex-col gap-3">
                    <header class="flex items-start gap-3">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $roleStyle }}"><i class="fa-solid {{ $roleIcon }}"></i></span>
                        <div class="min-w-0 flex-1">
                            <h3 class="font-extrabold leading-snug text-ink">{{ $material['name'] }}</h3>
                            <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11.5px]">
                                <span class="font-mono text-ink/45" dir="ltr">{{ $material['key'] }}</span>
                                <span class="text-ink/30">·</span>
                                <span class="font-bold text-ink/65">{{ $material['nature'] }}</span>
                            </p>
                        </div>
                        <span class="pill shrink-0 {{ $roleStyle }}">{{ __('plans.raw.roles.'.$material['role']) }}</span>
                    </header>

                    <div class="flex flex-wrap gap-1.5 text-[11.5px]">
                        @forelse ($material['allergens'] as $code)
                            <span class="pill bg-rose-soft text-rose-deep"><i class="fa-solid fa-triangle-exclamation"></i> {{ __('plans.allergens.'.$code) }}</span>
                        @empty
                            <span class="pill bg-black/5 text-ink/50"><i class="fa-solid fa-check"></i> {{ __('haccp.raw_materials.no_allergens') }}</span>
                        @endforelse
                        @if ($material['halal'])
                            <span class="pill bg-amber-soft text-amber-deep"><i class="fa-solid fa-certificate"></i> {{ __('haccp.raw_materials.halal') }}</span>
                        @endif
                    </div>

                    <details class="group rounded-lg bg-canvas text-[12.5px]">
                        <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-2 font-bold text-ink/75">
                            <i class="fa-solid fa-clipboard-list text-brand-deep"></i> {{ __('haccp.raw_materials.details') }}
                            <i class="fa-solid fa-chevron-down ms-auto text-[10px] transition group-open:rotate-180"></i>
                        </summary>
                        <dl class="space-y-2 px-3 pb-3">
                            @foreach (['hazards', 'storage', 'spec'] as $field)
                                <div>
                                    <dt class="text-[11px] font-extrabold text-ink/50">{{ __('plans.raw.fields.'.$field)[0] }}</dt>
                                    <dd class="mt-0.5 leading-relaxed text-ink/80">{{ $material[$field] !== '' ? $material[$field] : '—' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </details>

                    <footer class="mt-auto border-t border-black/5 pt-2.5 text-[12px]">
                        @if ($material['products'] === [])
                            <span class="font-bold text-ink/45"><i class="fa-solid fa-box-open"></i> {{ trans_choice('haccp.raw_materials.used_in', 0) }}</span>
                        @else
                            <details>
                                <summary class="flex cursor-pointer list-none items-center gap-2 font-bold text-teal-deep">
                                    <i class="fa-solid fa-boxes-stacked"></i> {{ trans_choice('haccp.raw_materials.used_in', count($material['products']), ['count' => count($material['products'])]) }}
                                    <span class="ms-auto text-[11px] text-ink/45">{{ __('haccp.raw_materials.show_products') }}</span>
                                </summary>
                                <ul class="mt-2 max-h-44 space-y-1 overflow-y-auto pe-1">
                                    @foreach ($material['products'] as $code)
                                        <li>
                                            @if (isset($productNames[$code]))
                                                <a href="{{ route('admin.haccp.product-plans.show', $code) }}" class="flex items-center gap-2 rounded-md px-2 py-1 hover:bg-canvas">
                                                    <span class="font-mono text-[10.5px] text-ink/45" dir="ltr">{{ $code }}</span>
                                                    <span class="truncate text-ink/80">{{ $productNames[$code] }}</span>
                                                </a>
                                            @else
                                                <span class="block px-2 py-1 font-mono text-[10.5px] text-ink/40" dir="ltr">{{ $code }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </footer>
                </article>
            @endforeach
        </div>

        <div x-show="shown() === 0" x-cloak class="card p-10 text-center text-ink/55">
            <i class="fa-solid fa-magnifying-glass-minus text-2xl"></i>
            <p class="mt-2 font-bold">{{ __('haccp.raw_materials.none') }}</p>
        </div>
    </div>
</x-layouts.admin>
