{{-- An agent adds a client: registration fields plus the plan and billing cycle asked for. It lands as "pending" until SAFORA approves it. --}}
<x-layouts.agent :title="__('agents.area.new_client')" eyebrow="NEW CLIENT" :heading="__('agents.area.new_client')" :intro="__('agents.clients.create_intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('agent.clients.index') }}" class="hover:text-ink">{{ __('agents.area.clients') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('agents.area.new_client') }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ route('agent.clients.store') }}" enctype="multipart/form-data" class="card p-5 max-w-3xl space-y-5" novalidate>
        @csrf

        @include('partials.new-client-fields')

        <fieldset class="rounded-xl border border-brand/30 bg-brand-soft/40 p-4 grid sm:grid-cols-2 gap-4">
            <legend class="px-1 text-[12px] font-extrabold text-brand-deep">{{ __('agents.clients.plan_section') }}</legend>
            <label class="block">
                <span class="lbl">{{ __('admin.clients.fields.plan') }} *</span>
                <select name="plan_id" required class="fld">
                    <option value="">{{ __('common.choose') }}</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->id }}" @selected(old('plan_id') == $plan->id)>{{ $plan->name }} — {{ number_format((float) $plan->price_monthly) }} {{ __('common.currency') }}/{{ __('common.cycles.monthly') }}</option>
                    @endforeach
                </select>
                @error('plan_id')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block">
                <span class="lbl">{{ __('admin.clients.fields.cycle') }} *</span>
                <select name="cycle" required class="fld">
                    @foreach ($cycles as $cycle)
                        <option value="{{ $cycle->value }}" @selected(old('cycle') === $cycle->value)>{{ __('common.cycles.'.$cycle->value) }}</option>
                    @endforeach
                </select>
                @error('cycle')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <p class="sm:col-span-2 text-[11.5px] text-ink/60">{{ __('agents.clients.plan_hint') }}</p>
        </fieldset>

        <div class="flex justify-end gap-2 pt-4 border-t border-black/5">
            <a href="{{ route('agent.clients.index') }}" class="btn-ghost">{{ __('common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-building-circle-check"></i> {{ __('admin.clients.create.submit') }}</button>
        </div>
    </form>
</x-layouts.agent>
