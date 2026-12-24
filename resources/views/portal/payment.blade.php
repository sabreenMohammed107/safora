<x-layouts.base :title="__('portal.payment.title')">
    <div class="min-h-screen flex flex-col">
        <header class="flex items-center justify-between px-6 py-4">
            <div class="flex items-center gap-2">
                <x-brand-mark class="w-8 h-8" />
                <span dir="ltr" class="wordmark text-lg">SAFORA</span>
            </div>
            <x-locale-switcher />
        </header>

        <main class="flex-1 flex items-start justify-center px-4 sm:px-6 py-8">
            <div class="w-full max-w-xl space-y-4" x-data="{ open: @js($errors->any()), copied: null, copy(key, text) { navigator.clipboard?.writeText(text); this.copied = key; setTimeout(() => this.copied = null, 1500); } }">
                <x-flash />

                <section class="card p-6 sm:p-8 text-center">
                    <span class="mx-auto w-16 h-16 rounded-2xl bg-emerald-soft flex items-center justify-center">
                        <i class="fa-solid fa-circle-check text-2xl text-emerald-deep"></i>
                    </span>
                    <p class="mt-4 text-[12px] font-bold text-ink/55">{{ $client->company }} · <span class="font-mono">{{ $client->code }}</span></p>
                    <h1 class="mt-1 text-xl font-extrabold">{{ __('portal.payment.heading') }}</h1>
                    <p class="mt-2 text-[14px] text-ink/70 leading-relaxed">{{ __('portal.payment.intro') }}</p>

                    <dl class="mt-6 grid grid-cols-2 gap-3 text-start text-[13px]">
                        <div class="rounded-xl bg-canvas px-4 py-3">
                            <dt class="text-ink/55 font-bold">{{ __('portal.payment.plan') }}</dt>
                            <dd class="mt-1 font-extrabold">{{ $subscription->plan->name }}</dd>
                        </div>
                        <div class="rounded-xl bg-canvas px-4 py-3">
                            <dt class="text-ink/55 font-bold">{{ __('portal.payment.cycle') }}</dt>
                            <dd class="mt-1 font-extrabold">{{ __('common.cycles.'.$subscription->cycle->value) }}</dd>
                        </div>
                        <div class="col-span-2 rounded-xl bg-canvas px-4 py-3">
                            <dt class="text-ink/55 font-bold">{{ __('portal.payment.period') }}</dt>
                            <dd class="mt-1 font-extrabold font-mono" dir="ltr">{{ $subscription->start_date->toDateString() }} → {{ $subscription->end_date->toDateString() }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4 rounded-xl border border-black/10 px-4 py-3 text-[13px] space-y-1.5 text-start">
                        <div class="flex justify-between gap-3"><span class="text-ink/60">{{ __('portal.payment.subtotal') }}</span><span class="font-mono" dir="ltr">{{ number_format($quote->subtotal / 100, 2) }}</span></div>
                        @if ($quote->discountAmount > 0)
                            <div class="flex justify-between gap-3 text-emerald-deep"><span>{{ __('portal.payment.discount', ['percent' => rtrim(rtrim(number_format($quote->discountPercent, 2), '0'), '.')]) }}</span><span class="font-mono" dir="ltr">−{{ number_format($quote->discountAmount / 100, 2) }}</span></div>
                        @endif
                        <div class="flex justify-between gap-3"><span class="text-ink/60">{{ __('portal.payment.vat', ['rate' => $quote->vatRate * 100]) }}</span><span class="font-mono" dir="ltr">{{ number_format($quote->vatAmount / 100, 2) }}</span></div>
                        <div class="flex justify-between gap-3 border-t border-black/10 pt-2 text-[16px] font-extrabold"><span>{{ __('portal.payment.total') }}</span><span dir="ltr">{{ number_format($quote->total / 100, 2) }} <span class="text-[12px]">{{ $quote->currency }}</span></span></div>
                    </div>

                    @if ($canPay)
                        <button type="button" x-show="!open" @click="open = true; $nextTick(() => $refs.bank.scrollIntoView({ behavior: 'smooth', block: 'start' }))" class="btn-primary mt-6 w-full py-4 text-[17px] font-extrabold">
                            <i class="fa-solid fa-credit-card"></i> {{ __('portal.payment.pay_now') }}
                        </button>
                    @else
                        <p class="mt-6 rounded-xl bg-amber-soft px-4 py-3 text-[13px] font-bold text-amber-deep">{{ __('portal.payment.owner_only') }}</p>
                    @endif
                </section>

                @if ($canPay)
                    <section x-show="open" x-cloak x-ref="bank" class="card p-6 sm:p-8 scroll-mt-6">
                        <h2 class="text-lg font-extrabold"><i class="fa-solid fa-building-columns text-brand-deep"></i> {{ __('portal.payment.bank_heading') }}</h2>
                        <p class="mt-1 text-[13px] text-ink/65">{{ __('portal.payment.bank_intro') }}</p>

                        @if (array_filter($bank))
                            @php
                                $rows = [
                                    'account_name' => [$bank['account_name'], false],
                                    'bank_name' => [$bank['bank_name'], false],
                                    'iban' => [$bank['iban'], true],
                                    'account_number' => [$bank['account_number'], true],
                                    'amount' => [number_format($quote->total / 100, 2, '.', '').' '.$quote->currency, true],
                                    'reference' => [$subscription->transferReference(), true],
                                ];
                            @endphp
                            <dl class="mt-5 divide-y divide-black/5 rounded-xl border border-black/10 text-[13.5px]">
                                @foreach ($rows as $key => [$value, $mono])
                                    @continue($value === '')
                                    <div @class(['flex items-center justify-between gap-3 px-4 py-3', 'bg-brand-soft' => $key === 'reference'])>
                                        <dt class="text-ink/60 font-bold shrink-0">{{ __('portal.payment.bank.'.$key) }}</dt>
                                        <dd class="flex items-center gap-2 min-w-0">
                                            <span @class(['font-extrabold break-all', 'font-mono' => $mono]) @if ($mono) dir="ltr" @endif>{{ $value }}</span>
                                            <button type="button" @click="copy(@js($key), @js($value))" class="topbar-btn w-8 h-8 shrink-0" :title="copied === @js($key) ? @js(__('portal.payment.copied')) : @js(__('portal.payment.copy'))">
                                                <i class="fa-solid" :class="copied === @js($key) ? 'fa-check text-emerald-deep' : 'fa-copy'"></i>
                                            </button>
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                            <p class="mt-2 text-[12px] font-bold text-brand-deep"><i class="fa-solid fa-circle-info"></i> {{ __('portal.payment.reference_hint') }}</p>
                            @if ($bank['note'] !== '')
                                <p class="mt-3 rounded-xl bg-canvas px-4 py-3 text-[13px] text-ink/75 whitespace-pre-line">{{ $bank['note'] }}</p>
                            @endif
                        @else
                            <p class="mt-5 rounded-xl bg-amber-soft px-4 py-3 text-[13px] font-bold text-amber-deep">{{ __('portal.payment.no_bank') }}</p>
                        @endif

                        <form method="POST" action="{{ route('portal.payment.confirm') }}" class="mt-6 space-y-4">
                            @csrf
                            <label class="block">
                                <span class="lbl">{{ __('portal.payment.transfer_number') }}</span>
                                <input name="transfer_number" value="{{ old('transfer_number') }}" maxlength="64" dir="ltr" class="fld font-mono">
                                @error('transfer_number')<p class="fld-error">{{ $message }}</p>@enderror
                            </label>
                            <button type="submit" class="btn-primary w-full py-3.5 text-[15px] font-extrabold" onclick="return confirm(@js(__('portal.payment.confirm_prompt')))">
                                <i class="fa-solid fa-circle-check"></i> {{ __('portal.payment.done') }}
                            </button>
                            <p class="text-center text-[12px] text-ink/55">{{ __('portal.payment.done_hint') }}</p>
                        </form>
                    </section>
                @endif

                <form method="POST" action="{{ route('portal.logout') }}" class="text-center">
                    @csrf
                    <button type="submit" class="btn-ghost">
                        <i class="fa-solid fa-arrow-right-from-bracket rtl:rotate-180"></i> {{ __('common.sign_out') }}
                    </button>
                </form>
            </div>
        </main>
    </div>
</x-layouts.base>
