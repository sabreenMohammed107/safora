@php
    use App\Enums\ProgramStatus;
    use App\Services\Forms\FormText;

    $editing = $form->exists;
    $layout = $form->layout_type;
    $config = old('config') ? (json_decode(old('config'), true) ?: $form->config) : $form->config;
    $programUrl = route('admin.haccp.programs.index', ['program' => $form->program->code]);
    $cancelUrl = $returnToProgram ? $programUrl : route('admin.haccp.forms.index');
@endphp

<x-layouts.admin :title="$code" :eyebrow="'FORM STUDIO · '.$code" :heading="$editing ? $form->title : __('forms.studio.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.forms.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_forms') }}</a>
        <span class="text-ink/30">/</span>
        <a href="{{ $programUrl }}" class="hover:text-ink">{{ $form->program->code }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink font-mono">{{ $code }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
            @if ($returnToProgram)
                <a href="{{ $programUrl }}" class="btn-ghost"><i class="fa-solid fa-arrow-right ltr:rotate-180"></i> {{ __('forms.studio.back_to_program', ['program' => $form->program->code]) }}</a>
            @endif
            @if ($editing)
                <a href="{{ route('admin.haccp.forms.print', $form) }}" target="_blank" rel="noopener" class="btn-ghost"><i class="fa-solid fa-print"></i> {{ __('forms.studio.preview') }}</a>
            @endif
        </div>
    </x-slot:actions>

    <form method="POST" enctype="multipart/form-data"
          action="{{ $editing ? route('admin.haccp.forms.update', $form) : route('admin.haccp.forms.store') }}"
          x-data="formStudio(@js($config))"
          x-init="window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } })"
          @input="dirty = true" @change="dirty = true" @submit="dirty = false"
          class="grid xl:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
        @csrf
        @if ($editing) @method('PUT') @else
            <input type="hidden" name="program_id" value="{{ $form->program_id }}">
            <input type="hidden" name="layout_type" value="{{ $layout->value }}">
        @endif
        @if ($returnToProgram)<input type="hidden" name="return" value="program">@endif
        <input type="hidden" name="config" :value="JSON.stringify(config)">

        <div class="space-y-5 min-w-0">
            @if ($errors->any())
                <div class="rounded-xl bg-rose-soft px-4 py-3 text-[12.5px] font-bold text-rose-deep space-y-1" role="alert">
                    @foreach ($errors->all() as $message)<p><i class="fa-solid fa-circle-exclamation"></i> {{ $message }}</p>@endforeach
                </div>
            @endif

            {{-- ───── Details ───── --}}
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5 flex flex-wrap items-center gap-3">
                    <span class="w-11 h-11 rounded-xl bg-brand-soft text-brand-deep flex items-center justify-center text-lg"><i class="fa-solid {{ $layout->icon() }}"></i></span>
                    <div class="flex-1 min-w-0">
                        <p class="font-mono text-[12px] font-bold">{{ $code }} @if ($form->eib_code)<span class="text-ink/45">· {{ __('forms.studio.eib') }} {{ $form->eib_code }}</span>@endif</p>
                        <p class="text-[12px] text-ink/60">{{ $form->program->code }} · {{ $form->program->name }} · {{ $layout->label() }}</p>
                    </div>
                    <select name="status" class="fld mt-0! w-auto" aria-label="{{ __('forms.studio.columns.status') }}">
                        @foreach (ProgramStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(old('status', $form->status?->value) === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </header>
                <div class="p-5 grid sm:grid-cols-2 gap-4">
                    @foreach (['title' => true, 'frequency' => false] as $field => $required)
                        @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
                            <label class="block">
                                <span class="lbl">{{ __('forms.studio.'.$field.'_'.$locale) }} @if ($required && $locale === 'ar') * @endif</span>
                                <input name="{{ $field }}[{{ $locale }}]" value="{{ old($field.'.'.$locale, $form->getTranslation($field, $locale, false)) }}" dir="{{ $dir }}" lang="{{ $locale }}" class="fld"
                                       maxlength="{{ $field === 'title' ? 200 : 120 }}" @if ($required && $locale === 'ar') required @endif>
                            </label>
                        @endforeach
                    @endforeach
                </div>
            </section>

            {{-- ───── Structure ───── --}}
            <section class="card">
                <header class="px-5 py-4 border-b border-black/5">
                    <h2 class="font-extrabold">{{ __('forms.studio.structure') }}</h2>
                    <p class="text-[12px] text-ink/60 mt-0.5">{{ $layout->description() }}</p>
                </header>
                <div class="p-5">
                    @include('admin.haccp.forms.editors.layout', ['layout' => $layout, 'mapUrl' => $mapUrl])
                </div>
            </section>
        </div>

        {{-- ───── Record fields (from the saved structure) ───── --}}
        <aside class="card xl:sticky xl:top-20">
            <header class="px-5 py-4 border-b border-black/5">
                <h2 class="font-extrabold">{{ __('forms.studio.record_fields') }}</h2>
                <p class="text-[11.5px] text-ink/60 mt-0.5">{{ __('forms.studio.record_fields_hint') }}</p>
            </header>
            <ol class="p-4 space-y-1.5 max-h-[60vh] overflow-y-auto text-[12.5px]">
                @foreach ($fields as $field)
                    <li class="flex items-start gap-2">
                        <span class="font-mono text-[10px] text-ink/40 w-12 shrink-0 pt-0.5" dir="ltr">{{ $field['key'] }}</span>
                        <span class="flex-1 min-w-0">
                            @isset($field['section'])<span class="block text-[10.5px] text-ink/45">{{ FormText::in($field['section']) }}</span>@endisset
                            <span class="font-bold">{{ FormText::in($field['label']) }}</span>
                            @if ($field['required'])<span class="text-rose-deep" title="{{ __('forms.studio.required') }}">*</span>@endif
                        </span>
                        <span class="pill bg-canvas text-ink/60 shrink-0">{{ $field['type'] }}</span>
                    </li>
                @endforeach
            </ol>
        </aside>

        <div class="xl:col-span-2 sticky bottom-0 z-10 flex flex-wrap items-center gap-3 px-5 py-3 rounded-2xl border border-black/5 bg-white/95 backdrop-blur shadow-sm">
            <p x-show="dirty" x-cloak class="text-[12px] font-bold text-amber-deep"><i class="fa-solid fa-circle-dot text-[9px]"></i> {{ __('forms.studio.unsaved') }}</p>
            <div class="ms-auto flex gap-2">
                <a href="{{ $cancelUrl }}" class="btn-ghost" @click="dirty = false">{{ __('forms.studio.cancel') }}</a>
                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ $editing ? __('forms.studio.save') : __('forms.studio.create') }}</button>
            </div>
        </div>
    </form>

    <script>
        window.formStudio = (config) => ({
            config,
            dirty: false,
            text: () => ({ ar: '', en: '' }),
            option: () => ({ value: '', ar: '', en: '' }),
            column: () => ({ id: '', label: { ar: '', en: '' }, type: 'text', required: false, options: [] }),
            move(list, index, step) {
                const target = index + step;
                if (target < 0 || target >= list.length) return;
                list.splice(target, 0, list.splice(index, 1)[0]);
                this.dirty = true;
            },
        });
    </script>
</x-layouts.admin>
