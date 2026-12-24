@php
    use App\Enums\BillingCycle;
    use App\Enums\PlanModule;
    use App\Services\PriceQuote;
@endphp

<x-layouts.admin :title="__('admin.plans.title')" eyebrow="CLIENT MANAGEMENT & PORTAL" :heading="__('admin.clients.heading')" :intro="__('admin.clients.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.dashboard') }}" class="hover:text-ink">{{ __('admin.nav.dashboard') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.nav.plans') }}</span>
    </x-slot:breadcrumbs>
    <x-slot:actions><x-client-center-tabs active="plans" /></x-slot:actions>

    <p class="text-[13px] text-ink/70 max-w-2xl">{{ __('admin.plans.intro') }}</p>

    <div class="grid xl:grid-cols-2 gap-5 items-start">
        @foreach ($plans as $plan)
            @php
                $inherited = $plan->inheritedModules();
                $own = $plan->modules->pluck('module_key')->all();
                $isEditing = old('plan_code') === $plan->code;
                $value = fn (string $field, mixed $default): mixed => $isEditing ? old($field, $default) : $default;
                $checkedModules = $isEditing ? old('modules', []) : array_map(fn (PlanModule $module): string => $module->value, $own);
            @endphp

            <form method="POST" action="{{ route('admin.plans.update', $plan) }}" class="card" x-data="{ dirty: false }" @input="dirty = true" @change="dirty = true">
                @csrf
                @method('PUT')
                <input type="hidden" name="plan_code" value="{{ $plan->code }}">

                <header class="px-5 py-4 border-b border-black/5 flex flex-wrap items-center gap-3">
                    <span class="w-11 h-11 rounded-xl bg-brand-soft text-brand-deep flex items-center justify-center text-lg">
                        <i class="fa-solid {{ $plan->includes_plan_id ? 'fa-award' : 'fa-shield-heart' }}"></i>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="font-mono text-[11px] text-ink/50">{{ $plan->code }}</p>
                        <h2 class="text-lg font-extrabold truncate">{{ $plan->name }}</h2>
                    </div>
                    <span class="pill bg-teal-soft text-teal-deep">{{ trans_choice('admin.plans.subscribers', $plan->subscriptions_count, ['count' => $plan->subscriptions_count]) }}</span>
                </header>

                @if ($isEditing && $errors->any())
                    <div class="mx-5 mt-4 rounded-xl bg-rose-soft px-4 py-3 text-[12.5px] font-bold text-rose-deep" role="alert">
                        <i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}
                    </div>
                @endif

                {{-- Name --}}
                <fieldset class="p-5 grid sm:grid-cols-2 gap-4 border-b border-black/5">
                    <legend class="sr-only">{{ __('admin.plans.sections.name') }}</legend>
                    <label class="block">
                        <span class="lbl">{{ __('admin.plans.fields.name_ar') }} *</span>
                        <input name="name[ar]" value="{{ $value('name.ar', $plan->getTranslation('name', 'ar', false)) }}" required dir="rtl" lang="ar" class="fld">
                    </label>
                    <label class="block">
                        <span class="lbl">{{ __('admin.plans.fields.name_en') }} *</span>
                        <input name="name[en]" value="{{ $value('name.en', $plan->getTranslation('name', 'en', false)) }}" required dir="ltr" lang="en" class="fld">
                    </label>
                </fieldset>

                {{-- Pricing --}}
                <fieldset class="p-5 border-b border-black/5">
                    <legend class="text-[12px] font-extrabold text-ink/70">{{ __('admin.plans.sections.pricing') }}</legend>
                    <div class="mt-3 grid grid-cols-2 gap-4">
                        @foreach (['price_monthly', 'price_annual', 'extra_branch_monthly', 'extra_branch_annual'] as $field)
                            <label class="block">
                                <span class="lbl">{{ __('admin.plans.fields.'.$field) }} *</span>
                                <input type="number" name="{{ $field }}" min="0" step="0.01" required value="{{ $value($field, $plan->{$field}) }}" class="fld font-mono" dir="ltr">
                                @if ($isEditing) @error($field)<p class="fld-error">{{ $message }}</p>@enderror @endif
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Branches & limits --}}
                <fieldset class="p-5 border-b border-black/5">
                    <legend class="text-[12px] font-extrabold text-ink/70">{{ __('admin.plans.sections.branches') }}</legend>
                    <div class="mt-3 grid sm:grid-cols-3 gap-4">
                        <label class="block">
                            <span class="lbl">{{ __('admin.plans.fields.included_branches') }} *</span>
                            <input type="number" name="included_branches" min="1" step="1" required value="{{ $value('included_branches', $plan->included_branches) }}" class="fld font-mono" dir="ltr">
                            @if ($isEditing) @error('included_branches')<p class="fld-error">{{ $message }}</p>@enderror @endif
                        </label>
                        @foreach (['max_sites', 'max_users'] as $field)
                            <label class="block">
                                <span class="lbl">{{ __('admin.plans.fields.'.$field) }}</span>
                                <input type="number" name="{{ $field }}" min="1" step="1" value="{{ $value($field, $plan->{$field}) }}" placeholder="∞" class="fld font-mono" dir="ltr">
                                <span class="mt-1 block text-[11px] text-ink/50">{{ __('admin.plans.unlimited') }}</span>
                                @if ($isEditing) @error($field)<p class="fld-error">{{ $message }}</p>@enderror @endif
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Modules --}}
                <fieldset class="p-5 border-b border-black/5">
                    <legend class="text-[12px] font-extrabold text-ink/70">{{ __('admin.plans.sections.modules') }}</legend>
                    @if ($inherited !== [])
                        <p class="mt-2 text-[11.5px] text-ink/60"><i class="fa-solid fa-link text-[10px]"></i> {{ __('admin.plans.inherited_hint', ['plan' => $plan->includedPlan->name]) }}</p>
                    @endif
                    <div class="mt-3 grid sm:grid-cols-2 gap-2">
                        @foreach (PlanModule::cases() as $module)
                            @php($isInherited = in_array($module, $inherited, true))
                            <label @class(['flex items-center gap-2.5 rounded-lg border px-3 py-2 text-[12.5px]', 'border-black/5 bg-canvas/70 cursor-not-allowed' => $isInherited, 'border-black/10 hover:bg-canvas/50 cursor-pointer' => ! $isInherited])>
                                <input type="checkbox" name="modules[]" value="{{ $module->value }}" class="accent-brand"
                                       @checked($isInherited || in_array($module->value, $checkedModules, true)) @disabled($isInherited)>
                                <i class="fa-solid {{ $module->icon() }} w-4 text-center text-ink/50 text-xs"></i>
                                <span class="font-bold flex-1">{{ $module->label() }}</span>
                                @if ($isInherited)
                                    <span class="text-[10px] font-bold text-teal-deep" title="{{ __('admin.plans.inherited', ['plan' => $plan->includedPlan->name]) }}"><i class="fa-solid fa-lock text-[9px]"></i></span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                    @if ($isEditing) @error('modules')<p class="fld-error">{{ $message }}</p>@enderror @endif
                </fieldset>

                {{-- Price preview (saved values, PricingService) --}}
                <div class="p-5 border-b border-black/5">
                    <p class="text-[12px] font-extrabold text-ink/70">{{ __('admin.plans.sections.preview') }}</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full text-[12.5px]">
                            <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                                <th class="px-3 py-2 text-start">{{ __('admin.plans.branches_column') }}</th>
                                @foreach (BillingCycle::cases() as $cycle)
                                    <th class="px-3 py-2 text-end">{{ __('common.cycles.'.$cycle->value) }}</th>
                                @endforeach
                            </tr></thead>
                            <tbody>
                                @foreach ($sampleBranches as $branches)
                                    <tr class="border-t border-black/5">
                                        <td class="px-3 py-2 font-mono">{{ $branches }}</td>
                                        @foreach (BillingCycle::cases() as $cycle)
                                            <td class="px-3 py-2 text-end font-mono" dir="ltr">{{ PriceQuote::toDecimal($quotes[$plan->id][$cycle->value][$branches]->total) }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex items-center gap-3 px-5 py-3">
                    <p x-show="dirty" x-cloak class="text-[12px] font-bold text-amber-deep"><i class="fa-solid fa-circle-dot text-[9px]"></i> {{ __('haccp.programs.unsaved') }}</p>
                    <button type="submit" class="btn-primary ms-auto"><i class="fa-solid fa-floppy-disk"></i> {{ __('admin.plans.save') }}</button>
                </div>
            </form>
        @endforeach
    </div>

    {{-- SAFORA's bank transfer details: shown to approved clients on the portal payment screen. --}}
    <form id="bank-details" method="POST" action="{{ route('admin.payment-settings.update') }}" class="card mt-5 scroll-mt-24">
        @csrf
        @method('PUT')
        <header class="px-5 py-4 border-b border-black/5">
            <h2 class="font-extrabold"><i class="fa-solid fa-building-columns text-brand-deep"></i> {{ __('admin.plans.bank.heading') }}</h2>
            <p class="mt-1 text-[12.5px] text-ink/60">{{ __('admin.plans.bank.intro') }}</p>
        </header>
        <div class="p-5 grid sm:grid-cols-2 gap-4">
            @foreach (['account_name' => false, 'bank_name' => false, 'iban' => true, 'account_number' => true] as $field => $mono)
                <label class="block">
                    <span class="lbl">{{ __('admin.plans.bank.'.$field) }}</span>
                    <input name="{{ $field }}" value="{{ old($field, $bank[$field]) }}" @class(['fld', 'font-mono' => $mono]) @if ($mono) dir="ltr" @endif>
                    @error($field)<p class="fld-error">{{ $message }}</p>@enderror
                </label>
            @endforeach
            <label class="block sm:col-span-2">
                <span class="lbl">{{ __('admin.plans.bank.note') }}</span>
                <textarea name="note" rows="3" class="fld">{{ old('note', $bank['note']) }}</textarea>
                @error('note')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
        </div>
        <div class="flex px-5 py-3 border-t border-black/5">
            <button type="submit" class="btn-primary ms-auto"><i class="fa-solid fa-floppy-disk"></i> {{ __('admin.plans.bank.save') }}</button>
        </div>
    </form>
</x-layouts.admin>
