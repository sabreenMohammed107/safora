{{--
    PRP groups ↔ client sectors (many to many), edited as one matrix: a column per group, a row per sector.
    Expects $groups (HaccpProgramGroup with sectors + programs_count) and $sectors.
--}}
@php
    use App\Models\HaccpProgramGroup;

    $initial = old('links') !== null
        ? collect((array) old('links'))->map(fn ($ids): array => array_map('intval', (array) $ids))->all()
        : $groups->mapWithKeys(fn (HaccpProgramGroup $group): array => [$group->id => $group->sectors->modelKeys()])->all();

    foreach ($groups as $group) {
        $initial[$group->id] ??= [];
    }
@endphp

<x-layouts.admin :title="__('haccp.program_sectors.title')" eyebrow="HACCP COMMAND CENTER · PRPs" :heading="__('haccp.program_sectors.title')" :intro="__('haccp.program_sectors.intro')">
    <x-slot:breadcrumbs>
        <span class="font-bold text-ink">{{ __('admin.nav.haccp_center') }}</span>
        <span class="text-ink/30">/</span>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-brand-deep">{{ __('admin.nav.prp') }}</a>
        <span class="text-ink/30">/</span>
        <span>{{ __('admin.nav.prp_sectors') }}</span>
    </x-slot:breadcrumbs>

    @if ($groups->isEmpty() || $sectors->isEmpty())
        <div class="card p-10 text-center text-ink/60">{{ __('haccp.program_sectors.empty') }}</div>
    @else
        <form method="POST" action="{{ route('admin.haccp.program-sectors.update') }}"
              x-data="{
                  links: @js((object) $initial),
                  saved: '',
                  q: '',
                  groupIds: @js($groups->modelKeys()),
                  sectorIds: @js($sectors->modelKeys()),
                  init() { this.saved = this.snapshot(); },
                  snapshot() { return JSON.stringify(this.groupIds.map(id => [...this.links[id]].sort((a, b) => a - b))); },
                  get dirty() { return this.snapshot() !== this.saved; },
                  has(group, sector) { return this.links[group].includes(sector); },
                  total() { return this.groupIds.reduce((sum, id) => sum + this.links[id].length, 0); },
                  groupsWithout() { return this.groupIds.filter(id => this.links[id].length === 0).length; },
                  sectorsWithout() { return this.sectorIds.filter(sector => ! this.groupIds.some(id => this.has(id, sector))).length; },
                  sectorCount(sector) { return this.groupIds.filter(id => this.has(id, sector)).length; },
                  toggleColumn(group) {
                      this.links[group] = this.links[group].length === this.sectorIds.length ? [] : [...this.sectorIds];
                  },
                  toggleRow(sector) {
                      const all = this.groupIds.every(id => this.has(id, sector));
                      this.groupIds.forEach(id => {
                          this.links[id] = all ? this.links[id].filter(s => s !== sector) : [...new Set([...this.links[id], sector])];
                      });
                  },
              }"
              @submit="saved = snapshot()"
              class="space-y-5">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                <div class="card px-4 py-3">
                    <p class="text-[11px] font-bold text-ink/65">{{ __('haccp.program_sectors.groups') }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5 text-ink">{{ $groups->count() }}</p>
                </div>
                <div class="card px-4 py-3">
                    <p class="text-[11px] font-bold text-ink/65">{{ __('haccp.program_sectors.sectors') }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5 text-teal-deep">{{ $sectors->count() }}</p>
                </div>
                <div class="card px-4 py-3">
                    <p class="text-[11px] font-bold text-ink/65">{{ __('haccp.program_sectors.linked') }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5 text-emerald" x-text="total()">0</p>
                </div>
                <div class="card px-4 py-3">
                    <p class="text-[11px] font-bold text-ink/65">{{ __('haccp.program_sectors.unlinked_groups') }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5" :class="groupsWithout() ? 'text-amber-deep' : 'text-ink/40'" x-text="groupsWithout()">0</p>
                </div>
                <div class="card px-4 py-3">
                    <p class="text-[11px] font-bold text-ink/65">{{ __('haccp.program_sectors.unlinked_sectors') }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5" :class="sectorsWithout() ? 'text-amber-deep' : 'text-ink/40'" x-text="sectorsWithout()">0</p>
                </div>
            </div>

            <section class="card overflow-hidden">
                <div class="p-5 border-b border-black/5 flex flex-wrap items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <h2 class="font-extrabold"><i class="fa-solid fa-diagram-project text-brand-deep"></i> {{ __('haccp.program_sectors.matrix') }}</h2>
                        <p class="text-[12.5px] text-ink/60 mt-1">{{ __('haccp.program_sectors.matrix_hint') }}</p>
                    </div>
                    <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2 w-full sm:w-64">
                        <i class="fa-solid fa-magnifying-glass text-ink/50 text-xs"></i>
                        <input x-model="q" placeholder="{{ __('haccp.program_sectors.search') }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/40">
                    </label>
                </div>

                @if ($errors->any())
                    <div class="mx-5 mt-4 rounded-lg bg-rose-soft text-rose-deep text-[12.5px] px-3 py-2">
                        <ul class="list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <div class="overflow-x-auto">
                    <table class="w-full text-sm border-separate border-spacing-0">
                        <thead>
                            <tr>
                                <th class="sticky start-0 z-10 bg-white border-b border-black/5 px-4 py-3 text-start text-[11px] font-extrabold text-ink/55 min-w-56">{{ __('haccp.program_sectors.sector') }}</th>
                                @foreach ($groups as $group)
                                    <th class="border-b border-black/5 px-2 py-3 align-bottom min-w-28">
                                        <button type="button" @click="toggleColumn({{ $group->id }})"
                                                title="{{ __('haccp.program_sectors.toggle_column', ['name' => $group->label]) }}"
                                                class="w-full rounded-lg px-2 py-2 text-center transition hover:bg-canvas">
                                            <span class="mx-auto grid size-9 place-items-center rounded-xl bg-brand-soft text-brand-deep"><i class="fa-solid {{ $group->icon }}"></i></span>
                                            <span class="mt-1.5 block text-[12px] font-extrabold leading-tight text-ink">{{ $group->label }}</span>
                                            <span class="mt-0.5 block text-[10.5px] font-semibold text-ink/45">{{ __('haccp.program_sectors.programs', ['count' => $group->programs_count]) }}</span>
                                            <span class="mt-1 inline-block rounded-full px-2 font-mono text-[10.5px] font-bold"
                                                  :class="links[{{ $group->id }}].length ? 'bg-emerald-soft text-emerald-deep' : 'bg-amber-soft text-amber-deep'"
                                                  x-text="links[{{ $group->id }}].length + ' / ' + sectorIds.length"></span>
                                        </button>
                                    </th>
                                @endforeach
                            </tr>
                            {{-- «Select all» per column (no name: not posted, it only fills the column). --}}
                            <tr class="bg-canvas/70">
                                <th class="sticky start-0 z-10 bg-canvas border-b border-black/5 px-4 py-2 text-start text-[12px] font-extrabold text-ink/70">
                                    <i class="fa-solid fa-check-double text-emerald-deep"></i> {{ __('haccp.program_sectors.select_all') }}
                                </th>
                                @foreach ($groups as $group)
                                    <th class="border-b border-black/5 py-2 text-center">
                                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-md px-2 py-1 text-[11px] font-bold text-ink/60 hover:bg-white">
                                            <input type="checkbox" class="size-4 accent-emerald"
                                                   aria-label="{{ __('haccp.program_sectors.toggle_column', ['name' => $group->label]) }}"
                                                   :checked="links[{{ $group->id }}].length === sectorIds.length"
                                                   :indeterminate="links[{{ $group->id }}].length > 0 && links[{{ $group->id }}].length < sectorIds.length"
                                                   @change="links[{{ $group->id }}] = $event.target.checked ? [...sectorIds] : []">
                                            {{ __('haccp.program_sectors.all') }}
                                        </label>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sectors as $sector)
                                @php
                                    $search = mb_strtolower($sector->key.' '.$sector->getTranslation('name', 'ar', false).' '.$sector->getTranslation('name', 'en', false));
                                @endphp
                                <tr x-show="! q || @js($search).includes(q.toLowerCase())" class="group/row">
                                    <th scope="row" class="sticky start-0 z-10 bg-white group-hover/row:bg-canvas border-b border-black/5 px-4 py-2 text-start font-normal">
                                        <button type="button" @click="toggleRow({{ $sector->id }})"
                                                title="{{ __('haccp.program_sectors.toggle_row', ['name' => $sector->name]) }}"
                                                class="flex w-full items-center gap-2 text-start">
                                            <span class="font-mono text-[10.5px] text-ink/45">{{ $sector->key }}</span>
                                            <span class="font-bold text-ink">{{ $sector->name }}</span>
                                            @unless ($sector->active)
                                                <span class="pill bg-black/5 text-ink/50">{{ __('haccp.program_sectors.inactive') }}</span>
                                            @endunless
                                            <span class="ms-auto rounded-full px-1.5 font-mono text-[10.5px] font-bold"
                                                  :class="sectorCount({{ $sector->id }}) ? 'text-emerald-deep' : 'text-amber-deep'"
                                                  x-text="sectorCount({{ $sector->id }})"></span>
                                        </button>
                                    </th>
                                    @foreach ($groups as $group)
                                        <td class="border-b border-black/5 text-center group-hover/row:bg-canvas"
                                            :class="has({{ $group->id }}, {{ $sector->id }}) && 'bg-emerald-soft/60'">
                                            <label class="flex h-10 cursor-pointer items-center justify-center">
                                                <input type="checkbox" name="links[{{ $group->id }}][]" value="{{ $sector->id }}"
                                                       x-model.number="links[{{ $group->id }}]"
                                                       aria-label="{{ $group->label }} · {{ $sector->name }}"
                                                       class="size-4 accent-emerald">
                                            </label>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="sticky bottom-0 flex flex-wrap items-center gap-3 border-t border-black/5 bg-white/95 px-5 py-3 backdrop-blur">
                    <span x-show="dirty" x-cloak class="text-[12.5px] font-bold text-amber-deep"><i class="fa-solid fa-circle-exclamation"></i> {{ __('haccp.program_sectors.unsaved') }}</span>
                    <button type="submit" class="btn-primary ms-auto"><i class="fa-solid fa-floppy-disk"></i> {{ __('haccp.program_sectors.save') }}</button>
                </div>
            </section>
        </form>
    @endif
</x-layouts.admin>
