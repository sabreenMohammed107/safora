{{-- One form in the library or a program's form table. Expects $form, $returnToProgram. --}}
@php
    use App\Enums\ProgramStatus;

    $isActive = $form->status === ProgramStatus::Active;
    $fieldCount = count($form->fields());
    $returnQuery = $returnToProgram ? ['return' => 'program'] : [];
@endphp

<tr class="border-t border-black/5">
    <td class="px-4 py-2.5 whitespace-nowrap">
        <span class="font-mono text-[12px] font-bold">{{ $form->code }}</span>
        @if ($form->eib_code)<span class="block font-mono text-[10.5px] text-ink/50">{{ __('forms.studio.eib') }} {{ $form->eib_code }}</span>@endif
    </td>
    <td class="px-4 py-2.5">
        <span class="font-bold">{{ $form->title }}</span>
        @if (blank($form->getTranslation('title', 'en', false)))
            <span class="text-[9px] font-extrabold text-amber-deep" title="{{ __('forms.studio.missing_en') }}">EN</span>
        @endif
        @unless ($returnToProgram)
            <span class="block text-[11px] text-ink/55">{{ $form->program?->code }} · {{ $form->program?->name }}</span>
        @endunless
    </td>
    <td class="px-4 py-2.5 text-[12px] text-ink/70">{{ $form->frequency ?: '—' }}</td>
    <td class="px-4 py-2.5 whitespace-nowrap">
        <span class="pill bg-canvas text-ink/70"><i class="fa-solid {{ $form->layout_type->icon() }} text-[10px]"></i> {{ $form->layout_type->label() }}</span>
        <span class="block text-[11px] text-ink/50 mt-0.5">{{ trans_choice('forms.studio.field_count', $fieldCount, ['count' => $fieldCount]) }}</span>
    </td>
    <td class="px-4 py-2.5">
        <form method="POST" action="{{ route('admin.haccp.forms.status', $form) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" value="{{ $isActive ? ProgramStatus::Draft->value : ProgramStatus::Active->value }}">
            <button type="submit" title="{{ ($isActive ? ProgramStatus::Draft : ProgramStatus::Active)->label() }}"
                    @class(['pill cursor-pointer hover:ring-2 hover:ring-black/10', 'bg-emerald-soft text-emerald-deep' => $isActive, 'bg-amber-soft text-amber-deep' => ! $isActive])>
                {{ $form->status->label() }}
            </button>
        </form>
    </td>
    <td class="px-4 py-2.5 text-end whitespace-nowrap">
        <a href="{{ route('admin.haccp.forms.edit', [$form, ...$returnQuery]) }}" class="btn-ghost px-2.5!" title="{{ __('common.edit') }}" aria-label="{{ __('common.edit') }}"><i class="fa-solid fa-pen"></i></a>
        <a href="{{ route('admin.haccp.forms.print', $form) }}" target="_blank" rel="noopener" class="btn-ghost px-2.5!" title="{{ __('forms.studio.print') }}" aria-label="{{ __('forms.studio.print') }}"><i class="fa-solid fa-print"></i></a>
        <form method="POST" action="{{ route('admin.haccp.forms.copy', $form) }}" class="inline">
            @csrf
            <button type="submit" class="btn-ghost px-2.5!" title="{{ __('forms.studio.copy') }}" aria-label="{{ __('forms.studio.copy') }}"><i class="fa-regular fa-copy"></i></button>
        </form>
        <form method="POST" action="{{ route('admin.haccp.forms.destroy', $form) }}" class="inline" onsubmit="return confirm(@js(__('forms.studio.delete_confirm', ['code' => $form->code])))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-ghost px-2.5! text-rose-deep!" title="{{ __('common.delete') }}" aria-label="{{ __('common.delete') }}"><i class="fa-regular fa-trash-can"></i></button>
        </form>
    </td>
</tr>
