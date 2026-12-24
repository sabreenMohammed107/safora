{{-- «بيانات الخطة» (11_ClientCenter): the product's HACCP plan document in the portal, the same sections as the
     admin's (5_HACCPPlans). The stages, hazards and limits are the branch's plan (edited on the plan page); the
     document control, description, raw materials and site tables are SAFORA's until the branch saves its own copy. --}}
@php
    use App\Services\Forms\FormText;
    use App\Services\Haccp\LibrarySchema;

    $locale = app()->getLocale();
    $refTables = LibrarySchema::refTables();
    $cell = fn (array $row, string $key): string => FormText::in(is_array($row[$key] ?? null) ? $row[$key] : (string) ($row[$key] ?? ''), $locale);
    $sections = [
        'doc' => 'fa-file-shield', 'team' => 'fa-people-group', 'product' => 'fa-box-open', 'raw' => 'fa-wheat-awn', 'flow' => 'fa-diagram-project',
        'method' => 'fa-scale-balanced', 'hazards' => 'fa-biohazard', 'decision' => 'fa-code-branch', 'ccp' => 'fa-crosshairs', 'oprp' => 'fa-gears',
        'prp' => 'fa-list-check', 'monitor' => 'fa-clipboard-list', 'verify' => 'fa-stamp', 'deviation' => 'fa-triangle-exclamation',
    ];
    $config = [
        'plan' => $plan,
        'docNo' => $docNo,
        'hazards' => $generalHazards,
        'library' => $library,
        'sections' => array_keys($sections),
        'lockStructure' => true,
        'saveUrl' => route('portal.product-plans.document.update', $product->code),
        'materialUrl' => route('portal.product-plans.document.material', [$product->code, '__KEY__']),
        'suggestedUrl' => route('portal.product-plans.document.suggested', $product->code),
        'roles' => __('plans.raw.roles'),
        'allergens' => __('plans.allergens'),
        'items' => __('plans.product.items'),
        't' => [
            'rows' => __('plans.product.rows'),
            'errors' => __('plans.errors'),
            'cancelled' => __('plans.flash.cancelled'),
            'removeStage' => __('plans.flow.remove_confirm'),
            'restoreRaw' => __('plans.raw.restore_confirm'),
            'noNumber' => __('plans.flow.no_number'),
            'validated' => __('reference.limits.validated'),
        ],
    ];
    $restoreConfirm = $branch ? __('product_plans.document.restore_confirm', ['branch' => $branch->name, 'code' => $product->code]) : '';
@endphp

<x-layouts.portal :title="__('product_plans.document.title').' · '.$product->name">
    @include('admin.haccp.partials.document-styles')

    <div x-data="haccpPlanPage(@js($config))" class="space-y-4">
        {{-- Header: back to the plan, product, document number, copy state, edit / save --}}
        <div class="card p-4 flex flex-wrap items-center gap-3">
            <a href="{{ route('portal.product-plans.show', $product->code) }}" class="w-9 h-9 rounded-lg border border-black/10 text-ink/60 hover:bg-canvas flex items-center justify-center" aria-label="{{ __('product_plans.document.back') }}" title="{{ __('product_plans.document.back') }}">
                <i class="fa-solid fa-arrow-right ltr:rotate-180"></i>
            </a>
            <div class="min-w-0">
                <p class="font-mono text-[11px] font-bold tracking-[.12em] text-teal-deep" dir="ltr">{{ __('product_plans.document.eyebrow') }} · {{ $product->code }} · {{ $docNo }}</p>
                <h1 class="font-extrabold text-xl">{{ __('product_plans.document.title') }} · {{ $product->name }}</h1>
            </div>
            <div class="ms-auto flex flex-wrap items-center gap-2">
                @if ($copy)
                    <span class="pill bg-brand-soft text-brand-deep" title="{{ __('product_plans.show.last_edit', ['date' => $copy->updated_at?->format('Y-m-d H:i'), 'name' => $copy->editor?->name ?? '—']) }}">
                        <i class="fa-solid fa-code-branch text-[10px]"></i> {{ __('product_plans.document.branch_copy', ['branch' => $branch->name]) }}
                    </span>
                @else
                    <span class="pill bg-teal-soft text-teal-deep"><i class="fa-solid fa-shield-heart text-[10px]"></i> {{ __('product_plans.document.safora_document') }}</span>
                @endif
                @if ($canEdit)
                    <button type="button" x-show="!editMode" @click="startEdit()" class="btn-dark"><i class="fa-solid fa-pen"></i> {{ __('product_plans.document.edit') }}</button>
                    <button type="button" x-show="editMode" x-cloak @click="cancelEdit()" class="btn-ghost"><i class="fa-solid fa-rotate-left"></i> {{ __('plans.cancel') }}</button>
                    <button type="button" x-show="editMode" x-cloak @click="saveEdit().then(() => ! editMode && ! saving && window.location.reload())" :disabled="saving" class="btn-primary"><i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-check'"></i> {{ __('plans.save') }}</button>
                    @if ($copy)
                        <form method="POST" action="{{ route('portal.product-plans.document.restore', $product->code) }}" x-show="!editMode" onsubmit="return confirm(@js($restoreConfirm))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-ghost"><i class="fa-solid fa-rotate-left"></i> {{ __('product_plans.document.restore') }}</button>
                        </form>
                    @endif
                @endif
            </div>
        </div>

        {{-- Copy state: all branches (read-only) · SAFORA's document · branch copy · updated by SAFORA after copying --}}
        @if (! $branch)
            <p class="rounded-xl bg-teal-soft px-4 py-2.5 text-[12.5px] font-bold text-teal-deep"><i class="fa-solid fa-layer-group"></i> {{ __('product_plans.document.all_branches_note') }}</p>
        @elseif (! $copy)
            <p class="card px-4 py-2.5 text-[12.5px] text-ink/70"><i class="fa-solid fa-circle-info text-teal-deep"></i> {{ __('product_plans.document.safora_note') }}
                @if ($canEdit) {{ __('product_plans.document.safora_note_edit', ['branch' => $branch->name]) }} @endif</p>
        @else
            <p class="card px-4 py-2.5 text-[12.5px] text-ink/70"><i class="fa-solid fa-code-branch text-brand-deep"></i> {{ __('product_plans.document.copy_note', ['branch' => $branch->name]) }}</p>
        @endif
        @if ($outdated)
            <div class="rounded-xl bg-amber-soft border border-amber/30 px-4 py-2.5 text-[12.5px] font-bold text-amber-deep flex flex-wrap items-center gap-2">
                <i class="fa-solid fa-bell"></i> {{ __('product_plans.document.outdated') }}
                @if ($canEdit)
                    <form method="POST" action="{{ route('portal.product-plans.document.restore', $product->code) }}" class="ms-auto" onsubmit="return confirm(@js($restoreConfirm))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-white border border-amber/40 text-[11.5px]">{{ __('product_plans.document.restore_updated') }}</button>
                    </form>
                @endif
            </div>
        @endif
        @if ($branch && ! $canEdit)
            <p class="text-[12px] text-ink/55 px-1"><i class="fa-solid fa-lock text-[10px]"></i> {{ __('product_plans.document.read_only') }}</p>
        @endif

        @include('partials.plan-document.sections', ['portal' => true])
    </div>

    @include('admin.haccp.product-plans.script')
</x-layouts.portal>
