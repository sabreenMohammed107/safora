{{-- «فريقي»: the main agent account's team members, who sign in on their own and work on all its clients. --}}
<x-layouts.agent :title="__('agents.team.title')" eyebrow="AGENT PORTAL" :heading="__('agents.team.title')" :intro="__('agents.team.intro')">
    <div class="grid xl:grid-cols-3 gap-5">
        <section class="card xl:col-span-2">
            <header class="px-5 py-4 border-b border-black/5 flex items-center justify-between gap-2">
                <h2 class="font-extrabold">{{ __('agents.team.members') }} <span class="text-ink/45 font-mono text-[12px]">({{ $members->count() }})</span></h2>
            </header>
            <ul class="divide-y divide-black/5">
                <li class="flex items-center gap-3 px-5 py-3">
                    <span class="w-10 h-10 rounded-xl bg-brand-soft text-brand-deep grid place-items-center"><i class="fa-solid fa-crown"></i></span>
                    <div class="min-w-0 flex-1">
                        <p class="font-bold truncate">{{ $agent->name }} <span class="pill bg-brand-soft text-brand-deep ms-1">{{ __('agents.team.main') }}</span></p>
                        <p class="text-[12px] text-ink/55 font-mono truncate">{{ $agent->email }}</p>
                    </div>
                </li>
                @forelse ($members as $member)
                    <li class="flex items-center gap-3 px-5 py-3">
                        <span @class(['w-10 h-10 rounded-xl grid place-items-center', 'bg-teal-soft text-teal-deep' => $member->active, 'bg-canvas text-ink/40' => ! $member->active])><i class="fa-solid fa-user"></i></span>
                        <div class="min-w-0 flex-1">
                            <p class="font-bold truncate">{{ $member->name }}
                                <span @class(['pill ms-1', 'bg-emerald-soft text-emerald-deep' => $member->active, 'bg-canvas text-ink/55' => ! $member->active])>{{ $member->active ? __('common.active') : __('common.inactive') }}</span>
                            </p>
                            <p class="text-[12px] text-ink/55 font-mono truncate">{{ $member->email }} @if ($member->phone)· <span dir="ltr">{{ $member->phone }}</span>@endif</p>
                            <p class="text-[11.5px] text-ink/45">{{ __('admin.clients.columns.last_login') }}: {{ $member->last_login_at?->diffForHumans() ?? '—' }}</p>
                        </div>
                        <form method="POST" action="{{ route('agent.team.password', $member) }}" onsubmit="return confirm(@js(__('accounts.password.confirm_reset', ['name' => $member->name])))">
                            @csrf
                            <button type="submit" class="btn-ghost px-2.5!" title="{{ __('accounts.password.reset') }}" aria-label="{{ __('accounts.password.reset') }}"><i class="fa-solid fa-key"></i></button>
                        </form>
                        @include('partials.status-toggle', [
                            'action' => route('agent.team.status', $member),
                            'active' => $member->active,
                            'confirm' => __('agents.admin.confirm_deactivate', ['name' => $member->name]),
                        ])
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-ink/55">{{ __('agents.team.empty') }}</li>
                @endforelse
            </ul>
        </section>

        <section class="card h-fit">
            <header class="px-5 py-4 border-b border-black/5"><h2 class="font-extrabold"><i class="fa-solid fa-user-plus text-brand me-1"></i> {{ __('agents.team.add') }}</h2></header>
            <form method="POST" action="{{ route('agent.team.store') }}" class="p-5 space-y-3">
                @csrf
                <label class="block">
                    <span class="lbl">{{ __('common.fields.name') }} *</span>
                    <input name="name" value="{{ old('name') }}" required class="fld">
                    @error('name')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('common.fields.email') }} *</span>
                    <input name="email" type="email" value="{{ old('email') }}" required dir="ltr" class="fld font-mono">
                    @error('email')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('common.fields.phone') }}</span>
                    <input name="phone" value="{{ old('phone') }}" dir="ltr" class="fld font-mono">
                    @error('phone')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('common.language') }}</span>
                    <select name="locale" class="fld">
                        @foreach (config('safora.locales') as $code => $locale)
                            <option value="{{ $code }}" @selected(old('locale', app()->getLocale()) === $code)>{{ $locale['name'] ?? strtoupper($code) }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="text-[11.5px] text-ink/55">{{ __('agents.team.password_hint') }}</p>
                <button type="submit" class="btn-primary w-full justify-center"><i class="fa-solid fa-plus"></i> {{ __('agents.team.add') }}</button>
            </form>
        </section>
    </div>
</x-layouts.agent>
