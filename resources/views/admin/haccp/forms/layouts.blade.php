@php use App\Enums\FormLayout; @endphp

<x-layouts.admin :title="__('forms.studio.new')" eyebrow="FORM STUDIO · STEP 1" :heading="__('forms.studio.choose_layout')" :intro="__('forms.studio.choose_layout_hint')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.forms.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_forms') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('forms.studio.new') }}</span>
    </x-slot:breadcrumbs>

    <form method="GET" action="{{ route('admin.haccp.forms.create') }}" class="space-y-5">
        @if ($returnToProgram)<input type="hidden" name="return" value="program">@endif

        <label class="card p-5 block max-w-xl">
            <span class="lbl">{{ __('forms.studio.program') }} *</span>
            <select name="program" required class="fld">
                @foreach ($programs as $item)
                    <option value="{{ $item->code }}" @selected($program?->is($item))>{{ $item->code }} · {{ $item->name }}</option>
                @endforeach
            </select>
            <span class="mt-1 block text-[11px] text-ink/50">{{ __('forms.studio.code_hint') }}</span>
        </label>

        <fieldset class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3">
            <legend class="sr-only">{{ __('forms.studio.choose_layout') }}</legend>
            {{-- Each card submits straight to the editor with the chosen program. --}}
            @foreach (FormLayout::cases() as $layout)
                <button type="submit" name="layout" value="{{ $layout->value }}"
                        class="card p-4 flex gap-3 text-start cursor-pointer transition hover:ring-2 hover:ring-brand focus-visible:ring-2 focus-visible:ring-brand outline-none group">
                    <span class="w-10 h-10 shrink-0 rounded-lg bg-brand-soft text-brand-deep flex items-center justify-center group-hover:bg-brand group-hover:text-white transition"><i class="fa-solid {{ $layout->icon() }}"></i></span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-extrabold">{{ $layout->label() }}</span>
                        <span class="block font-mono text-[10.5px] text-ink/45">{{ $layout->value }}</span>
                        <span class="block text-[12px] text-ink/65 mt-1 leading-relaxed">{{ $layout->description() }}</span>
                    </span>
                    <i class="fa-solid fa-arrow-left ltr:rotate-180 self-center text-ink/25 group-hover:text-brand transition"></i>
                </button>
            @endforeach
        </fieldset>

        <div class="flex justify-end">
            <a href="{{ $returnToProgram && $program ? route('admin.haccp.programs.index', ['program' => $program->code]) : route('admin.haccp.forms.index') }}" class="btn-ghost">{{ __('forms.studio.cancel') }}</a>
        </div>
    </form>
</x-layouts.admin>
