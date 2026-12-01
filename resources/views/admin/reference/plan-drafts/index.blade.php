<x-layouts.admin :title="__('assistant.drafts.title')" :eyebrow="'ASSISTANT · DRAFTS'" :heading="__('assistant.drafts.title')" :intro="__('assistant.drafts.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.reference.products.index') }}" class="hover:text-ink">{{ __('reference.nav.products') }}</a>
        <i class="fa-solid fa-chevron-left ltr:rotate-180 text-[10px]"></i>
        <span class="font-bold text-ink">{{ __('assistant.drafts.nav') }}</span>
    </x-slot:breadcrumbs>

    <section class="card">
        <div class="p-4 border-b border-black/5 flex flex-wrap gap-2">
            @foreach (__('assistant.drafts.statuses') as $key => $label)
                <a href="{{ route('admin.reference.plan-drafts.index', ['status' => $key]) }}"
                   @class(['pill px-3! py-1.5!', 'bg-ink text-white' => $status === $key, 'bg-canvas text-ink/70 hover:bg-brand-soft' => $status !== $key])>{{ $label }}</a>
            @endforeach
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[860px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.code') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('reference.fields.name') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('assistant.drafts.plan') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('library.common.status') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('assistant.drafts.by') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($drafts as $draft)
                        @php
                            $counts = $draft->summary();
                        @endphp
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 whitespace-nowrap font-mono text-[12px] font-bold" dir="ltr">{{ $draft->code }}</td>
                            <td class="px-4 py-2.5">
                                <a href="{{ route('admin.reference.plan-drafts.show', $draft) }}" class="font-bold hover:underline hover:text-brand-deep">{{ $draft->productName() }}</a>
                                <span class="block text-[11.5px] text-ink/60">{{ __('assistant.drafts.sources.'.$draft->source) }}@if ($draft->source_file) · {{ $draft->source_file }}@endif</span>
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="flex flex-wrap gap-1 text-[11px]">
                                    <span class="pill bg-canvas text-ink/70">{{ $counts['stages'] }} {{ __('assistant.card.stages') }}</span>
                                    <span class="pill bg-rose-soft text-rose-deep">{{ $counts['ccp'] }} CCP</span>
                                    @if ($counts['ccp_without_limit'] > 0)<span class="pill bg-rose-soft text-rose-deep">{{ $counts['ccp_without_limit'] }} {{ __('assistant.card.missing_limits') }}</span>@endif
                                    @if ($counts['suggestions'] > 0)<span class="pill bg-brand-soft text-brand-deep">{{ $counts['suggestions'] }} {{ __('assistant.card.suggestions') }}</span>@endif
                                </div>
                            </td>
                            <td class="px-4 py-2.5">
                                <span @class(['pill', 'bg-amber-soft text-amber-deep' => $draft->status === 'draft', 'bg-emerald-soft text-emerald-deep' => $draft->status === 'created', 'bg-canvas text-ink/55' => $draft->status === 'discarded'])>{{ __('assistant.drafts.statuses.'.$draft->status) }}</span>
                                @if ($draft->product)<a href="{{ route('admin.reference.products.show', $draft->product) }}" class="block font-mono text-[11px] text-brand-deep hover:underline mt-1" dir="ltr">{{ $draft->product->code }}</a>@endif
                            </td>
                            <td class="px-4 py-2.5 text-[12px] text-ink/70">{{ $draft->admin?->name ?? '—' }}<span class="block text-[11px] text-ink/50">{{ $draft->created_at->diffForHumans() }}</span></td>
                            <td class="px-4 py-2.5 text-end">
                                <a href="{{ route('admin.reference.plan-drafts.show', $draft) }}" class="btn-ghost px-2.5!" title="{{ __('assistant.review_draft') }}" aria-label="{{ __('assistant.review_draft') }}: {{ $draft->code }}"><i class="fa-solid fa-diagram-project"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink/55">{{ __('assistant.drafts.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($drafts->hasPages())<div class="px-4 py-3 border-t border-black/5">{{ $drafts->links() }}</div>@endif
    </section>
</x-layouts.admin>
