{{-- "Active" checkbox that always posts a value. Expects $model. --}}
<label class="inline-flex items-center gap-2 text-[13px] font-bold cursor-pointer select-none">
    <input type="hidden" name="active" value="0">
    <input type="checkbox" name="active" value="1" class="w-4 h-4 accent-brand" @checked(old('active', $model->active ?? true))>
    {{ __('reference.fields.active') }}
</label>
