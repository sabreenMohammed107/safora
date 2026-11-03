@php use App\Enums\ProgramStatus; @endphp

<x-layouts.admin :title="__('library.trace.title')" eyebrow="HACCP COMMAND CENTER · TRACEABILITY" :heading="__('library.trace.title')" :intro="__('library.trace.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.nav.traceability') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="{{ route('admin.haccp.trace.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('library.trace.new') }}</a>
    </x-slot:actions>

    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach ($templates as $template)
            @php($samples = collect($template->sample_records)->sum(fn ($rows) => count($rows)))
            <a href="{{ route('admin.haccp.trace.edit', $template) }}" class="card p-5 flex gap-3 hover:ring-2 hover:ring-brand transition">
                <span class="w-11 h-11 shrink-0 rounded-xl bg-teal-soft text-teal-deep flex items-center justify-center text-lg"><i class="fa-solid fa-route"></i></span>
                <span class="min-w-0 flex-1">
                    <span class="block font-extrabold truncate">{{ $template->name }}</span>
                    <span class="block font-mono text-[11px] text-ink/50">{{ $template->code }}</span>
                    <span class="block text-[12px] text-ink/60 mt-1">{{ $template->category }} · {{ trans_choice('library.trace.samples', $samples, ['count' => $samples]) }}</span>
                </span>
                <span @class(['pill self-start', 'bg-emerald-soft text-emerald-deep' => $template->status === ProgramStatus::Active, 'bg-amber-soft text-amber-deep' => $template->status !== ProgramStatus::Active])>{{ $template->status->label() }}</span>
            </a>
        @endforeach
    </div>
</x-layouts.admin>
