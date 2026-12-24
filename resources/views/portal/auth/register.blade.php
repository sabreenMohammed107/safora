<x-layouts.auth :title="__('portal.register.title')" eyebrow="NEW FACILITY" :heading="__('portal.register.heading')" :intro="__('portal.register.intro')" wide>
    <x-slot:aside>
        <h2 class="text-[30px] lg:text-[34px] font-extrabold leading-tight">{{ __('portal.register.aside_title') }}</h2>
        <ol class="relative mt-8 space-y-5 text-[14px]">
            <span class="absolute top-4 bottom-4 start-4 w-px bg-white/15" aria-hidden="true"></span>
            @foreach (['submit' => 'fa-file-signature', 'review' => 'fa-user-check', 'activate' => 'fa-unlock-keyhole'] as $step => $icon)
                <li class="relative flex gap-3">
                    <span class="w-8 h-8 shrink-0 rounded-full bg-brand text-ink font-extrabold flex items-center justify-center">{{ $loop->iteration }}</span>
                    <span class="pt-1 leading-relaxed text-white/85"><i class="fa-solid {{ $icon }} me-1 text-brand/80"></i> {{ __('portal.register.steps.'.$step) }}</span>
                </li>
            @endforeach
        </ol>

        <div class="mt-9 rounded-2xl border border-white/10 bg-white/5 p-4">
            <p class="text-[12px] font-bold text-white/60">{{ __('portal.register.aside_plans') }}</p>
            <div class="mt-3 grid grid-cols-2 gap-3">
                @foreach (['haccp' => 'HACCP', 'iso' => 'ISO 22000:2018'] as $kind => $label)
                    <div class="flex items-center gap-2.5 rounded-xl bg-white/5 px-3 py-2.5">
                        <x-cert-seal :kind="$kind" class="h-12 w-10" />
                        <div class="min-w-0 leading-tight">
                            <p dir="ltr" class="text-[13px] font-extrabold text-start rtl:text-right">{{ $label }}</p>
                            <p class="mt-0.5 text-[11px] text-white/55">{{ __('portal.register.aside_cert.'.$kind) }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-[11.5px] text-white/50"><i class="fa-solid fa-landmark me-1"></i> {{ __('portal.register.aside_sfda') }}</p>
        </div>
    </x-slot:aside>

    <form method="POST" action="{{ route('portal.register.store') }}" enctype="multipart/form-data" class="mt-5 space-y-5" novalidate>
        @csrf

        @if ($referringAgent)
            <p class="rounded-xl bg-teal-soft text-teal-deep px-4 py-3 text-[13px] font-bold">
                <i class="fa-solid fa-handshake"></i> {{ __('agents.referral.registering_via', ['name' => $referringAgent->name]) }}
            </p>
        @endif

        <fieldset class="grid sm:grid-cols-2 gap-4">
            <legend class="sr-only">{{ __('portal.register.company_section') }}</legend>
            <label class="block sm:col-span-2">
                <span class="lbl">{{ __('common.fields.company') }} *</span>
                <input name="company" value="{{ old('company') }}" required class="fld">
                @error('company')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block">
                <span class="lbl">{{ __('common.fields.category') }} *</span>
                <select name="sector_category_id" required class="fld">
                    <option value="">{{ __('common.choose') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(old('sector_category_id') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('sector_category_id')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block">
                <span class="lbl">{{ __('common.fields.cr_number') }} *</span>
                <input name="cr_number" value="{{ old('cr_number') }}" required dir="ltr" inputmode="numeric" placeholder="1010XXXXXX" class="fld font-mono">
                @error('cr_number')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block">
                <span class="lbl">{{ __('common.fields.contact_name') }} *</span>
                <input name="contact_name" value="{{ old('contact_name') }}" required class="fld">
                @error('contact_name')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block">
                <span class="lbl">{{ __('common.fields.phone') }} *</span>
                <input name="phone" value="{{ old('phone') }}" required dir="ltr" placeholder="+966 5X XXX XXXX" class="fld font-mono">
                @error('phone')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
        </fieldset>

        <fieldset class="rounded-xl border border-black/10 p-4 grid sm:grid-cols-2 gap-4">
            <legend class="px-1 text-[12px] font-extrabold text-ink/70">{{ __('portal.register.login_section') }}</legend>
            <label class="block sm:col-span-2">
                <span class="lbl">{{ __('common.fields.email') }} *</span>
                <input name="email" type="email" value="{{ old('email') }}" required dir="ltr" autocomplete="username" class="fld font-mono">
                @error('email')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block">
                <span class="lbl">{{ __('common.fields.password') }} *</span>
                <input name="password" type="password" required dir="ltr" autocomplete="new-password" class="fld font-mono">
                @error('password')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block">
                <span class="lbl">{{ __('common.fields.password_confirmation') }} *</span>
                <input name="password_confirmation" type="password" required dir="ltr" autocomplete="new-password" class="fld font-mono">
            </label>
            <p class="sm:col-span-2 text-[11.5px] text-ink/55">{{ __('portal.register.password_hint') }}</p>
        </fieldset>

        {{-- Plan + billing cycle: pre-fill the admin's approval form, then the amount of the first payment. --}}
        <fieldset class="space-y-3" x-data="{ cycle: @js(old('cycle', 'monthly')), plan: @js((string) old('plan_id', '')) }">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <legend class="lbl mb-0">{{ __('portal.register.plan_section') }} *</legend>
                <div class="inline-flex rounded-xl bg-canvas p-1 text-[13px] font-bold" role="radiogroup" aria-label="{{ __('portal.register.cycle_label') }}">
                    @foreach (\App\Enums\BillingCycle::cases() as $cycle)
                        <label class="cursor-pointer rounded-lg px-4 py-1.5 transition" :class="cycle === @js($cycle->value) ? 'bg-white text-ink shadow-sm' : 'text-ink/55 hover:text-ink'">
                            <input type="radio" name="cycle" value="{{ $cycle->value }}" x-model="cycle" class="sr-only" @checked(old('cycle', 'monthly') === $cycle->value)>
                            {{ __('common.cycles.'.$cycle->value) }}
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="grid sm:grid-cols-2 gap-3">
                @foreach ($plans as $plan)
                    @php
                        $isIso = $plan->code === \App\Models\Plan::ISO;
                        $planQuotes = $quotes[$plan->id] ?? [];
                        $saving = \App\Http\Controllers\Portal\RegistrationController::annualSaving($planQuotes);
                        $features = trans('portal.register.plan_features.'.($isIso ? 'iso' : 'haccp'));
                    @endphp
                    <label class="relative flex cursor-pointer flex-col rounded-2xl border-2 bg-white p-4 transition hover:shadow-card"
                           :class="plan === @js((string) $plan->id) ? 'border-brand ring-4 ring-brand/10' : 'border-black/10 hover:border-brand/40'">
                        <input type="radio" name="plan_id" value="{{ $plan->id }}" x-model="plan" required class="sr-only" @checked((string) old('plan_id') === (string) $plan->id)>
                        @if ($isIso)
                            <span class="absolute -top-2.5 end-4 rounded-full bg-ink px-2.5 py-0.5 text-[10.5px] font-extrabold text-white">{{ __('portal.register.most_complete') }}</span>
                        @endif
                        <span class="absolute top-4 end-4 flex h-5 w-5 items-center justify-center rounded-full border-2 transition"
                              :class="plan === @js((string) $plan->id) ? 'border-brand bg-brand text-white' : 'border-black/20'">
                            <i class="fa-solid fa-check text-[9px]" x-show="plan === @js((string) $plan->id)" x-cloak></i>
                        </span>

                        <div class="flex items-center gap-3 pe-6">
                            <x-cert-seal :kind="$isIso ? 'iso' : 'haccp'" class="h-16 w-14" />
                            <div class="min-w-0">
                                <p class="text-[16px] font-extrabold leading-tight">{{ $plan->name }}</p>
                                <p class="mt-0.5 text-[11.5px] font-bold text-ink/55">{{ __('portal.register.plan_tagline.'.($isIso ? 'iso' : 'haccp')) }}</p>
                            </div>
                        </div>

                        <div class="mt-4 rounded-xl bg-canvas px-3 py-2.5">
                            @foreach ($planQuotes as $cycleKey => $quote)
                                <div x-show="cycle === @js($cycleKey)" @if ($cycleKey !== old('cycle', 'monthly')) x-cloak @endif>
                                    <p dir="ltr" class="text-end rtl:text-start"><span class="text-[22px] font-extrabold">{{ number_format($quote->total / 100, 2) }}</span> <span class="text-[12px] font-bold text-ink/55">{{ $quote->currency }}</span></p>
                                    <p class="text-[11.5px] text-ink/55">{{ __('portal.register.cycle_price_'.$cycleKey) }}</p>
                                    @if ($cycleKey === 'annual' && $saving > 0)
                                        <span class="pill mt-1 bg-emerald-soft text-emerald-deep text-[11px]">{{ __('portal.register.annual_saving', ['amount' => number_format($saving / 100, 2), 'currency' => $quote->currency]) }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <ul class="mt-3 space-y-1.5 text-[12.5px] text-ink/75">
                            @foreach (is_array($features) ? $features : [] as $feature)
                                <li class="flex gap-2"><i class="fa-solid fa-circle-check mt-0.5 text-[12px] {{ $isIso ? 'text-brand-deep' : 'text-emerald' }}"></i><span>{{ $feature }}</span></li>
                            @endforeach
                            <li class="flex gap-2"><i class="fa-solid fa-store mt-0.5 text-[12px] text-ink/40"></i><span>{{ trans_choice('portal.register.included_branches', $plan->included_branches, ['count' => $plan->included_branches]) }}</span></li>
                        </ul>
                    </label>
                @endforeach
            </div>
            <p class="text-[11.5px] text-ink/55">{{ __('portal.register.plan_hint') }}</p>
            @error('plan_id')<p class="fld-error">{{ $message }}</p>@enderror
            @error('cycle')<p class="fld-error">{{ $message }}</p>@enderror
        </fieldset>

        <label class="block">
            <span class="lbl">{{ __('portal.register.documents') }} *</span>
            <input name="documents[]" type="file" multiple required accept=".pdf,.jpg,.jpeg,.png"
                   class="fld file:me-3 file:rounded-md file:border-0 file:bg-canvas file:px-3 file:py-1.5 file:text-xs file:font-bold">
            <p class="mt-1 text-[11.5px] text-ink/55">{{ __('portal.register.documents_hint', ['max' => \App\Http\Requests\RegisterClientRequest::MAX_DOCUMENTS, 'size' => \App\Http\Requests\RegisterClientRequest::MAX_DOCUMENT_KB / 1024]) }}</p>
            @error('documents')<p class="fld-error">{{ $message }}</p>@enderror
            @foreach ($errors->get('documents.*') as $messages)
                <p class="fld-error">{{ $messages[0] }}</p>
            @endforeach
        </label>

        <button type="submit" class="w-full py-3.5 rounded-xl btn-primary font-extrabold text-[15px] transition">
            {{ __('portal.register.submit') }}
        </button>

        <p class="text-center text-[13px] text-ink/65">
            {{ __('portal.register.have_account') }}
            <a href="{{ route('portal.login') }}" class="font-extrabold text-brand-deep hover:underline">{{ __('common.sign_in') }}</a>
        </p>
    </form>
</x-layouts.auth>
