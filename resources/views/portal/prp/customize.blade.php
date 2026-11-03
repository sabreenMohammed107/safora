@php use App\Models\HaccpProgramCustom; @endphp

<x-layouts.portal :title="__('prp.customize.title', ['program' => $program->code])">
    <div>
        <a href="{{ route('portal.prp.show', $program) }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ $program->code }} · {{ $program->name }}</a>
        <h1 class="text-2xl font-extrabold mt-1">{{ __('prp.customize.title', ['program' => $program->name]) }}</h1>
        <p class="text-sm text-ink/65 mt-1 max-w-2xl">{{ __('prp.customize.intro') }}</p>
    </div>

    <form method="POST" action="{{ route('portal.prp.customize.update', $program) }}" class="space-y-5 max-w-5xl">
        @csrf
        @method('PUT')

        @if ($errors->any())
            <div class="rounded-xl bg-rose-soft px-4 py-3 text-[12.5px] font-bold text-rose-deep" role="alert"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>
        @endif

        <section class="card p-5 space-y-5">
            @foreach (HaccpProgramCustom::FIELDS as $field)
                <div>
                    <span class="lbl">{{ __('haccp.fields.'.$field) }}</span>
                    <div class="grid sm:grid-cols-2 gap-2 mt-1">
                        @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
                            <textarea name="fields[{{ $field }}][{{ $locale }}]" rows="{{ $field === 'steps' ? 5 : 2 }}" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="5000" class="fld mt-0! leading-relaxed"
                                      aria-label="{{ __('haccp.fields.'.$field) }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}"
                                      placeholder="{{ $program->getTranslation($field, $locale) }}">{{ old('fields.'.$field.'.'.$locale, $custom?->fields[$field][$locale] ?? '') }}</textarea>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>

        <section class="card p-5">
            <h2 class="font-extrabold">{{ __('prp.customize.review') }}</h2>
            <p class="text-[12px] text-ink/60 mt-0.5">{{ __('prp.customize.review_hint') }}</p>
            <div class="mt-3 grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach (['reference', 'evidence', 'reviewer', 'approver'] as $key)
                    <label class="block">
                        <span class="lbl">{{ __('prp.customize.'.$key) }}</span>
                        <input name="review[{{ $key }}]" value="{{ old('review.'.$key, $custom?->review[$key] ?? '') }}" maxlength="255" class="fld">
                    </label>
                @endforeach
            </div>
        </section>

        <div class="sticky bottom-0 z-10 flex flex-wrap justify-end gap-2 px-5 py-3 rounded-2xl border border-black/5 bg-white/95 backdrop-blur shadow-sm">
            <a href="{{ route('portal.prp.show', $program) }}" class="btn-ghost">{{ __('library.common.cancel') }}</a>
            <button type="submit" name="action" value="draft" class="btn-ghost"><i class="fa-solid fa-floppy-disk"></i> {{ __('prp.customize.save_draft') }}</button>
            <button type="submit" name="action" value="reviewed" class="btn-primary"><i class="fa-solid fa-stamp"></i> {{ __('prp.customize.mark_reviewed') }}</button>
        </div>
    </form>

    @if ($custom)
        <form method="POST" action="{{ route('portal.prp.customize.destroy', $program) }}" class="max-w-5xl flex justify-end" onsubmit="return confirm(@js(__('prp.customize.restore_confirm')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-solid fa-rotate-left"></i> {{ __('prp.customize.restore') }}</button>
        </form>
    @endif
</x-layouts.portal>
