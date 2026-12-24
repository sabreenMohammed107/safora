{{-- My account (11_ClientCenter.html, account): company, me, branches, users, subscription, documents. --}}
@php
    $impersonated = $portal->isImpersonated();
    $activeBranches = $branches->where('active', true)->count();
    $extraPrice = $plan ? rtrim(rtrim(number_format((float) $plan->extra_branch_monthly, 2), '0'), '.') : '0';
@endphp

<x-layouts.portal :title="__('portal.nav.account')">
    <section class="card p-5">
        <h1 class="font-extrabold">{{ __('portal.account.company') }}</h1>
        <dl class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-4 text-[13px]">
            <div><dt class="lbl">{{ __('portal.account.company_name') }}</dt><dd class="font-bold mt-1">{{ $client->company }}</dd></div>
            <div><dt class="lbl">{{ __('portal.account.category') }}</dt><dd class="font-bold mt-1">{{ $client->category?->name ?? '—' }}</dd></div>
            <div><dt class="lbl">{{ __('portal.account.contact') }}</dt><dd class="font-bold mt-1">{{ $client->contact_name ?: '—' }}</dd></div>
            <div><dt class="lbl">{{ __('common.fields.phone') }}</dt><dd class="font-bold mt-1 font-mono" dir="ltr" style="text-align: start">{{ $client->phone ?: '—' }}</dd></div>
        </dl>

        {{-- Company logo, printed on the forms (owners change it). --}}
        @php
            $logo = $client->logoDataUri();
        @endphp
        <div id="logo" class="mt-4 flex flex-wrap items-center gap-4 rounded-xl border border-black/10 p-4 scroll-mt-24">
            <div class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-xl border border-black/10 bg-white">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ __('portal.account.logo') }}" class="max-h-full max-w-full object-contain p-1">
                @else
                    <i class="fa-regular fa-image text-2xl text-ink/25"></i>
                @endif
            </div>
            <div class="min-w-0 flex-1">
                <p class="font-extrabold text-[13.5px]">{{ __('portal.account.logo') }}</p>
                <p class="text-[12px] text-ink/60 mt-0.5">{{ __('portal.account.logo_hint') }}</p>
                @error('logo')<p class="fld-error">{{ $message }}</p>@enderror
            </div>
            @if ($user->isOwner())
                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('portal.account.logo') }}" enctype="multipart/form-data" x-data>
                        @csrf
                        <label class="btn-primary cursor-pointer px-3 py-1.5 text-xs font-bold">
                            <i class="fa-solid fa-upload"></i> {{ $logo ? __('portal.account.logo_replace') : __('portal.account.logo_upload') }}
                            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="$el.form.submit()">
                        </label>
                    </form>
                    @if ($logo)
                        <form method="POST" action="{{ route('portal.account.logo.destroy') }}" onsubmit="return confirm(@js(__('portal.account.logo_remove_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-ghost px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-trash-can"></i> {{ __('portal.account.logo_remove') }}</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </section>

    @if ($impersonated)
        <section class="card p-5 flex flex-wrap items-center gap-3 text-[13px]">
            <span class="w-10 h-10 rounded-xl bg-amber-soft text-amber-deep flex items-center justify-center"><i class="fa-solid fa-user-shield"></i></span>
            @if ($portal->isAgentVisit())
                <p class="text-ink/75 flex-1">{{ __('portal.impersonation.account_agent', ['company' => $client->company]) }}</p>
                <a href="{{ route('agent.profile.edit') }}" class="btn-ghost text-xs">{{ __('portal.impersonation.account_link_agent') }}</a>
            @else
                <p class="text-ink/75 flex-1">{{ __('portal.impersonation.account', ['company' => $client->company]) }}</p>
                <a href="{{ route('admin.profile.edit') }}" class="btn-ghost text-xs">{{ __('portal.impersonation.account_link') }}</a>
            @endif
        </section>
    @else
        <section id="me" class="card scroll-mt-24" x-data="{ open: {{ $errors->any() || $user->must_change_password ? 'true' : 'false' }} || location.hash === '#me' }">
            <div class="p-5 flex flex-wrap items-center gap-3 text-[13px]">
                <span class="w-10 h-10 rounded-xl bg-ink text-white flex items-center justify-center"><i class="fa-solid fa-user"></i></span>
                <div class="flex-1 min-w-0">
                    <p class="font-extrabold">{{ $user->name }}</p>
                    <p class="text-[12px] text-ink/60"><span class="font-mono">{{ $user->email }}</span> · {{ $user->roleLabel() }}@if ($user->branch) · {{ $user->branch->name }}@endif</p>
                </div>
                <button type="button" @click="open = !open" class="btn-ghost text-xs"><i class="fa-solid fa-pen text-[10px]"></i> {{ __('portal.account.edit_me') }}</button>
            </div>
            <div x-show="open" x-cloak class="border-t border-black/5 p-5 space-y-5">
                <form method="POST" action="{{ route('portal.account.update') }}" class="grid sm:grid-cols-2 gap-4">
                    @csrf
                    @method('PUT')
                    <label class="block">
                        <span class="lbl">{{ __('common.fields.name') }} *</span>
                        <input name="name" value="{{ old('name', $user->name) }}" required class="fld">
                        @error('name')<p class="fld-error">{{ $message }}</p>@enderror
                    </label>
                    <label class="block">
                        <span class="lbl">{{ __('common.language') }}</span>
                        <select name="locale" class="fld">
                            @foreach (config('safora.locales') as $code => $locale)
                                <option value="{{ $code }}" @selected(old('locale', $user->locale) === $code)>{{ $locale['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="sm:col-span-2 flex justify-end">
                        <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('common.save') }}</button>
                    </div>
                </form>
                @include('partials.own-password-form', ['action' => route('portal.account.password'), 'mustChange' => $user->must_change_password])
            </div>
        </section>
    @endif

    <section id="branches" class="card" x-data="listSearch()">
        <div class="px-5 py-4 border-b border-black/5 flex flex-wrap items-center gap-2">
            <h2 class="font-extrabold">{{ __('portal.nav.branches') }} <span class="font-mono text-[12px] text-ink/55">({{ __('portal.account.active_count', ['count' => $activeBranches]) }})</span></h2>
            @can('branches.manage')
                <a href="{{ route('portal.branches.create') }}" class="ms-auto px-3 py-1.5 rounded-lg btn-primary text-[12px] font-bold"><i class="fa-solid fa-plus text-[10px]"></i> {{ __('accounts.branch.new') }}</a>
            @endcan
        </div>
        @if ($plan)
            <p class="px-5 pt-3 text-[12px] text-ink/65"><i class="fa-solid fa-circle-info text-teal"></i> {{ __('portal.account.branch_cost', ['included' => $plan->included_branches ?: 1, 'price' => $extraPrice]) }}</p>
        @endif
        @if ($branches->count() > 1)
            <div class="px-5 pt-3"><x-search-input :placeholder="__('portal.branches.search')" class="w-full sm:w-72 py-1.5!" /></div>
        @endif
        <ul class="divide-y divide-black/5">
            @foreach ($branches as $branch)
                <li @class(['px-5 py-3 flex flex-wrap items-center gap-3', 'opacity-60' => ! $branch->active]) data-search="{{ $branch->name }} {{ $branch->city }} {{ $branch->address }} {{ $branch->manager }}">
                    <span @class(['w-9 h-9 rounded-xl flex items-center justify-center shrink-0', 'bg-brand-soft text-brand-deep' => $branch->id === $mainBranchId, 'bg-canvas text-ink/60' => $branch->id !== $mainBranchId])><i class="fa-solid fa-store"></i></span>
                    <div class="min-w-0 flex-1">
                        <p class="font-bold text-[13.5px]">{{ $branch->name }}
                            @if ($branch->id === $mainBranchId)<span class="text-[10.5px] px-1.5 rounded bg-brand-soft text-brand-deep">{{ __('portal.account.main_branch') }}</span>@endif
                            @unless ($branch->active)<span class="text-[10.5px] px-1.5 rounded bg-black/10">{{ __('portal.account.inactive') }}</span>@endunless
                        </p>
                        <p class="text-[11.5px] text-ink/60">{{ collect([$branch->city, $branch->address, $branch->manager, $branch->phone])->filter()->join(' · ') ?: '—' }}</p>
                    </div>
                    <span class="text-[11.5px] text-ink/60">{{ __('portal.account.branch_counts', ['products' => $branch->products_count, 'users' => $branch->users_count]) }}</span>
                    @can('branches.manage')
                        <div class="flex items-center gap-1">
                            <a href="{{ route('portal.branches.edit', $branch) }}" class="px-2.5 py-1.5 rounded-lg hover:bg-canvas text-[11.5px] font-bold text-ink/70"><i class="fa-solid fa-pen text-[10px]"></i> {{ __('common.edit') }}</a>
                            @include('partials.status-toggle', ['action' => route('portal.branches.status', $branch), 'active' => $branch->active, 'confirm' => __('accounts.status.confirm_deactivate_branch', ['name' => $branch->name])])
                        </div>
                    @endcan
                </li>
            @endforeach
        </ul>
        <x-search-empty />
    </section>

    @can('users.manage')
        <section id="users" class="card" x-data="listSearch()">
            <div class="px-5 py-4 border-b border-black/5 flex flex-wrap items-center gap-2">
                <h2 class="font-extrabold">{{ __('portal.account.users') }} <span class="font-mono text-[12px] text-ink/55">({{ $users->count() }})</span></h2>
                <div class="ms-auto flex gap-2">
                    @can('roles.manage')
                        <a href="{{ route('portal.team.index') }}" class="px-3 py-1.5 rounded-lg border border-black/10 hover:bg-canvas text-[12px] font-bold"><i class="fa-solid fa-shield-halved text-[10px]"></i> {{ __('portal.account.roles') }}</a>
                    @endcan
                    <a href="{{ route('portal.team.members.create') }}" class="px-3 py-1.5 rounded-lg bg-ink text-white hover:bg-ink-elev text-[12px] font-bold"><i class="fa-solid fa-user-plus text-[10px]"></i> {{ __('portal.team.new_member') }}</a>
                </div>
            </div>
            <p class="px-5 pt-3 text-[11.5px] text-ink/60">{!! __('portal.account.roles_hint') !!}</p>
            @if ($users->count() > 1)
                <div class="px-5 pt-3"><x-search-input :placeholder="__('portal.team.search_members')" class="w-full sm:w-72 py-1.5!" /></div>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full text-[13px] min-w-[560px]">
                    <tbody>
                        @foreach ($users as $member)
                            <tr @class(['border-t border-black/5', 'opacity-60' => ! $member->active]) data-search="{{ $member->name }} {{ $member->email }} {{ $member->roleLabel() }} {{ $member->branch?->name }}">
                                <td class="px-5 py-2.5"><p class="font-bold">{{ $member->name }}</p><p class="text-[11.5px] text-ink/55 font-mono">{{ $member->email }}</p></td>
                                <td class="px-3 py-2.5"><span @class(['px-2 py-0.5 rounded-md text-[11px] font-bold', 'bg-brand-soft text-brand-deep' => $member->isOwner(), 'bg-teal-soft text-teal-deep' => ! $member->isOwner()])>{{ $member->roleLabel() }}</span></td>
                                <td class="px-3 py-2.5 text-[12px] text-ink/70">{{ $member->isOwner() || ! $member->branch ? __('portal.branches.all') : $member->branch->name }}</td>
                                <td class="px-3 py-2.5 text-[11.5px]">@unless ($member->active)<span class="px-1.5 rounded bg-black/10">{{ __('portal.account.inactive') }}</span>@endunless</td>
                                <td class="px-5 py-2.5 text-end">
                                    <div class="inline-flex items-center gap-1">
                                        @can('update', $member)
                                            <a href="{{ route('portal.team.members.edit', $member) }}" class="px-2.5 py-1.5 rounded-lg hover:bg-canvas text-[11.5px] font-bold text-ink/70"><i class="fa-solid fa-pen text-[10px]"></i> {{ __('common.edit') }}</a>
                                        @endcan
                                        @can('manageAccess', $member)
                                            @include('partials.status-toggle', ['action' => route('portal.team.members.status', $member), 'active' => $member->active, 'confirm' => __('accounts.status.confirm_deactivate_user', ['name' => $member->name])])
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-search-empty />
        </section>
    @endcan

    @if ($plan)
        <section class="card p-5 grid grid-cols-1 sm:grid-cols-3 gap-4 text-[13px]">
            <div class="sm:col-span-3 flex flex-wrap items-center gap-2">
                <h2 class="font-extrabold">{{ __('portal.account.subscription') }}</h2>
                @can('subscription.view')
                    <a href="{{ route('portal.subscription') }}" class="ms-auto text-[12px] font-bold text-teal-deep hover:underline">{{ __('portal.account.subscription_details') }}</a>
                @endcan
            </div>
            <div><p class="lbl">{{ __('portal.account.branches_in_plan') }}</p><p class="font-bold mt-1">{{ __('portal.account.branches_in_plan_value', ['count' => $activeBranches, 'included' => $plan->included_branches ?: 1, 'price' => $extraPrice]) }}</p></div>
            <div><p class="lbl">{{ __('portal.account.cr_number') }}</p><p class="font-mono font-bold mt-1">{{ $client->cr_number ?: '—' }}</p></div>
            <div><p class="lbl">{{ __('portal.account.login_email') }}</p><p class="font-mono font-bold mt-1">{{ $client->owner?->email ?? $client->email }}</p></div>
        </section>
    @endif

    <section class="card p-5">
        <h2 class="font-extrabold">{{ __('portal.account.documents') }}</h2>
        <ul class="mt-2 space-y-1.5">
            @forelse ($client->documents as $document)
                <li class="flex items-center gap-2 rounded-lg bg-canvas px-3 py-2 text-[12.5px]">
                    <i @class(['fa-regular text-ink/60', 'fa-file-pdf' => $document->mime_type === 'application/pdf', 'fa-file-image' => $document->mime_type !== 'application/pdf'])></i>
                    <span class="font-bold text-teal-deep truncate flex-1" dir="auto">{{ $document->original_name }}</span>
                    <span class="font-mono text-[11px] text-ink/55">{{ $document->readableSize() }} · {{ $document->created_at?->format('Y/m/d') }}</span>
                </li>
            @empty
                <li class="text-[12.5px] text-ink/60">{{ __('portal.account.no_documents') }}</li>
            @endforelse
        </ul>
    </section>
</x-layouts.portal>
