@php use App\Enums\ProgramStatus; @endphp

<x-layouts.admin :title="__('library.plans.title')" eyebrow="HACCP COMMAND CENTER · PLAN TEMPLATES" :heading="__('library.plans.title')" :intro="__('library.plans.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.nav.haccp_plans') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <div class="flex gap-2">
            <a href="{{ route('admin.haccp.plans.shared') }}" class="btn-ghost"><i class="fa-solid fa-layer-group"></i> {{ __('library.plans.edit_shared') }}</a>
            <a href="{{ route('admin.haccp.plans.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('library.plans.new') }}</a>
        </div>
    </x-slot:actions>

    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
        @foreach ($templates as $template)
            <article class="card p-5 flex flex-col gap-3">
                <div class="flex items-center gap-3">
                    <span class="w-11 h-11 rounded-xl bg-brand-soft text-brand-deep flex items-center justify-center text-lg"><i class="fa-solid {{ $template->icon }}"></i></span>
                    <div class="min-w-0">
                        <h2 class="font-extrabold truncate">{{ $template->name }}</h2>
                        <p class="font-mono text-[11px] text-ink/50">{{ $template->doc_no }} · v{{ $template->version }}</p>
                    </div>
                </div>
                <p class="text-[12px] text-ink/65">{{ __('library.plans.counts', ['flow' => count($template->flow), 'hazards' => count($template->hazards), 'ccps' => count($template->ccps), 'oprps' => count($template->oprps)]) }}</p>
                <div class="mt-auto flex items-center gap-2">
                    <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $template->status === ProgramStatus::Active, 'bg-amber-soft text-amber-deep' => $template->status !== ProgramStatus::Active])>{{ $template->status->label() }}</span>
                    <a href="{{ route('admin.haccp.plans.show', $template) }}" target="_blank" rel="noopener" class="ms-auto btn-ghost px-2.5!" title="{{ __('library.common.preview') }}" aria-label="{{ __('library.common.preview') }}"><i class="fa-solid fa-print"></i></a>
                    <a href="{{ route('admin.haccp.plans.edit', $template) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
                </div>
            </article>
        @endforeach
    </div>
</x-layouts.admin>
