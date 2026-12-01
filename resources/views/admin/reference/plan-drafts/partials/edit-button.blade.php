{{-- Opens the edit form of a draft item (inside an x-data="{ editing: … }" container): $draft. --}}
@if ($draft->isOpen())
    <button type="button" @click="editing = ! editing" class="btn-ghost px-2! py-1! text-[11.5px]" :class="editing && 'bg-brand-soft'"
            title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen text-ink/60"></i></button>
@endif
