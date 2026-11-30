@php use App\Enums\RequestStatus; @endphp

{{-- Product requests (11_ClientCenter.html, requests): the list, and a form for a product that is not in the catalogue. --}}
<x-layouts.portal :title="__('requests.portal.title')">
    <section class="card p-5" x-data="{ open: {{ $errors->any() ? 'true' : 'false' }} || location.hash === '#new' }">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="font-extrabold">{{ __('requests.portal.title') }}</h1>
                <p class="text-[12px] text-ink/65 mt-0.5">{{ __('requests.portal.lead') }}</p>
            </div>
            @can('product_requests.create')
                <button type="button" @click="open = !open" class="px-4 py-2 rounded-lg bg-brand text-ink hover:bg-brand-deep hover:text-white text-xs font-bold"><i class="fa-solid fa-plus"></i> {{ __('requests.portal.new_button') }}</button>
            @endcan
        </div>

        @can('product_requests.create')
            <div id="new" x-show="open" x-cloak class="mt-4 rounded-xl border border-black/10 p-4">
                <h2 class="font-extrabold text-[14px]">{{ __('requests.portal.new') }}</h2>
                @if ($branch)
                    @php
                        $viewer = auth('client')->user();
                        $canPick = $viewer->can('products.manage');
                    @endphp
                    <p class="text-[12px] text-ink/60 mt-1">{{ __('requests.portal.for_branch', ['branch' => $branch->name]) }}</p>
                    {{-- Before a request: the name is looked up in SAFORA's whole catalogue (portal.products.catalog); a match can be
                         taken straight into the branch (portal.products.adopt), adding its sector first for an owner. --}}
                    <div x-data="catalogCheck(@js(route('portal.products.catalog')), @js((string) old('name', '')))">
                    <form method="POST" action="{{ route('portal.products.adopt') }}" x-ref="adoptForm" class="hidden">
                        @csrf
                        <input type="hidden" name="product" x-ref="adoptCode">
                    </form>
                    <form method="POST" action="{{ route('portal.product-requests.store') }}" class="mt-3 grid sm:grid-cols-2 gap-3">
                        @csrf
                        <label class="block">
                            <span class="lbl">{{ __('requests.fields.name') }} <span class="text-rose-deep">*</span></span>
                            <input name="name" x-model="name" value="{{ old('name') }}" maxlength="120" required autocomplete="off" class="fld">
                            @error('name')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('requests.fields.sector') }} <span class="text-rose-deep">*</span></span>
                            <select name="sector_id" required class="fld">
                                <option value="">—</option>
                                @foreach ($sectors as $sector)
                                    <option value="{{ $sector->id }}" @selected((int) old('sector_id') === $sector->id)>{{ $sector->name }}</option>
                                @endforeach
                            </select>
                            @error('sector_id')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('requests.fields.description') }} <span class="text-rose-deep">*</span></span>
                            <textarea name="description" rows="3" maxlength="1000" required class="fld">{{ old('description') }}</textarea>
                            @error('description')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('requests.fields.reason') }} <span class="text-rose-deep">*</span></span>
                            <textarea name="reason" rows="2" maxlength="1000" required class="fld">{{ old('reason') }}</textarea>
                            @error('reason')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <div x-show="results.length" x-cloak role="status" class="sm:col-span-2 rounded-xl border-2 border-emerald/40 bg-emerald-soft/50 p-3">
                            <p class="font-extrabold text-[13.5px] text-emerald-deep"><i class="fa-solid fa-circle-check"></i> {{ __('requests.portal.catalog_title') }}</p>
                            <p class="text-[12px] text-ink/65 mt-0.5">{{ __('requests.portal.catalog_intro') }}</p>
                            <ul class="mt-2 space-y-1.5">
                                <template x-for="item in results" :key="item.code">
                                    <li class="flex flex-wrap items-center gap-2 rounded-lg bg-white border border-black/5 px-3 py-2 text-[12.5px]">
                                        <span class="min-w-0 flex-1">
                                            <span class="font-bold" x-text="item.name"></span>
                                            <span class="text-[11px] text-ink/50" dir="ltr" x-show="item.name_en && item.name_en !== item.name" x-text="item.name_en"></span>
                                            <span class="block text-[11px] text-ink/60">
                                                <i class="fa-solid fa-layer-group text-[9px]"></i> <span x-text="item.sector.name"></span> ·
                                                <span class="font-bold" :class="item.status === 'addable' ? 'text-amber-deep' : 'text-emerald-deep'" x-text="labels[item.status]"></span>
                                            </span>
                                        </span>
                                        <template x-if="item.status === 'in_branch'">
                                            <a :href="productsUrl(item)" class="shrink-0 px-2.5 py-1.5 rounded-lg border border-black/10 text-[11.5px] font-bold hover:bg-canvas"><i class="fa-solid fa-eye"></i> {{ __('requests.portal.catalog_view') }}</a>
                                        </template>
                                        <template x-if="item.status === 'allowed'">
                                            @if ($canPick)
                                                <button type="button" @click="adopt(item)" class="shrink-0 px-2.5 py-1.5 rounded-lg bg-emerald text-white text-[11.5px] font-bold hover:bg-emerald-deep"><i class="fa-solid fa-check"></i> {{ __('requests.portal.catalog_pick') }}</button>
                                            @else
                                                <a :href="productsUrl(item)" class="shrink-0 px-2.5 py-1.5 rounded-lg border border-black/10 text-[11.5px] font-bold hover:bg-canvas"><i class="fa-solid fa-eye"></i> {{ __('requests.portal.catalog_view') }}</a>
                                            @endif
                                        </template>
                                        <template x-if="item.status === 'addable'">
                                            @if ($canPick && $viewer->isOwner())
                                                <button type="button" @click="adopt(item)" class="shrink-0 px-2.5 py-1.5 rounded-lg bg-brand text-ink text-[11.5px] font-bold hover:bg-brand-deep hover:text-white"><i class="fa-solid fa-plus"></i> {{ __('requests.portal.catalog_add_sector') }}</button>
                                            @else
                                                <span class="shrink-0 text-[11px] text-ink/60">{{ __('requests.portal.catalog_ask_owner') }}</span>
                                            @endif
                                        </template>
                                    </li>
                                </template>
                            </ul>
                            <p class="mt-2 text-[11.5px] text-ink/60"><i class="fa-solid fa-circle-info"></i> {{ __('requests.portal.catalog_continue') }}</p>
                        </div>
                        <div class="sm:col-span-2 flex items-center justify-end gap-3">
                            <span x-show="loading" x-cloak class="text-[11.5px] text-ink/55"><i class="fa-solid fa-spinner fa-spin"></i> {{ __('requests.portal.catalog_checking') }}</span>
                            <button type="submit" class="btn-primary"><i class="fa-solid fa-paper-plane"></i> {{ __('requests.portal.submit') }}</button>
                        </div>
                    </form>
                    </div>

                    @once
                        <script>
                            /** Looks the typed product name up in SAFORA's catalogue (every sector) while the request form is filled. */
                            window.catalogCheck = (catalogUrl, initial) => ({
                                name: initial,
                                results: [],
                                loading: false,
                                timer: null,
                                seq: 0,
                                labels: @js(['in_branch' => __('requests.portal.catalog_status.in_branch'), 'allowed' => __('requests.portal.catalog_status.allowed'), 'addable' => __('requests.portal.catalog_status.addable')]),
                                productsIndex: @js(route('portal.products.index')),

                                init() {
                                    this.$watch('name', () => this.lookup());
                                    this.lookup();
                                },

                                lookup() {
                                    clearTimeout(this.timer);
                                    const query = (this.name ?? '').trim();
                                    const id = ++this.seq;

                                    if (window.normalizeSearch(query).length < 2) {
                                        this.results = [];
                                        this.loading = false;
                                        return;
                                    }

                                    this.loading = true;
                                    this.timer = setTimeout(async () => {
                                        let results = [];

                                        try {
                                            const response = await fetch(catalogUrl + '?' + new URLSearchParams({ q: query, limit: 5 }), { headers: { Accept: 'application/json' } });
                                            results = response.ok ? (await response.json()).results : [];
                                        } catch (error) {
                                            results = [];
                                        }

                                        if (id === this.seq) {
                                            this.results = results;
                                            this.loading = false;
                                        }
                                    }, 350);
                                },

                                productsUrl(item) {
                                    return this.productsIndex + '?' + new URLSearchParams({ sector: item.sector.key, q: item.name_ar });
                                },

                                adopt(item) {
                                    this.$refs.adoptCode.value = item.code;
                                    this.$refs.adoptForm.submit();
                                },
                            });
                        </script>
                    @endonce
                @else
                    <p class="text-[12.5px] text-ink/60 mt-2">{{ __('requests.portal.choose_branch') }}</p>
                @endif
            </div>
        @endcan

            <ul class="mt-3 space-y-1.5">
                @forelse ($requests as $request)
                    <li class="rounded-lg bg-canvas px-3 py-2.5 text-[12.5px]">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold">{{ $request->payload['name'] }}</span>
                            <span @class(['pill', 'bg-amber-soft text-amber-deep' => $request->status === RequestStatus::Pending,
                                          'bg-emerald-soft text-emerald-deep' => $request->status === RequestStatus::Approved,
                                          'bg-rose-soft text-rose-deep' => $request->status === RequestStatus::Rejected])>{{ $request->status->label() }}</span>
                            <span class="ms-auto text-[11px] text-ink/50 font-mono" dir="ltr">{{ $request->created_at->toDateString() }}</span>
                        </div>
                        <p class="text-[11.5px] text-ink/60 mt-0.5">
                            {{ $sectors->firstWhere('id', $request->payload['sector_id'])?->name }} · {{ $request->branch?->name ?? '—' }} · {{ $request->requester?->name }}
                        </p>
                        <p class="text-[12px] text-ink/75 mt-1">{{ $request->payload['description'] }}</p>
                        @if ($request->status === RequestStatus::Approved && $request->product)
                            <p class="text-[12px] text-emerald-deep mt-1"><i class="fa-solid fa-circle-check"></i> {{ __('requests.portal.added', ['code' => $request->product->code, 'branch' => $request->branch?->name]) }}</p>
                        @endif
                        @if ($request->review_note)
                            <p class="text-[12px] mt-1 rounded-lg bg-white px-3 py-1.5"><b>{{ __('requests.fields.note') }}:</b> {{ $request->review_note }}</p>
                        @endif
                    </li>
                @empty
                    <li class="text-[13px] text-ink/65 rounded-lg bg-canvas px-3 py-6 text-center">{{ __('requests.portal.empty') }}</li>
                @endforelse
            </ul>
            @if ($requests->hasPages())<div class="pt-3">{{ $requests->links() }}</div>@endif
    </section>
</x-layouts.portal>
