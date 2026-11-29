{{-- An agent's public sign-up link with a copy button. Usage: <x-referral-link :agent="$agent" /> --}}
@props(['agent'])

@php($url = $agent->referralUrl())

<section {{ $attributes->merge(['class' => 'card p-5']) }}
         x-data="{ copied: false, copy() { navigator.clipboard.writeText(@js($url)).then(() => { this.copied = true; setTimeout(() => this.copied = false, 2000) }) } }">
    <h2 class="font-extrabold"><i class="fa-solid fa-link text-brand-deep"></i> {{ __('agents.referral.title') }}</h2>
    <p class="mt-1 text-[12.5px] text-ink/60">{{ __('agents.referral.hint') }}</p>
    <div class="mt-3 flex flex-wrap items-center gap-2">
        <code class="flex-1 min-w-0 rounded-lg bg-canvas border border-black/5 px-3 py-2 text-[12.5px] font-mono break-all" dir="ltr">{{ $url }}</code>
        <button type="button" @click="copy()" class="btn-dark">
            <i class="fa-regular" :class="copied ? 'fa-circle-check' : 'fa-copy'"></i>
            <span x-text="copied ? @js(__('accounts.credentials.copied')) : @js(__('accounts.credentials.copy'))">{{ __('accounts.credentials.copy') }}</span>
        </button>
    </div>
</section>
