{{-- One notification row (the bell's dropdown and the notifications page). Opening it marks it read. --}}
@php
    $data = $notification->data;
    $params = array_map(fn ($value): string => (string) $value, $data['params'] ?? []);
    $detail = trim($params['note'] ?? $params['reason'] ?? '');
    $unread = $notification->read_at === null;
@endphp
<li>
    <a href="{{ route($area.'.notifications.open', $notification->id) }}" role="menuitem"
       @class(['flex items-start gap-3 px-4 py-3 transition hover:bg-canvas/70', 'bg-brand-soft/30' => $unread])>
        <span class="w-9 h-9 shrink-0 rounded-xl grid place-items-center text-[14px] {{ $tones[$data['tone'] ?? 'teal'] ?? $tones['teal'] }}"><i class="fa-solid {{ $data['icon'] ?? 'fa-bell' }}"></i></span>
        <span class="min-w-0 flex-1">
            <span @class(['block text-[12.5px] leading-snug', 'font-extrabold text-ink' => $unread, 'text-ink/75' => ! $unread])>{{ __('notifications.messages.'.($data['key'] ?? 'unknown'), $params) }}</span>
            @if ($detail !== '')
                <span @class(['block text-[11.5px] text-ink/55 mt-0.5', 'truncate' => $compact ?? false])>{{ $detail }}</span>
            @endif
            <span class="block text-[10.5px] text-ink/40 mt-1" title="{{ $notification->created_at->format('Y-m-d H:i') }}">{{ $notification->created_at->diffForHumans() }}</span>
        </span>
        @if ($unread)<span class="mt-1.5 w-2 h-2 shrink-0 rounded-full bg-brand" aria-label="{{ __('notifications.new') }}"></span>@endif
    </a>
</li>
