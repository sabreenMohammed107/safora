@php use App\Http\Requests\Portal\ViolationRequest; @endphp

{{-- Report a violation in the open branch: violator number, date and time, place, description, photos / video, immediate action. --}}
<x-layouts.portal :title="__('violations.new_title')">
    <form method="POST" action="{{ route('portal.violations.store') }}" enctype="multipart/form-data" class="card p-5 space-y-4"
          x-data="{ files: [], busy: false, pick(event) { this.files = [...event.target.files].map(file => ({ name: file.name, video: file.type.startsWith('video/'), url: URL.createObjectURL(file) })); } }"
          @submit="busy = true">
        @csrf

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-rose-soft text-rose"><i class="fa-solid fa-triangle-exclamation text-lg"></i></span>
                <div>
                    <h1 class="font-extrabold text-lg">{{ __('violations.new_title') }}</h1>
                    <p class="text-[12.5px] text-ink/65 mt-0.5">{{ __('violations.new_intro') }}</p>
                </div>
            </div>
            <span class="pill bg-canvas text-ink/70"><i class="fa-solid fa-code-branch"></i> {{ __('violations.branch') }}: {{ $branch->name }}</span>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block">
                <span class="lbl">{{ __('violations.fields.violator_number') }} <span class="text-rose-deep">*</span></span>
                <input name="violator_number" value="{{ old('violator_number') }}" maxlength="64" required class="fld" placeholder="{{ __('violations.hints.violator_number') }}">
                @error('violator_number')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block">
                <span class="lbl">{{ __('violations.fields.occurred_at') }} <span class="text-rose-deep">*</span></span>
                <input type="datetime-local" name="occurred_at" value="{{ old('occurred_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->addMinutes(5)->format('Y-m-d\TH:i') }}" required class="fld" dir="ltr">
                @error('occurred_at')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block sm:col-span-2">
                <span class="lbl">{{ __('violations.fields.location') }} <span class="text-rose-deep">*</span></span>
                <input name="location" value="{{ old('location') }}" maxlength="255" required class="fld" placeholder="{{ __('violations.hints.location') }}">
                @error('location')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <label class="block sm:col-span-2">
                <span class="lbl">{{ __('violations.fields.description') }} <span class="text-rose-deep">*</span></span>
                <textarea name="description" rows="4" maxlength="5000" required class="fld">{{ old('description') }}</textarea>
                @error('description')<p class="fld-error">{{ $message }}</p>@enderror
            </label>

            <div class="sm:col-span-2">
                <span class="lbl">{{ __('violations.fields.media') }}</span>
                <label class="mt-1 flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-black/15 bg-canvas px-4 py-6 text-center hover:border-rose/50">
                    <i class="fa-solid fa-camera text-2xl text-rose"></i>
                    <span class="font-bold text-[13px]">{{ __('violations.pick_files') }}</span>
                    <span class="text-[11.5px] text-ink/55">{{ __('violations.hints.media', ['count' => ViolationRequest::MAX_FILES, 'size' => ViolationRequest::MAX_FILE_KB / 1024]) }}</span>
                    <input type="file" name="media[]" multiple accept="image/*,video/*" capture="environment" class="sr-only" @change="pick($event)">
                </label>
                <div x-show="files.length" x-cloak class="mt-3 grid grid-cols-3 sm:grid-cols-6 gap-2">
                    <template x-for="file in files" :key="file.url">
                        <div class="relative aspect-square overflow-hidden rounded-lg bg-ink/5">
                            <template x-if="file.video"><video :src="file.url" class="size-full object-cover" muted></video></template>
                            <template x-if="! file.video"><img :src="file.url" :alt="file.name" class="size-full object-cover"></template>
                            <span x-show="file.video" class="absolute bottom-1 start-1 rounded bg-ink/70 px-1 text-[10px] text-white"><i class="fa-solid fa-video"></i></span>
                        </div>
                    </template>
                </div>
                @error('media')<p class="fld-error">{{ $message }}</p>@enderror
                @foreach ($errors->get('media.*') as $messages)
                    <p class="fld-error">{{ $messages[0] }}</p>
                @endforeach
            </div>

            <label class="block sm:col-span-2">
                <span class="lbl">{{ __('violations.fields.immediate_action') }}</span>
                <textarea name="immediate_action" rows="3" maxlength="5000" class="fld" placeholder="{{ __('violations.hints.immediate_action') }}">{{ old('immediate_action') }}</textarea>
                @error('immediate_action')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-black/5 pt-4">
            <a href="{{ route('portal.violations.index') }}" class="btn-ghost px-4 py-2 text-xs font-bold">{{ __('violations.cancel') }}</a>
            <button type="submit" class="btn-danger px-4 py-2 text-xs font-bold" :disabled="busy">
                <i class="fa-solid" :class="busy ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i> {{ __('violations.submit') }}
            </button>
        </div>
    </form>
</x-layouts.portal>
