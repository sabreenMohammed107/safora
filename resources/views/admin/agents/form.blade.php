@php($editing = $agent->exists)

<x-layouts.admin :title="$editing ? $agent->name : __('agents.admin.new')" eyebrow="AGENTS" :heading="$editing ? $agent->name : __('agents.admin.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.agents.index') }}" class="hover:text-ink">{{ __('agents.admin.title') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ $editing ? $agent->name : __('agents.admin.new') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ $editing ? route('admin.agents.update', $agent) : route('admin.agents.store') }}"
          class="card p-5 max-w-3xl grid sm:grid-cols-2 gap-4">
        @csrf
        @if ($editing) @method('PUT') @endif

        <label class="block">
            <span class="lbl">{{ __('common.fields.name') }} *</span>
            <input name="name" value="{{ old('name', $agent->name) }}" required class="fld">
            @error('name')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('agents.fields.city') }}</span>
            <input name="city" value="{{ old('city', $agent->city) }}" class="fld">
            @error('city')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('common.fields.email') }} *</span>
            <input name="email" type="email" value="{{ old('email', $agent->email) }}" required dir="ltr" autocomplete="off" class="fld font-mono">
            @error('email')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('common.fields.phone') }}</span>
            <input name="phone" value="{{ old('phone', $agent->phone) }}" dir="ltr" placeholder="+966 5X XXX XXXX" class="fld font-mono">
            @error('phone')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('common.fields.password') }}</span>
            <input name="password" type="password" dir="ltr" autocomplete="new-password" class="fld font-mono">
            <p class="mt-1 text-[11px] text-ink/50">{{ $editing ? __('accounts.password.admin_edit_hint') : __('accounts.password.generate_hint') }}</p>
            @error('password')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('common.fields.password_confirmation') }}</span>
            <input name="password_confirmation" type="password" dir="ltr" autocomplete="new-password" class="fld font-mono">
        </label>
        <label class="block">
            <span class="lbl">{{ __('common.language') }}</span>
            <select name="locale" class="fld">
                @foreach (config('safora.locales') as $code => $locale)
                    <option value="{{ $code }}" @selected(old('locale', $agent->locale ?? 'ar') === $code)>{{ $locale['name'] }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex items-center gap-2 pt-6">
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" class="w-4 h-4 accent-brand" @checked(old('active', $agent->active ?? true))>
            <span class="text-sm font-bold">{{ __('common.active') }}</span>
        </label>
        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('agents.fields.notes') }}</span>
            <textarea name="notes" rows="3" class="fld">{{ old('notes', $agent->notes) }}</textarea>
            @error('notes')<p class="fld-error">{{ $message }}</p>@enderror
        </label>

        <div class="sm:col-span-2 flex justify-end gap-2 pt-2 border-t border-black/5">
            <a href="{{ $editing ? route('admin.agents.show', $agent) : route('admin.agents.index') }}" class="btn-ghost">{{ __('common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('common.save') }}</button>
        </div>
    </form>
</x-layouts.admin>
