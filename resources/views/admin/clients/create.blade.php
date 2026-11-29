{{-- An admin adds a client with the registration form's fields; it lands as "pending" (source: admin) for the usual review. --}}
<x-layouts.admin :title="__('admin.clients.create.title')" eyebrow="NEW CLIENT" :heading="__('admin.clients.create.heading')" :intro="__('admin.clients.create.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.dashboard') }}" class="hover:text-ink">{{ __('admin.nav.dashboard') }}</a>
        <span class="text-ink/30">/</span>
        <a href="{{ route('admin.clients.index') }}" class="hover:text-ink">{{ __('admin.nav.clients') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.clients.create.title') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ route('admin.clients.store') }}" enctype="multipart/form-data" class="card p-5 max-w-3xl space-y-5" novalidate>
        @csrf

        @include('partials.new-client-fields')

        @if ($agents->isNotEmpty())
            <label class="block">
                <span class="lbl">{{ __('agents.columns.agent') }}</span>
                <select name="agent_id" class="fld">
                    <option value="">{{ __('agents.no_agent') }}</option>
                    @foreach ($agents as $agent)
                        <option value="{{ $agent->id }}" @selected(old('agent_id') == $agent->id)>{{ $agent->name }} ({{ $agent->code }})</option>
                    @endforeach
                </select>
                <p class="mt-1 text-[11.5px] text-ink/55">{{ __('agents.admin.client_agent_hint') }}</p>
                @error('agent_id')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
        @endif

        <div class="flex justify-end gap-2 pt-4 border-t border-black/5">
            <a href="{{ route('admin.clients.index') }}" class="btn-ghost">{{ __('common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-building-circle-check"></i> {{ __('admin.clients.create.submit') }}</button>
        </div>
    </form>
</x-layouts.admin>
