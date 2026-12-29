@php
    use App\Services\Haccp\Drafts\DraftSummary;
    use App\Services\Haccp\Drafts\PlanDraftBuilder;

    $product = $data['product'];
@endphp
<x-layouts.admin :title="$draft->code.' · '.$draft->productName()" :eyebrow="'DRAFT · '.$draft->code" :heading="$draft->productName()"
                 :intro="__('assistant.drafts.sources.'.$draft->source).($draft->source_file ? ' · '.$draft->source_file : '').' · '.__('assistant.drafts.statuses.'.$draft->status)">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.reference.plan-drafts.index') }}" class="hover:text-ink">{{ __('assistant.drafts.nav') }}</a>
        <i class="fa-solid fa-chevron-left ltr:rotate-180 text-[10px]"></i>
        <span class="font-bold text-ink font-mono" dir="ltr">{{ $draft->code }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
            @if ($draft->isOpen())
                @if ($summary['suggestions'] > 0)
                    <form method="POST" action="{{ route('admin.reference.plan-drafts.decide', $draft) }}">
                        @csrf
                        <input type="hidden" name="key" value="all">
                        <input type="hidden" name="decision" value="accept">
                        <button type="submit" class="btn-ghost"><i class="fa-solid fa-check-double"></i> {{ __('assistant.drafts.accept_all') }}</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.reference.plan-drafts.destroy', $draft) }}" onsubmit="return confirm(@js(__('assistant.drafts.discard_confirm', ['code' => $draft->code])))">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn-danger"><i class="fa-solid fa-ban"></i> {{ __('assistant.drafts.discard') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.reference.plan-drafts.commit', $draft) }}" onsubmit="return confirm(@js(__('assistant.drafts.create_confirm')))">
                    @csrf
                    <button type="submit" class="btn-primary" @disabled($problems !== [])><i class="fa-solid fa-circle-plus"></i> {{ __('assistant.drafts.create') }}</button>
                </form>
            @elseif ($draft->product)
                <a href="{{ route('admin.reference.products.show', $draft->product) }}" class="btn-primary"><i class="fa-solid fa-diagram-project"></i> {{ __('assistant.drafts.open_product', ['code' => $draft->product->code]) }}</a>
            @endif
        </div>
    </x-slot:actions>

    {{-- Counts --}}
    <section class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
        @foreach (['stages' => 'bg-white', 'hazards' => 'bg-white', 'ccp' => 'bg-rose-soft', 'oprp' => 'bg-amber-soft', 'limits' => 'bg-emerald-soft', 'ccp_without_limit' => 'bg-rose-soft', 'suggestions' => 'bg-brand-soft'] as $key => $tone)
            <div class="card p-3 {{ $tone }}">
                <p class="text-[11px] font-bold text-ink/60">{{ __('assistant.card.'.($key === 'ccp_without_limit' ? 'missing_limits' : $key)) }}</p>
                <p class="text-2xl font-extrabold font-mono">{{ $summary[$key] }}</p>
            </div>
        @endforeach
    </section>

    @if ($draft->isOpen() && ($issues !== [] || $data['notes'] !== []))
        <section class="grid lg:grid-cols-2 gap-4">
            @if ($issues !== [])
                <div class="card p-4 border-s-4 border-amber">
                    <h2 class="font-extrabold text-[14px] mb-2"><i class="fa-solid fa-list-check text-amber-deep me-1"></i> {{ __('assistant.drafts.issues') }}</h2>
                    <ul class="list-disc ps-5 space-y-1 text-[13px] text-ink/80">
                        @foreach ($issues as $issue)<li>{{ $issue }}</li>@endforeach
                    </ul>
                </div>
            @endif
            @if ($data['notes'] !== [])
                <details class="card p-4">
                    <summary class="font-extrabold text-[14px] cursor-pointer"><i class="fa-solid fa-file-excel text-emerald-deep me-1"></i> {{ __('assistant.drafts.notes') }} ({{ count($data['notes']) }})</summary>
                    <ul class="list-disc ps-5 space-y-1 text-[12.5px] text-ink/75 mt-2">
                        @foreach ($data['notes'] as $note)<li>{{ \App\Services\Haccp\Drafts\PlanDraftBuilder::say($note) }}</li>@endforeach
                    </ul>
                </details>
            @endif
        </section>
    @endif

    {{-- Product details --}}
    <section class="card p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <h2 class="font-extrabold text-[15px]">{{ __('assistant.drafts.product') }}</h2>
            @include('admin.reference.plan-drafts.partials.origin', ['origin' => $product['origin']])
        </div>
        @if ($draft->isOpen())
            <form method="POST" action="{{ route('admin.reference.plan-drafts.update', $draft) }}" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @csrf @method('PUT')
                <label class="block"><span class="lbl">{{ __('reference.fields.name') }} (AR)</span>
                    <input name="name[ar]" value="{{ old('name.ar', $product['name']['ar'] ?? '') }}" required class="fld" dir="rtl">
                    @error('name.ar')<span class="fld-error">{{ $message }}</span>@enderror
                </label>
                <label class="block"><span class="lbl">{{ __('reference.fields.name') }} (EN)</span>
                    <input name="name[en]" value="{{ old('name.en', $product['name']['en'] ?? '') }}" class="fld" dir="ltr">
                </label>
                <label class="block"><span class="lbl">{{ __('reference.fields.batch_code') }}</span>
                    <input name="batch_code" value="{{ old('batch_code', $product['batch_code']) }}" class="fld font-mono" dir="ltr" maxlength="8">
                    @error('batch_code')<span class="fld-error">{{ $message }}</span>@enderror
                </label>
                <label class="block"><span class="lbl">{{ __('reference.fields.sector') }}</span>
                    <select name="sector" required class="fld">
                        <option value="">—</option>
                        @foreach ($sectors as $sector)<option value="{{ $sector->key }}" @selected(old('sector', $product['sector']) === $sector->key)>{{ $sector->key }} · {{ $sector->name }}</option>@endforeach
                    </select>
                    @error('sector')<span class="fld-error">{{ $message }}</span>@enderror
                </label>
                <label class="block"><span class="lbl">{{ __('reference.fields.storage_type') }}</span>
                    <select name="storage" required class="fld">
                        <option value="">—</option>
                        @foreach ($storageTypes as $type)<option value="{{ $type->code }}" @selected(old('storage', $product['storage']) === $type->code)>{{ $type->name }}</option>@endforeach
                    </select>
                    @error('storage')<span class="fld-error">{{ $message }}</span>@enderror
                </label>
                <label class="block"><span class="lbl">{{ __('reference.fields.activity') }}</span>
                    <input name="activity" value="{{ old('activity', $product['activity']) }}" class="fld" maxlength="120">
                </label>
                <label class="block sm:col-span-2 lg:col-span-3"><span class="lbl">{{ __('reference.fields.recall_example') }}</span>
                    <input name="recall_example" value="{{ old('recall_example', $product['recall_example']) }}" class="fld" maxlength="500">
                </label>
                <div class="sm:col-span-2 lg:col-span-3"><button type="submit" class="btn-dark"><i class="fa-solid fa-floppy-disk"></i> {{ __('assistant.drafts.save') }}</button></div>
            </form>
        @else
            <dl class="grid sm:grid-cols-3 gap-3 text-[13px]">
                <div><dt class="lbl">{{ __('reference.fields.sector') }}</dt><dd>{{ $product['sector'] ?? '—' }}</dd></div>
                <div><dt class="lbl">{{ __('reference.fields.storage_type') }}</dt><dd>{{ $product['storage'] ?? '—' }}</dd></div>
                <div><dt class="lbl">{{ __('reference.fields.batch_code') }}</dt><dd class="font-mono">{{ $product['batch_code'] ?? '—' }}</dd></div>
            </dl>
        @endif
    </section>

    {{-- The plan --}}
    <section class="space-y-3">
        <h2 class="font-extrabold text-[15px]">{{ __('assistant.drafts.plan') }}</h2>

        @forelse ($data['stages'] as $index => $stage)
            <article id="item-{{ $stage['key'] }}" x-data="{ editing: @js(old('_key') === $stage['key']) }" @class(['card overflow-hidden scroll-mt-20', 'opacity-60' => $stage['status'] === 'rejected', 'border-2 border-dashed border-brand/50' => $stage['status'] === 'suggested'])>
                <header class="px-4 py-3 bg-canvas/60 border-b border-black/5 flex flex-wrap items-center gap-2">
                    <span class="h-7 w-7 rounded-full bg-ink text-white text-[12px] font-bold inline-flex items-center justify-center">{{ $index + 1 }}</span>
                    <h3 class="font-extrabold text-[14px]">{{ \App\Services\Forms\FormText::in($stage['name'] ?? '') }}@if (app()->getLocale() === 'ar' && ($stage['name']['en'] ?? null))<span class="text-ink/50 font-normal text-[12px] ms-1" dir="ltr">{{ $stage['name']['en'] }}</span>@endif</h3>
                    @if ($stage['is_conditional'])<span class="pill bg-canvas text-ink/60 text-[11px]">{{ __('reference.stages.conditional') }}</span>@endif
                    <span class="font-mono text-[10.5px] text-ink/40" dir="ltr">{{ $stage['key'] }}</span>
                    <span class="ms-auto inline-flex flex-wrap items-center gap-2">
                        @include('admin.reference.plan-drafts.partials.origin', ['origin' => $stage['origin']])
                        @include('admin.reference.plan-drafts.partials.decision', ['key' => $stage['key'], 'status' => $stage['status']])
                        @include('admin.reference.plan-drafts.partials.edit-button')
                        @include('admin.reference.plan-drafts.partials.remove', ['key' => $stage['key']])
                    </span>
                </header>
                <div class="px-4" x-show="editing" x-cloak>
                    @include('admin.reference.plan-drafts.partials.item-form', ['kind' => 'stage', 'item' => $stage])
                </div>
                @if ($stage['status'] === 'suggested')
                    <p class="px-4 pt-2 text-[12px] text-brand-deep">{{ __('assistant.drafts.stage_suggested_note') }}</p>
                @endif

                <div class="divide-y divide-black/5">
                    @forelse ($stage['hazards'] as $hazard)
                        @php
                            $class = DraftSummary::suggestedClass($hazard, $classifier);
                            $accepted = DraftSummary::acceptedLimits($hazard);
                        @endphp
                        <div id="item-{{ $hazard['key'] }}" x-data="{ editing: @js(old('_key') === $hazard['key']) }" @class(['px-4 py-3 space-y-2 scroll-mt-20', 'opacity-55' => $hazard['status'] === 'rejected'])>
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($hazard['hazard'])
                                    <span class="font-mono text-[12px] font-bold" dir="ltr">{{ $hazard['hazard'] }}</span>
                                    <span class="font-bold text-[13px]">{{ $hazardNames[$hazard['hazard']] ?? '' }}</span>
                                @else
                                    <span class="pill bg-amber-soft text-amber-deep text-[11px]"><i class="fa-solid fa-plus me-0.5"></i>{{ __('assistant.drafts.new_hazard') }}</span>
                                    <span class="font-bold text-[13px]">{{ \App\Services\Forms\FormText::in($hazard['new_hazard']['name'] ?? '') }}</span>
                                    @if ($hazard['new_hazard']['group'] ?? null)<span class="text-[11.5px] text-ink/55">{{ __('hazards.groups.'.$hazard['new_hazard']['group']) }}</span>@endif
                                @endif
                                <span class="pill text-[11px] {{ \App\Models\StageHazard::scoreBadgeClasses($hazard['severity'] !== null && $hazard['likelihood'] !== null ? $hazard['severity'] * $hazard['likelihood'] : null) }}" dir="ltr">S×L {{ $hazard['severity'] ?? '?' }}×{{ $hazard['likelihood'] ?? '?' }}</span>
                                @if ($class)<span class="pill text-[11px] {{ $class->badgeClasses() }}">{{ $class->value }}</span>@endif
                                <span class="font-mono text-[10.5px] text-ink/40" dir="ltr">{{ $hazard['key'] }}</span>
                                <span class="ms-auto inline-flex flex-wrap items-center gap-2">
                                    @include('admin.reference.plan-drafts.partials.origin', ['origin' => $hazard['origin']])
                                    @include('admin.reference.plan-drafts.partials.decision', ['key' => $hazard['key'], 'status' => $hazard['status']])
                                    @include('admin.reference.plan-drafts.partials.edit-button')
                                    @include('admin.reference.plan-drafts.partials.remove', ['key' => $hazard['key']])
                                </span>
                            </div>
                            @include('admin.reference.plan-drafts.partials.item-form', ['kind' => 'hazard', 'item' => $hazard])

                            @if (($hazard['sl_status'] ?? null) && ($hazard['sl_origin']['type'] ?? null) !== 'admin')
                                <div class="flex flex-wrap items-center gap-2 text-[12px] ps-4 border-s-2 border-brand/40">
                                    <span class="font-bold">{{ __('assistant.drafts.sl_suggested') }}: {{ $hazard['severity'] }}×{{ $hazard['likelihood'] }}</span>
                                    @include('admin.reference.plan-drafts.partials.origin', ['origin' => $hazard['sl_origin']])
                                    @include('admin.reference.plan-drafts.partials.decision', ['key' => $hazard['key'].':sl', 'status' => $hazard['sl_status']])
                                </div>
                            @endif

                            @if (($hazard['control_measure']['ar'] ?? '') !== '')
                                <p class="text-[12.5px] text-ink/70"><i class="fa-solid fa-shield-halved text-teal-deep me-1"></i>{{ $hazard['control_measure']['ar'] }}</p>
                            @endif

                            @foreach ($hazard['limits'] as $limit)
                                <div id="item-{{ $limit['key'] }}" x-data="{ editing: @js(old('_key') === $limit['key']) }" @class(['ps-4 border-s-2 scroll-mt-20', 'border-emerald/50' => $limit['status'] === 'accepted', 'border-brand/50' => $limit['status'] === 'suggested', 'border-black/10 opacity-55' => $limit['status'] === 'rejected'])>
                                    <div class="flex flex-wrap items-center gap-2 text-[12.5px]">
                                        <i class="fa-solid fa-temperature-half text-rose-deep"></i>
                                        <span class="font-bold" dir="auto">{{ DraftSummary::limitSummary($limit['fields']) ?: '—' }}</span>
                                        @if (($limit['fields']['monitoring']['ar'] ?? '') !== '')<span class="text-ink/55">· {{ $limit['fields']['monitoring']['ar'] }}</span>@endif
                                        <span class="ms-auto inline-flex flex-wrap items-center gap-2">
                                            @include('admin.reference.plan-drafts.partials.origin', ['origin' => $limit['origin']])
                                            @include('admin.reference.plan-drafts.partials.decision', ['key' => $limit['key'], 'status' => $limit['status']])
                                            @include('admin.reference.plan-drafts.partials.edit-button')
                                            @include('admin.reference.plan-drafts.partials.remove', ['key' => $limit['key']])
                                        </span>
                                    </div>
                                    @include('admin.reference.plan-drafts.partials.item-form', ['kind' => 'limit', 'item' => $limit])
                                </div>
                            @endforeach

                            @if (in_array($class?->value, ['CCP', 'OPRP'], true) && $accepted === [])
                                <p class="text-[12px] text-rose-deep ps-4 border-s-2 border-rose/40"><i class="fa-solid fa-circle-exclamation me-1"></i>{{ __('assistant.drafts.empty_card') }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="px-4 py-3 text-[12.5px] text-ink/50">{{ __('assistant.issues.stage_without_hazards', ['stage' => $stage['name']['ar'] ?? '']) }}</p>
                    @endforelse
                </div>
            </article>
        @empty
            <p class="card p-6 text-center text-ink/55">{{ __('assistant.drafts.no_stages') }}</p>
        @endforelse
    </section>
</x-layouts.admin>
