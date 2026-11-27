@php use App\Enums\RequestStatus; @endphp

<x-layouts.admin :title="__('requests.admin.title')" eyebrow="CLIENT MANAGEMENT & PORTAL" :heading="__('admin.clients.heading')" :intro="__('admin.clients.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.dashboard') }}" class="hover:text-ink">{{ __('admin.nav.dashboard') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('requests.admin.title') }}</span>
    </x-slot:breadcrumbs>
    <x-slot:actions><x-client-center-tabs active="requests" /></x-slot:actions>

    <p class="text-[13px] text-ink/70 max-w-2xl">{{ __('requests.admin.intro') }}</p>

    @if ($errors->any())
        <div class="card p-4 border-rose/40 bg-rose-soft/40 text-[12.5px] text-rose-deep" role="alert">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="inline-flex p-1 rounded-xl bg-white border border-black/5" role="tablist">
        @foreach (RequestStatus::cases() as $tab)
            <a href="{{ route('admin.requests.index', ['status' => $tab->value]) }}" role="tab" aria-selected="{{ $status === $tab ? 'true' : 'false' }}"
               @class(['px-3 py-1.5 rounded-lg text-[12.5px] font-bold', 'bg-ink text-white' => $status === $tab, 'text-ink/60' => $status !== $tab])>
                {{ $tab->label() }} <span class="font-mono text-[11px] opacity-70">{{ $counts[$tab->value] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <div class="space-y-3">
        @forelse ($requests as $request)
            <article class="card p-5" x-data="{ mode: null }">
                <div class="flex flex-wrap items-start gap-3">
                    <div class="flex-1 min-w-0">
                        <h2 class="font-extrabold">{{ $request->payload['name'] }}</h2>
                        <p class="text-[12px] text-ink/60 mt-0.5">
                            <a href="{{ route('admin.clients.show', $request->client) }}" class="font-bold text-teal-deep hover:underline">{{ $request->client->code }} · {{ $request->client->company }}</a>
                            · {{ __('requests.fields.branch') }}: {{ $request->branch?->name ?? '—' }}
                            · {{ $request->requester?->name }} · <span dir="ltr" class="font-mono">{{ $request->created_at->toDateString() }}</span>
                        </p>
                    </div>
                    <span class="pill bg-canvas text-ink/70">{{ $sectors->firstWhere('id', $request->payload['sector_id'])?->name }}</span>
                </div>
                <dl class="mt-3 grid sm:grid-cols-2 gap-3 text-[12.5px]">
                    <div><dt class="lbl">{{ __('requests.fields.description') }}</dt><dd class="mt-0.5">{{ $request->payload['description'] }}</dd></div>
                    <div><dt class="lbl">{{ __('requests.fields.reason') }}</dt><dd class="mt-0.5">{{ $request->payload['reason'] }}</dd></div>
                </dl>

                @if ($request->isPending())
                    <div class="mt-4 flex gap-2" x-show="mode === null">
                        <button type="button" class="btn-primary" @click="mode = 'approve'"><i class="fa-solid fa-check"></i> {{ __('requests.admin.approve') }}</button>
                        <button type="button" class="btn-ghost text-rose-deep!" @click="mode = 'reject'"><i class="fa-solid fa-xmark"></i> {{ __('requests.admin.reject') }}</button>
                    </div>

                    <form method="POST" action="{{ route('admin.requests.approve', $request) }}" x-show="mode === 'approve'" x-cloak class="mt-4 rounded-xl bg-canvas p-4 grid sm:grid-cols-2 gap-3">
                        @csrf
                        <label class="block"><span class="lbl">{{ __('requests.fields.name_ar') }} *</span>
                            <input name="name_ar" value="{{ $request->payload['name'] }}" maxlength="120" required class="fld"></label>
                        <label class="block"><span class="lbl">{{ __('requests.fields.name_en') }}</span>
                            <input name="name_en" maxlength="120" dir="ltr" class="fld"></label>
                        <label class="block"><span class="lbl">{{ __('requests.fields.sector') }} *</span>
                            <select name="sector_id" class="fld">
                                @foreach ($sectors as $sector)
                                    <option value="{{ $sector->id }}" @selected($sector->id === (int) $request->payload['sector_id'])>{{ $sector->name }}</option>
                                @endforeach
                            </select>
                            <span class="text-[11px] text-ink/55">{{ __('requests.admin.sector_hint') }}</span></label>
                        <fieldset><legend class="lbl">{{ __('requests.fields.scope') }} *</legend>
                            <div class="mt-1 space-y-1 text-[12.5px]">
                                @foreach (['private', 'catalog'] as $scope)
                                    <label class="flex items-center gap-2"><input type="radio" name="scope" value="{{ $scope }}" @checked($scope === 'private') class="accent-teal-deep"> {{ __('requests.scopes.'.$scope) }}</label>
                                @endforeach
                            </div></fieldset>
                        <label class="block sm:col-span-2"><span class="lbl">{{ __('requests.fields.note') }}</span>
                            <input name="note" maxlength="500" class="fld"></label>
                        <div class="sm:col-span-2 flex justify-end gap-2">
                            <button type="button" class="btn-ghost" @click="mode = null">{{ __('library.common.cancel') }}</button>
                            <button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> {{ __('requests.admin.confirm_approve') }}</button>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('admin.requests.reject', $request) }}" x-show="mode === 'reject'" x-cloak class="mt-4 rounded-xl bg-rose-soft/40 p-4 space-y-3">
                        @csrf
                        <label class="block"><span class="lbl">{{ __('requests.admin.reject_reason') }} *</span>
                            <input name="note" maxlength="500" required class="fld"></label>
                        <div class="flex justify-end gap-2">
                            <button type="button" class="btn-ghost" @click="mode = null">{{ __('library.common.cancel') }}</button>
                            <button type="submit" class="btn-dark">{{ __('requests.admin.confirm_reject') }}</button>
                        </div>
                    </form>
                @else
                    <p class="mt-3 text-[12px] rounded-lg bg-canvas px-3 py-2">
                        {{ $request->status->label() }} · {{ $request->reviewer?->name }} · <span dir="ltr" class="font-mono">{{ $request->reviewed_at?->toDateString() }}</span>
                        @if ($request->product) · <b class="font-mono">{{ $request->product->code }}</b> {{ $request->product->name }}@endif
                        @if ($request->review_note) — {{ $request->review_note }}@endif
                    </p>
                @endif
            </article>
        @empty
            <p class="card p-10 text-center text-ink/55">{{ __('requests.admin.empty') }}</p>
        @endforelse
    </div>
    @if ($requests->hasPages())<div>{{ $requests->links() }}</div>@endif
</x-layouts.admin>
