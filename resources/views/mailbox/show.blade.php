{{-- One conversation: its messages (with To / CC, files and read receipts on your own), folder actions and the reply box.
     Messages from others offer a «translate» hint (Arabic ↔ English) when translation is on. --}}
@php
    use App\Services\Mailbox\MailPeople;
    use App\Services\Mailbox\MessageTranslator;

    $translationOn = MessageTranslator::enabled();

    $lastFromOther = $messages->last(fn ($message) => ! $message->isFrom($me));
    $replyAll = $replyDraft?->mode === 'reply_all';
    $action = fn (string $value, string $icon, string $label, string $class = '') => compact('value', 'icon', 'label', 'class');
    $actions = array_filter([
        $participant->starred_at ? $action('unstar', 'fa-star', __('mailbox.actions.unstar'), 'text-amber!') : $action('star', 'fa-regular fa-star', __('mailbox.actions.star')),
        $action('unread', 'fa-envelope', __('mailbox.actions.unread')),
        $participant->trashed_at ? null : ($participant->archived_at ? $action('unarchive', 'fa-inbox', __('mailbox.actions.unarchive')) : $action('archive', 'fa-box-archive', __('mailbox.actions.archive'))),
        $participant->trashed_at ? $action('restore', 'fa-rotate-left', __('mailbox.actions.restore')) : $action('trash', 'fa-trash-can', __('mailbox.actions.trash'), 'text-rose-deep!'),
    ]);
@endphp

<x-dynamic-component :component="'layouts.'.$area" :title="$thread->subject">
    <div class="grid lg:grid-cols-[230px_1fr] gap-5 items-start">
        @include('mailbox.partials.folders', ['folder' => null])

        <div class="min-w-0 space-y-4">
            <section class="card px-5 py-4 flex flex-wrap items-center gap-3">
                <a href="{{ route($area.'.mailbox.index') }}" class="btn-ghost px-2.5!" aria-label="{{ __('mailbox.back') }}" title="{{ __('mailbox.back') }}"><i class="fa-solid fa-arrow-right rtl:rotate-0 ltr:rotate-180"></i></a>
                <h1 class="flex-1 min-w-0 text-lg font-extrabold break-words">
                    {{ $thread->subject }}
                    @if ($participant->important)<span class="pill bg-rose-soft text-rose-deep text-[11px] align-middle"><i class="fa-solid fa-circle-exclamation"></i> {{ __('mailbox.important') }}</span>@endif
                </h1>
                <div class="flex flex-wrap items-center gap-1.5">
                    @foreach ($actions as $item)
                        <form method="POST" action="{{ route($area.'.mailbox.update', $thread) }}">
                            @csrf
                            @method('PATCH')
                            <button name="action" value="{{ $item['value'] }}" class="btn-ghost px-2.5! {{ $item['class'] }}" title="{{ $item['label'] }}" aria-label="{{ $item['label'] }}">
                                <i class="{{ str_contains($item['icon'], 'fa-regular') ? $item['icon'] : 'fa-solid '.$item['icon'] }}"></i>
                            </button>
                        </form>
                    @endforeach
                </div>
            </section>

            @foreach ($messages as $message)
                @php
                    $sender = $message->sender;
                    $own = $message->isFrom($me);
                    $readers = $message->recipients->whereNotNull('read_at');
                    $language = $translationOn && ! $own ? MessageTranslator::language($message->body) : null;
                    $target = $language === 'ar' ? 'en' : 'ar';
                @endphp
                <article id="message-{{ $message->id }}" @class(['card overflow-hidden scroll-mt-24', 'ring-2 ring-rose/30' => $message->important])
                         @if ($language) x-data="mailTranslation({ url: @js(route($area.'.mailbox.translate', $message)), failed: @js(__('mailbox.translate.failed')) })" @endif>
                    <header class="flex items-start gap-3 px-5 py-4 border-b border-black/5">
                        <span @class(['w-10 h-10 shrink-0 rounded-xl grid place-items-center font-extrabold text-[13px]', 'bg-brand text-white' => $own, 'bg-teal-soft text-teal-deep' => ! $own])>{{ MailPeople::initials($sender) }}</span>
                        <div class="flex-1 min-w-0">
                            <p class="font-extrabold text-[14px]">
                                {{ MailPeople::name($sender) }}
                                <span class="font-semibold text-[12px] text-ink/50">· {{ MailPeople::detail($sender) }}</span>
                                @if ($message->important)<span class="pill bg-rose-soft text-rose-deep text-[10.5px] ms-1"><i class="fa-solid fa-circle-exclamation"></i> {{ __('mailbox.important') }}</span>@endif
                                @if ($message->forwarded_from_id)<span class="pill bg-canvas text-ink/60 text-[10.5px] ms-1"><i class="fa-solid fa-share"></i> {{ __('mailbox.forwarded') }}</span>@endif
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-1 text-[12px]">
                                <span class="font-bold text-ink/50">{{ __('mailbox.to_short') }}</span>
                                @include('mailbox.partials.labels', ['labels' => $message->to_label])
                            </div>
                            @if ($message->cc_label)
                                <div class="mt-1 flex flex-wrap items-center gap-1 text-[12px]">
                                    <span class="font-bold text-ink/50">{{ __('mailbox.cc_short') }}</span>
                                    @include('mailbox.partials.labels', ['labels' => $message->cc_label])
                                </div>
                            @endif
                        </div>
                        <div class="shrink-0 text-end">
                            <time class="block text-[11.5px] text-ink/55 font-mono" datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('Y-m-d H:i') }}</time>
                            <a href="{{ route($area.'.mailbox.forward', $message) }}" class="inline-flex items-center gap-1 mt-1 text-[11.5px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-share"></i> {{ __('mailbox.forward_action') }}</a>
                            @if ($language)
                                <button type="button" @click="toggle()" :disabled="loading" class="flex items-center gap-1 mt-1 ms-auto text-[11.5px] font-bold text-brand-deep hover:underline disabled:opacity-60">
                                    <i class="fa-solid" :class="loading ? 'fa-spinner fa-spin' : 'fa-language'"></i>
                                    <span x-show="! open">{{ __('mailbox.translate.action', ['language' => __('mailbox.translate.languages.'.$target)]) }}</span>
                                    <span x-show="open" x-cloak>{{ __('mailbox.translate.hide') }}</span>
                                </button>
                            @endif
                        </div>
                    </header>

                    @if ($language)
                        <p x-show="open" x-cloak class="px-5 pt-3 -mb-2"><span class="pill bg-canvas text-ink/60 text-[11px]"><i class="fa-solid fa-file-lines"></i> <span x-text="original"></span></span></p>
                    @endif
                    <div class="px-5 py-4 text-[14px] leading-7 whitespace-pre-line break-words text-start" dir="auto">{{ $message->body }}</div>

                    @if ($language)
                        <p x-show="error" x-cloak class="mx-5 mb-4 rounded-xl bg-rose-soft text-rose-deep text-[12.5px] font-bold px-3 py-2" role="alert" x-text="error"></p>
                        <section x-show="open" x-cloak class="mx-5 mb-4 rounded-xl border border-dashed border-amber/60 bg-amber-soft/40" aria-live="polite">
                            <header class="flex items-start gap-2 px-4 pt-3 pb-2 border-b border-dashed border-amber/50">
                                <i class="fa-solid fa-language text-amber-deep mt-0.5"></i>
                                <div class="min-w-0">
                                    <p class="text-[12.5px] font-extrabold text-amber-deep">{{ __('mailbox.translate.title') }}</p>
                                    <p class="text-[11.5px] text-ink/60 leading-5" x-text="notice"></p>
                                </div>
                            </header>
                            <div class="px-4 py-3 text-[14px] leading-7 whitespace-pre-line break-words text-ink/85" :dir="direction" lang="{{ $target }}" x-text="text"></div>
                        </section>
                    @endif

                    @if ($message->attachments->isNotEmpty())
                        <div class="px-5 pb-4 flex flex-wrap gap-2">
                            @foreach ($message->attachments as $attachment)
                                <a href="{{ route($area.'.mailbox.attachment', $attachment) }}" target="_blank" rel="noopener"
                                   class="group flex items-center gap-2.5 rounded-xl border border-black/10 bg-canvas/50 p-2 pe-3 hover:border-brand/40 max-w-[280px]">
                                    @if ($attachment->isImage())
                                        <img src="{{ route($area.'.mailbox.attachment', $attachment) }}" alt="" class="w-12 h-12 rounded-lg object-cover bg-white">
                                    @else
                                        <span class="w-12 h-12 rounded-lg bg-white grid place-items-center text-xl text-ink/50"><i class="fa-solid {{ $attachment->icon() }}"></i></span>
                                    @endif
                                    <span class="min-w-0">
                                        <span class="block text-[12.5px] font-bold truncate group-hover:text-brand-deep">{{ $attachment->name }}</span>
                                        <span class="block text-[11px] text-ink/50 font-mono">{{ $attachment->sizeLabel() }}</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @if ($own && $message->recipients->isNotEmpty())
                        <details class="border-t border-black/5 px-5 py-2.5 text-[12px]">
                            <summary class="cursor-pointer font-bold text-ink/60 select-none">
                                <i @class(['fa-solid', 'fa-check-double text-teal-deep' => $readers->count() === $message->recipients->count(), 'fa-check text-ink/40' => $readers->count() < $message->recipients->count()])></i>
                                {{ __('mailbox.receipts.summary', ['read' => $readers->count(), 'total' => $message->recipients->count()]) }}
                            </summary>
                            <ul class="mt-2 grid sm:grid-cols-2 gap-x-6 gap-y-1">
                                @foreach ($message->recipients->sortByDesc('read_at') as $recipient)
                                    <li class="flex items-center gap-2">
                                        <i @class(['fa-solid text-[11px]', 'fa-check-double text-teal-deep' => $recipient->read_at, 'fa-clock text-ink/35' => ! $recipient->read_at])></i>
                                        <span class="font-bold truncate">{{ MailPeople::name($recipient->recipient) }}</span>
                                        <span class="text-ink/50 font-mono ms-auto shrink-0">{{ $recipient->read_at?->format('Y-m-d H:i') ?? __('mailbox.receipts.not_yet') }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </article>
            @endforeach

            {{-- Reply box: reply to the last sender or to everyone; the text is kept as a draft while typed. --}}
            <form id="reply" method="POST" action="{{ route($area.'.mailbox.reply', $thread) }}" enctype="multipart/form-data"
                  x-data="mailComposer({ draftUrl: @js(route($area.'.mailbox.drafts.save')), mode: @js($replyAll ? 'reply_all' : 'reply'), thread: {{ $thread->id }}, draftId: @js($replyDraft?->id), savedLabel: @js(__('mailbox.draft_saved')) })"
                  @submit="submit()" @input.debounce.400ms="queue()" class="card p-5 space-y-3 scroll-mt-24">
                @csrf
                <input type="hidden" name="draft" :value="draftId ?? ''">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-extrabold me-auto"><i class="fa-solid fa-reply text-brand-deep"></i> {{ __('mailbox.reply') }}</h2>
                    <label class="inline-flex items-center gap-1.5 text-[12.5px] font-bold cursor-pointer">
                        <input type="radio" name="all" value="0" @checked(! $replyAll) class="text-brand focus:ring-brand" @change="queue()">
                        {{ $lastFromOther ? __('mailbox.reply_to', ['name' => MailPeople::name($lastFromOther->sender)]) : __('mailbox.reply_to_recipients') }}
                    </label>
                    <label class="inline-flex items-center gap-1.5 text-[12.5px] font-bold cursor-pointer">
                        <input type="radio" name="all" value="1" @checked($replyAll) class="text-brand focus:ring-brand" @change="queue()">
                        {{ __('mailbox.reply_all') }}
                    </label>
                </div>
                <textarea name="body" rows="5" required class="fld" placeholder="{{ __('mailbox.body_placeholder') }}">{{ old('body', $replyDraft?->body) }}</textarea>
                @error('body')<p class="fld-error">{{ $message }}</p>@enderror
                @include('mailbox.partials.files')
                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <label class="inline-flex items-center gap-2 text-[12.5px] font-bold text-rose-deep cursor-pointer">
                        <input type="checkbox" name="important" value="1" @checked(old('important', $replyDraft?->important)) class="rounded border-black/20 text-rose focus:ring-rose">
                        <i class="fa-solid fa-circle-exclamation"></i> {{ __('mailbox.mark_important') }}
                    </label>
                    <span class="text-[11.5px] text-ink/45 me-auto" x-text="saving ? @js(__('mailbox.draft_saving')) : savedAt"></span>
                    <button type="submit" class="btn-primary" :disabled="sending"><i class="fa-solid fa-paper-plane"></i> {{ __('mailbox.send') }}</button>
                </div>
            </form>
        </div>
    </div>
</x-dynamic-component>
