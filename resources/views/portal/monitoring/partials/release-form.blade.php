{{-- The quality officer's later decision on a held product. Expects $reading. --}}
<form method="POST" action="{{ route('portal.monitoring.readings.release', $reading) }}" class="flex flex-wrap items-end gap-2">
    @csrf
    @method('PUT')
    <label class="block">
        <span class="lbl">{{ __('monitoring.hold.decision') }}</span>
        <select name="decision" required class="fld py-1.5! text-[12.5px]">
            @foreach (\App\Enums\ProductDisposition::releases() as $decision)
                <option value="{{ $decision->value }}">{{ $decision->label() }}</option>
            @endforeach
        </select>
    </label>
    <label class="block grow">
        <span class="lbl">{{ __('monitoring.hold.note') }}</span>
        <input name="release_note" maxlength="1000" class="fld py-1.5! text-[12.5px]" placeholder="{{ __('monitoring.hold.note_hint') }}">
    </label>
    <button type="submit" class="btn-dark px-3 py-2 text-xs font-bold"><i class="fa-solid fa-check"></i> {{ __('monitoring.hold.save') }}</button>
</form>
