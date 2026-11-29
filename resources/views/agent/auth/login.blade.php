<x-layouts.auth :title="__('agents.auth.title')" eyebrow="AGENT PORTAL" :heading="__('agents.auth.heading')" :intro="__('agents.auth.intro')">
    <x-slot:aside>
        <h2 class="text-[30px] lg:text-[34px] font-extrabold leading-tight">{{ __('agents.auth.aside_title') }}</h2>
        <p class="mt-3 text-[15px] text-white/75 leading-relaxed">{{ __('agents.auth.aside_text') }}</p>
    </x-slot:aside>

    <form method="POST" action="{{ route('agent.login.store') }}" class="mt-5 space-y-4" novalidate>
        @csrf
        @include('partials.login-fields')

        <button type="submit" class="w-full py-3.5 rounded-xl bg-brand text-ink hover:bg-brand-deep hover:text-white font-extrabold text-[15px] transition">
            {{ __('common.sign_in') }}
        </button>
    </form>
</x-layouts.auth>
