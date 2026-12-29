{{-- A mailbox folder (inbox, important, starred, sent, drafts, archive, trash) in the user's own area layout. --}}
<x-dynamic-component :component="'layouts.'.$area" :title="__('mailbox.title')">
    <div class="grid lg:grid-cols-[230px_1fr] gap-5 items-start">
        @include('mailbox.partials.folders')

        <section class="card min-w-0" x-data="{ picked: [], all(on) { this.picked = on ? [...$root.querySelectorAll('[data-thread]')].map(el => el.dataset.thread) : [] } }">
            <header class="flex flex-wrap items-center gap-3 px-5 py-4 border-b border-black/5">
                <h1 class="text-lg font-extrabold flex-1 min-w-0"><i class="fa-solid fa-envelope text-brand-deep"></i> {{ __('mailbox.folders.'.$folder) }}</h1>
                @if ($folder !== 'drafts')
                    <form method="GET" class="relative w-full sm:w-64">
                        @if ($folder !== 'inbox')<input type="hidden" name="folder" value="{{ $folder }}">@endif
                        <i class="fa-solid fa-magnifying-glass absolute top-1/2 -translate-y-1/2 start-3 text-ink/35 text-xs"></i>
                        <input name="q" value="{{ $search }}" class="fld mt-0! ps-8!" placeholder="{{ __('mailbox.search') }}" aria-label="{{ __('mailbox.search') }}">
                    </form>
                @endif
                @if (in_array($folder, ['inbox', 'important'], true) && ($counters['inbox'] ?? 0) > 0)
                    <form method="POST" action="{{ route($area.'.mailbox.read-all') }}">
                        @csrf
                        <button type="submit" class="btn-ghost"><i class="fa-solid fa-check-double"></i> {{ __('mailbox.mark_all_read') }}</button>
                    </form>
                @endif
            </header>

            @if ($folder === 'drafts')
                <ul class="divide-y divide-black/5">
                    @forelse ($drafts as $draft)
                        <li class="flex items-center gap-3 px-5 py-3">
                            <a href="{{ $draft->thread_id ? route($area.'.mailbox.show', $draft->thread_id).'#reply' : route($area.'.mailbox.create', ['draft' => $draft->id]) }}" class="flex-1 min-w-0">
                                <p class="font-bold truncate">
                                    <span class="pill bg-amber-soft text-amber-deep me-1">{{ __('mailbox.draft') }}</span>
                                    {{ $draft->thread?->subject ?? ($draft->subject ?: __('mailbox.no_subject')) }}
                                </p>
                                <p class="text-[12.5px] text-ink/55 truncate">{{ \Illuminate\Support\Str::limit((string) $draft->body, 140) ?: '—' }}</p>
                            </a>
                            <span class="text-[11.5px] text-ink/50 font-mono shrink-0">{{ $draft->updated_at->isToday() ? $draft->updated_at->format('H:i') : $draft->updated_at->format('Y-m-d') }}</span>
                            <form method="POST" action="{{ route($area.'.mailbox.drafts.destroy', $draft) }}" onsubmit="return confirm(@js(__('mailbox.confirm_discard')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-ghost px-2.5! text-rose-deep!" aria-label="{{ __('mailbox.discard_draft') }}" title="{{ __('mailbox.discard_draft') }}"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                        </li>
                    @empty
                        <li class="px-5 py-14 text-center text-[13px] text-ink/55"><i class="fa-regular fa-file-lines text-2xl text-ink/25 block mb-2"></i>{{ __('mailbox.empty.drafts') }}</li>
                    @endforelse
                </ul>
                @if ($drafts->hasPages())<div class="px-5 py-3 border-t border-black/5">{{ $drafts->links() }}</div>@endif
            @else
                <form method="POST" action="{{ route($area.'.mailbox.bulk') }}">
                    @csrf
                    <div x-show="picked.length" x-cloak class="flex flex-wrap items-center gap-2 px-5 py-2.5 bg-brand-soft/40 border-b border-black/5">
                        <span class="text-[12.5px] font-bold" x-text="@js(__('mailbox.selected')).replace(':count', picked.length)"></span>
                        <template x-for="id in picked" :key="id"><input type="hidden" name="threads[]" :value="id"></template>
                        <button name="action" value="read" class="btn-ghost py-1!"><i class="fa-regular fa-envelope-open"></i> {{ __('mailbox.actions.read') }}</button>
                        <button name="action" value="unread" class="btn-ghost py-1!"><i class="fa-solid fa-envelope"></i> {{ __('mailbox.actions.unread') }}</button>
                        <button name="action" value="star" class="btn-ghost py-1!"><i class="fa-solid fa-star"></i> {{ __('mailbox.actions.star') }}</button>
                        @if ($folder === 'archive')
                            <button name="action" value="unarchive" class="btn-ghost py-1!"><i class="fa-solid fa-inbox"></i> {{ __('mailbox.actions.unarchive') }}</button>
                        @elseif ($folder !== 'trash')
                            <button name="action" value="archive" class="btn-ghost py-1!"><i class="fa-solid fa-box-archive"></i> {{ __('mailbox.actions.archive') }}</button>
                        @endif
                        @if ($folder === 'trash')
                            <button name="action" value="restore" class="btn-ghost py-1!"><i class="fa-solid fa-rotate-left"></i> {{ __('mailbox.actions.restore') }}</button>
                        @else
                            <button name="action" value="trash" class="btn-ghost py-1! text-rose-deep!"><i class="fa-solid fa-trash-can"></i> {{ __('mailbox.actions.trash') }}</button>
                        @endif
                    </div>
                </form>

                @if ($threads->isNotEmpty())
                    <div class="flex items-center gap-3 px-5 py-2 border-b border-black/5 text-[11.5px] text-ink/55">
                        <input type="checkbox" class="rounded border-black/20 text-brand focus:ring-brand" @change="all($event.target.checked)" :checked="picked.length && picked.length === {{ $threads->count() }}" aria-label="{{ __('mailbox.select_all') }}">
                        <span>{{ __('mailbox.select_all') }}</span>
                    </div>
                @endif

                <ul class="divide-y divide-black/5">
                    @forelse ($threads as $thread)
                        @php
                            $latest = $thread->latestMessage;
                            $mine = $latest?->isFrom($me);
                        @endphp
                        <li @class(['flex items-start gap-3 px-5 py-3 transition hover:bg-canvas/50', 'bg-teal-soft/25' => $thread->unread])>
                            <input type="checkbox" data-thread="{{ $thread->id }}" value="{{ $thread->id }}" x-model="picked" class="mt-1.5 rounded border-black/20 text-brand focus:ring-brand" aria-label="{{ $thread->subject }}">
                            @if ($thread->starred_at)<i class="fa-solid fa-star text-amber mt-1.5 text-[12px]" title="{{ __('mailbox.folders.starred') }}"></i>@endif
                            <a href="{{ route($area.'.mailbox.show', $thread) }}" class="flex-1 min-w-0">
                                <div class="flex items-center gap-2">
                                    <p @class(['truncate text-[13.5px]', 'font-extrabold' => $thread->unread, 'font-semibold text-ink/80' => ! $thread->unread])>
                                        @if ($mine)
                                            <span class="text-ink/50">{{ __('mailbox.to_short') }}</span>
                                            {{ collect($latest->to_label)->map(fn ($label) => \App\Services\Mailbox\Recipient::labelText($label))->implode(__('common.list_separator')) }}
                                        @else
                                            {{ \App\Services\Mailbox\MailPeople::name($latest?->sender) }}
                                        @endif
                                    </p>
                                    @if ($thread->messages_count > 1)<span class="text-[11px] font-mono text-ink/45">({{ $thread->messages_count }})</span>@endif
                                    @if ($thread->marked_important)<span class="pill bg-rose-soft text-rose-deep text-[10.5px]"><i class="fa-solid fa-circle-exclamation"></i> {{ __('mailbox.important') }}</span>@endif
                                    @if ($thread->unread)<span class="w-2 h-2 rounded-full bg-brand shrink-0" aria-label="{{ __('mailbox.unread') }}"></span>@endif
                                </div>
                                <p @class(['truncate text-[13px]', 'font-bold' => $thread->unread, 'text-ink/75' => ! $thread->unread])>{{ $thread->subject }}</p>
                                <p class="truncate text-[12px] text-ink/50">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', (string) $latest?->body), 160) }}</p>
                            </a>
                            <div class="shrink-0 text-end space-y-1">
                                <p class="text-[11.5px] text-ink/55 font-mono">{{ $thread->last_message_at?->isToday() ? $thread->last_message_at->format('H:i') : $thread->last_message_at?->format('Y-m-d') }}</p>
                                @if ($thread->has_attachments)<i class="fa-solid fa-paperclip text-ink/40 text-[12px]" title="{{ __('mailbox.has_attachments') }}"></i>@endif
                            </div>
                        </li>
                    @empty
                        <li class="px-5 py-14 text-center text-[13px] text-ink/55"><i class="fa-regular fa-envelope text-2xl text-ink/25 block mb-2"></i>{{ $search !== '' ? __('mailbox.empty.search') : __('mailbox.empty.'.$folder) }}</li>
                    @endforelse
                </ul>
                @if ($threads->hasPages())<div class="px-5 py-3 border-t border-black/5">{{ $threads->links() }}</div>@endif
            @endif
        </section>
    </div>
</x-dynamic-component>
