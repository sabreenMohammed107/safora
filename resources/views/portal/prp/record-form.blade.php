@php $editing = $record->exists; @endphp

<x-layouts.portal :title="($editing ? __('prp.record.edit') : __('prp.record.new')).' — '.$form->code">
    <div>
        <a href="{{ route('portal.prp.forms.show', $form) }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ $form->code }} · {{ $form->title }}</a>
        <h1 class="text-2xl font-extrabold mt-1">{{ $editing ? __('prp.record.edit') : __('prp.record.new') }}</h1>
        <p class="text-[12px] text-ink/60 mt-1">{{ __('prp.record.draft_hint') }}</p>
    </div>

    <form method="POST" action="{{ $editing ? route('portal.prp.records.update', [$form, $record]) : route('portal.prp.records.store', $form) }}" class="card p-5 max-w-4xl space-y-4">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="grid sm:grid-cols-2 gap-4">
            @foreach ($fields as $field)
                @include('portal.prp.partials.field-input', ['field' => $field, 'value' => $record->data[$field['key']] ?? null])
            @endforeach
        </div>

        <div class="flex justify-end gap-2 pt-3 border-t border-black/5">
            <a href="{{ route('portal.prp.forms.show', $form) }}" class="btn-ghost">{{ __('library.common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('prp.record.save') }}</button>
        </div>
    </form>
</x-layouts.portal>
