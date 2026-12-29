{{-- New message or forward: To / CC pickers, subject, text, files and the «important» flag; new messages are kept as drafts while written. --}}
@php
    use App\Services\Mailbox\MailPeople;

    $forward = $mode === 'forward';
    $action = $forward ? route($area.'.mailbox.forward.store', $original) : route($area.'.mailbox.store');
    $toInitial = old('to') ? app(\App\Services\Mailbox\RecipientDirectory::class)->describeTokens($me, (array) old('to')) : $to;
    $ccInitial = old('cc') ? app(\App\Services\Mailbox\RecipientDirectory::class)->describeTokens($me, (array) old('cc')) : $cc;
@endphp

<x-dynamic-component :component="'layouts.'.$area" :title="$forward ? __('mailbox.forward_title') : __('mailbox.compose')">
    <div class="grid lg:grid-cols-[230px_1fr] gap-5 items-start">
        @include('mailbox.partials.folders', ['folder' => null])

        <form method="POST" action="{{ $action }}" enctype="multipart/form-data"
              x-data="mailComposer({ draftUrl: @js(route($area.'.mailbox.drafts.save')), mode: @js($forward ? 'forward' : 'new'), draftId: @js($draft?->id), savedLabel: @js(__('mailbox.draft_saved')) })"
              @submit="submit()" @input.debounce.400ms="queue()" @recipients-changed="recipients($event)"
              class="card min-w-0">
            @csrf
            <input type="hidden" name="draft" :value="draftId ?? ''">

            <header class="flex flex-wrap items-center gap-2 px-5 py-4 border-b border-black/5">
                <h1 class="text-lg font-extrabold me-auto"><i class="fa-solid {{ $forward ? 'fa-share' : 'fa-pen-to-square' }} text-brand-deep"></i> {{ $forward ? __('mailbox.forward_title') : __('mailbox.compose') }}</h1>
                <span class="text-[11.5px] text-ink/45" x-text="saving ? @js(__('mailbox.draft_saving')) : savedAt"></span>
            </header>

            <div class="p-5 space-y-3" x-data="{ showCc: {{ $ccInitial ? 'true' : 'false' }} }">
                <div class="flex items-start gap-2">
                    <div class="flex-1 min-w-0">
                        @include('mailbox.partials.recipient-input', ['name' => 'to', 'initial' => $toInitial, 'label' => __('mailbox.to')])
                    </div>
                    <button type="button" x-show="! showCc" @click="showCc = true" class="btn-ghost mt-1 shrink-0">+ {{ __('mailbox.cc') }}</button>
                </div>
                @error('to')<p class="fld-error">{{ $message }}</p>@enderror
                @foreach ($errors->get('to.*') as $messages)<p class="fld-error">{{ $messages[0] }}</p>@endforeach

                <div x-show="showCc" x-cloak>
                    @include('mailbox.partials.recipient-input', ['name' => 'cc', 'initial' => $ccInitial, 'label' => __('mailbox.cc')])
                    @foreach ($errors->get('cc.*') as $messages)<p class="fld-error">{{ $messages[0] }}</p>@endforeach
                </div>

                <p class="text-[11.5px] text-ink/50"><i class="fa-solid fa-circle-info"></i> {{ __('mailbox.privacy_hint') }}</p>

                @if ($forward)
                    <div class="fld bg-canvas/60 font-bold">{{ $subject }}</div>
                @else
                    <label class="block">
                        <span class="sr-only">{{ __('mailbox.subject') }}</span>
                        <input name="subject" value="{{ old('subject', $subject) }}" required maxlength="200" class="fld font-bold" placeholder="{{ __('mailbox.subject') }}">
                    </label>
                    @error('subject')<p class="fld-error">{{ $message }}</p>@enderror
                @endif

                <textarea name="body" rows="10" @required(! $forward) class="fld leading-7" placeholder="{{ $forward ? __('mailbox.forward_note') : __('mailbox.body_placeholder') }}">{{ old('body', $body) }}</textarea>
                @error('body')<p class="fld-error">{{ $message }}</p>@enderror

                @if ($forward)
                    <div class="rounded-xl border border-black/10 bg-canvas/40 p-4 text-[13px]">
                        <p class="font-extrabold text-ink/70 mb-1"><i class="fa-solid fa-share"></i> {{ __('mailbox.forward_of', ['name' => MailPeople::name($original->sender), 'date' => $original->created_at->format('Y-m-d H:i')]) }}</p>
                        <p class="whitespace-pre-line text-ink/70 max-h-60 overflow-y-auto">{{ $original->body }}</p>
                        @if ($original->attachments->isNotEmpty())
                            <p class="mt-2 text-[12px] font-bold text-ink/60"><i class="fa-solid fa-paperclip"></i> {{ $original->attachments->pluck('name')->implode(__('common.list_separator')) }}</p>
                        @endif
                    </div>
                @endif

                @include('mailbox.partials.files')
            </div>

            <footer class="flex flex-wrap items-center gap-3 px-5 py-4 border-t border-black/5">
                <label class="inline-flex items-center gap-2 text-[12.5px] font-bold text-rose-deep cursor-pointer me-auto">
                    <input type="checkbox" name="important" value="1" @checked(old('important', $draft?->important)) class="rounded border-black/20 text-rose focus:ring-rose">
                    <i class="fa-solid fa-circle-exclamation"></i> {{ __('mailbox.mark_important') }}
                </label>
                @if ($draft)
                    <button type="submit" form="discard-draft" class="btn-ghost text-rose-deep!"><i class="fa-solid fa-trash-can"></i> {{ __('mailbox.discard_draft') }}</button>
                @endif
                <button type="submit" class="btn-primary" :disabled="sending"><i class="fa-solid fa-paper-plane"></i> {{ __('mailbox.send') }}</button>
            </footer>
        </form>
    </div>

    @if ($draft)
        <form id="discard-draft" method="POST" action="{{ route($area.'.mailbox.drafts.destroy', $draft) }}" onsubmit="return confirm(@js(__('mailbox.confirm_discard')))" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-dynamic-component>
