{{-- Where a draft item came from: $origin = {type, ref, reason}. --}}
@php
    $styles = [
        'excel' => 'bg-emerald-soft text-emerald-deep',
        'similar' => 'bg-teal-soft text-teal-deep',
        'admin' => 'bg-canvas text-ink/70',
        'assistant' => 'bg-brand-soft text-brand-deep',
    ];
    $icons = ['excel' => 'fa-file-excel', 'similar' => 'fa-copy', 'admin' => 'fa-user', 'assistant' => 'fa-wand-magic-sparkles'];
@endphp
<span class="inline-flex flex-wrap items-center gap-1 text-[11px]">
    <span class="pill {{ $styles[$origin['type']] ?? 'bg-canvas text-ink/60' }}" title="{{ $origin['ref'] }}">
        <i class="fa-solid {{ $icons[$origin['type']] ?? 'fa-circle' }} me-0.5"></i>{{ __('assistant.drafts.origins.'.$origin['type']) }}
    </span>
    @if (! in_array($origin['ref'] ?? '', ['', 'chat', 'edit'], true))
        <span class="font-mono text-ink/55" dir="auto">{{ $origin['ref'] }}</span>
    @endif
    @if ($origin['reason'] ?? null)
        <span class="text-ink/60">· {{ \App\Services\Haccp\Drafts\PlanDraftBuilder::say($origin['reason']) }}</span>
    @endif
</span>
