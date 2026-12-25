{{-- Mailbox folder list with the compose button. Expects $area, $counters and optionally $folder. --}}
@php
    $folders = [
        'inbox' => 'fa-inbox',
        'important' => 'fa-circle-exclamation',
        'starred' => 'fa-star',
        'sent' => 'fa-paper-plane',
        'drafts' => 'fa-file-pen',
        'archive' => 'fa-box-archive',
        'trash' => 'fa-trash-can',
    ];
    $current = $folder ?? null;
@endphp
<aside class="space-y-3">
    <a href="{{ route($area.'.mailbox.create') }}" class="btn-primary w-full justify-center py-2.5!"><i class="fa-solid fa-pen-to-square"></i> {{ __('mailbox.compose') }}</a>
    <nav class="card p-2" aria-label="{{ __('mailbox.folders_label') }}">
        @foreach ($folders as $key => $icon)
            <a href="{{ route($area.'.mailbox.index', $key === 'inbox' ? [] : ['folder' => $key]) }}"
               @class(['flex items-center gap-2.5 px-3 py-2 rounded-lg text-[13px] font-bold transition', 'bg-brand-soft text-brand-deep' => $current === $key, 'text-ink/70 hover:bg-canvas' => $current !== $key])
               @if ($current === $key) aria-current="page" @endif>
                <i @class(['fa-solid w-4 text-center', $icon, 'text-rose' => $key === 'important'])></i>
                <span class="flex-1">{{ __('mailbox.folders.'.$key) }}</span>
                @if (($counters[$key] ?? 0) > 0)
                    <span @class(['pill text-[10.5px] px-2', 'bg-rose text-white' => $key === 'important', 'bg-brand text-white' => $key === 'inbox', 'bg-canvas text-ink/60' => $key === 'drafts'])>{{ $counters[$key] }}</span>
                @endif
            </a>
        @endforeach
    </nav>
</aside>
