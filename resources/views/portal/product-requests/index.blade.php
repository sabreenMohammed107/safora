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
                    <p class="text-[12px] text-ink/60 mt-1">{{ __('requests.portal.for_branch', ['branch' => $branch->name]) }}</p>
                    <form method="POST" action="{{ route('portal.product-requests.store') }}" class="mt-3 grid sm:grid-cols-2 gap-3">
                        @csrf
                        <label class="block">
                            <span class="lbl">{{ __('requests.fields.name') }} <span class="text-rose-deep">*</span></span>
                            <input name="name" value="{{ old('name') }}" maxlength="120" required class="fld">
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
                        <div class="sm:col-span-2 flex justify-end"><button type="submit" class="btn-primary"><i class="fa-solid fa-paper-plane"></i> {{ __('requests.portal.submit') }}</button></div>
                    </form>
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
