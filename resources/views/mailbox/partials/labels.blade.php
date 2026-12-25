{{-- A To / CC line from a message's stored picks. Expects $labels (list of {t, id, name, detail}). --}}
@foreach ($labels ?? [] as $label)
    <span class="inline-flex items-center gap-1 rounded-md bg-canvas px-1.5 py-0.5 text-[11.5px] font-bold text-ink/70" @if (! empty($label['detail'])) title="{{ $label['detail'] }}" @endif>
        <i class="fa-solid {{ app(\App\Services\Mailbox\RecipientDirectory::class)->icon($label['t']) }} text-[10px] text-ink/45"></i>
        {{ $label['name'] ?? __('mailbox.groups.'.$label['t']) }}
    </span>
@endforeach
