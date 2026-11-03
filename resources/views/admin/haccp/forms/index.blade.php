@php
    use App\Enums\FormLayout;
    use App\Enums\ProgramStatus;
@endphp

<x-layouts.admin :title="__('forms.studio.title')" eyebrow="HACCP COMMAND CENTER · FORM STUDIO" :heading="__('forms.studio.title')" :intro="__('forms.studio.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.nav.haccp_forms') }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <a href="{{ route('admin.haccp.forms.create') }}" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('forms.studio.new') }}</a>
    </x-slot:actions>

    <div class="grid grid-cols-3 gap-3 max-w-xl">
        @foreach (['forms' => 'text-ink', 'active' => 'text-emerald', 'draft' => 'text-amber-deep'] as $key => $color)
            <div class="card px-4 py-3">
                <p class="text-[11px] font-bold text-ink/65">{{ __('forms.studio.stats.'.$key) }}</p>
                <p class="font-mono text-2xl font-bold mt-0.5 {{ $color }}">{{ $stats[$key] }}</p>
            </div>
        @endforeach
    </div>

    <section class="card">
        <form method="GET" action="{{ route('admin.haccp.forms.index') }}" class="p-4 border-b border-black/5 grid sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto] gap-3 items-end">
            <label class="block">
                <span class="sr-only">{{ __('common.search') }}</span>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('forms.studio.search') }}" class="fld mt-0!">
            </label>
            <select name="layout" class="fld mt-0!" aria-label="{{ __('forms.studio.columns.structure') }}">
                <option value="">{{ __('forms.studio.all_layouts') }}</option>
                @foreach (FormLayout::cases() as $layout)
                    <option value="{{ $layout->value }}" @selected(($filters['layout'] ?? '') === $layout->value)>{{ $layout->label() }}</option>
                @endforeach
            </select>
            <select name="program" class="fld mt-0!" aria-label="{{ __('forms.studio.program') }}">
                <option value="">{{ __('forms.studio.all_programs') }}</option>
                @foreach ($programs as $program)
                    <option value="{{ $program->code }}" @selected(($filters['program'] ?? '') === $program->code)>{{ $program->code }} · {{ $program->name }}</option>
                @endforeach
            </select>
            <select name="status" class="fld mt-0!" aria-label="{{ __('forms.studio.columns.status') }}">
                <option value="">{{ __('forms.studio.all_statuses') }}</option>
                @foreach (ProgramStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-dark"><i class="fa-solid fa-filter"></i> {{ __('common.apply') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[860px]">
                <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                    <th class="px-4 py-2 text-start">{{ __('forms.studio.columns.code') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('forms.studio.columns.title') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('forms.studio.columns.frequency') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('forms.studio.columns.structure') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('forms.studio.columns.status') }}</th>
                    <th class="px-4 py-2"></th>
                </tr></thead>
                <tbody>
                    @forelse ($forms as $form)
                        @include('admin.haccp.forms.partials.row', ['form' => $form, 'returnToProgram' => false])
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink/55">{{ __('forms.studio.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($forms->hasPages())
            <div class="px-4 py-3 border-t border-black/5">{{ $forms->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
