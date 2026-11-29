<x-layouts.agent :title="__('accounts.profile.title')" eyebrow="MY PROFILE" :heading="__('accounts.profile.title')">
    <x-slot:breadcrumbs><span class="font-bold text-ink">{{ __('accounts.profile.title') }}</span></x-slot:breadcrumbs>

    <div class="max-w-3xl space-y-5">
        <section class="card">
            <header class="px-5 py-4 border-b border-black/5"><h2 class="font-extrabold">{{ __('accounts.profile.details') }}</h2></header>
            <form method="POST" action="{{ route('agent.profile.update') }}" class="p-5 grid sm:grid-cols-2 gap-4">
                @csrf
                @method('PUT')
                <label class="block">
                    <span class="lbl">{{ __('common.fields.name') }} *</span>
                    <input name="name" value="{{ old('name', $agent->name) }}" required class="fld">
                    @error('name')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <div>
                    <p class="lbl">{{ __('common.fields.email') }}</p>
                    <p class="mt-2 font-mono font-bold" dir="ltr">{{ $agent->email }}</p>
                </div>
                <label class="block">
                    <span class="lbl">{{ __('common.fields.phone') }}</span>
                    <input name="phone" value="{{ old('phone', $agent->phone) }}" dir="ltr" class="fld font-mono">
                    @error('phone')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('agents.fields.city') }}</span>
                    <input name="city" value="{{ old('city', $agent->city) }}" class="fld">
                    @error('city')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('common.language') }}</span>
                    <select name="locale" class="fld">
                        @foreach (config('safora.locales') as $code => $locale)
                            <option value="{{ $code }}" @selected(old('locale', $agent->locale) === $code)>{{ $locale['name'] }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="sm:col-span-2 flex items-center justify-between gap-3 pt-2 border-t border-black/5">
                    <p class="text-[12px] text-ink/60"><i class="fa-solid fa-handshake text-brand-deep"></i> {{ __('agents.area.role') }} · <span class="font-mono">{{ $agent->code }}</span></p>
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('common.save') }}</button>
                </div>
            </form>
        </section>

        @include('partials.own-password-form', ['action' => route('agent.profile.password'), 'mustChange' => $agent->must_change_password])
    </div>
</x-layouts.agent>
