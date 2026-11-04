@php use App\Enums\RequestStatus; @endphp

<x-layouts.portal :title="__('requests.portal.title')">
    <div>
        <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">REQUESTS</p>
        <h1 class="text-2xl font-extrabold mt-1">{{ __('requests.portal.title') }}</h1>
        <p class="text-sm text-ink/65 mt-1 max-w-2xl">{{ __('requests.portal.intro') }}</p>
    </div>

    <div class="grid lg:grid-cols-[1fr_380px] gap-5 items-start">
        <section class="card">
            <header class="px-5 py-3 border-b border-black/5"><h2 class="font-extrabold">{{ __('requests.portal.list') }}</h2></header>
            <ul class="divide-y divide-black/5">
                @forelse ($requests as $request)
                    <li class="px-5 py-3 text-[13px]">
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
                            <p class="text-[12px] mt-1 rounded-lg bg-canvas px-3 py-1.5"><b>{{ __('requests.fields.note') }}:</b> {{ $request->review_note }}</p>
                        @endif
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-ink/55">{{ __('requests.portal.empty') }}</li>
                @endforelse
            </ul>
            @if ($requests->hasPages())<div class="px-4 py-3 border-t border-black/5">{{ $requests->links() }}</div>@endif
        </section>

        @can('product_requests.create')
            <section id="new" class="card p-5">
                <h2 class="font-extrabold">{{ __('requests.portal.new') }}</h2>
                @if ($branch)
                    <p class="text-[12px] text-ink/60 mt-1">{{ __('requests.portal.for_branch', ['branch' => $branch->name]) }}</p>
                    <form method="POST" action="{{ route('portal.product-requests.store') }}" class="mt-4 space-y-3">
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
                        <button type="submit" class="btn-primary w-full justify-center"><i class="fa-solid fa-paper-plane"></i> {{ __('requests.portal.submit') }}</button>
                    </form>
                @else
                    <p class="text-[12.5px] text-ink/60 mt-2">{{ __('requests.portal.choose_branch') }}</p>
                @endif
            </section>
        @endcan
    </div>
</x-layouts.portal>
