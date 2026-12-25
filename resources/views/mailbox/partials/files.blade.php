{{-- File picker with a removable list (inside a mailComposer form). --}}
<div>
    <label class="btn-ghost cursor-pointer">
        <i class="fa-solid fa-paperclip"></i> {{ __('mailbox.attach') }}
        <input x-ref="files" type="file" name="files[]" multiple class="sr-only" @change="pickFiles($event)"
               accept=".{{ str_replace(',', ',.', \App\Http\Requests\Mailbox\MailboxMessageRequest::MIMES) }}">
    </label>
    <span class="ms-2 text-[11.5px] text-ink/50">{{ __('mailbox.attach_hint', ['max' => \App\Http\Requests\Mailbox\MailboxMessageRequest::MAX_FILES, 'size' => \App\Http\Requests\Mailbox\MailboxMessageRequest::MAX_FILE_KB / 1024]) }}</span>
    <ul x-show="files.length" x-cloak class="mt-2 flex flex-wrap gap-2">
        <template x-for="(file, index) in files" :key="index">
            <li class="inline-flex items-center gap-2 rounded-lg border border-black/10 bg-canvas/60 ps-2.5 pe-1 py-1 text-[12px]">
                <i class="fa-solid fa-file text-ink/45"></i>
                <span class="font-bold max-w-[220px] truncate" x-text="file.name"></span>
                <span class="text-ink/50 font-mono" x-text="size(file.size)"></span>
                <button type="button" @click="removeFile(index)" class="w-6 h-6 rounded hover:bg-white" aria-label="{{ __('common.delete') }}"><i class="fa-solid fa-xmark text-[11px]"></i></button>
            </li>
        </template>
    </ul>
    @error('files')<p class="fld-error">{{ $message }}</p>@enderror
    @foreach ($errors->get('files.*') as $messages)<p class="fld-error">{{ $messages[0] }}</p>@endforeach
</div>
