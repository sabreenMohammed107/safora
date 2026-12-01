{{-- Admin chat assistant (Admin\AssistantController, adminAssistant() in resources/js/admin-assistant.js). Shown to
     admins with haccp.manage while the assistant is on (an ANTHROPIC_API_KEY is set, ASSISTANT_ENABLED not false). --}}
@if (\App\Services\Assistant\Assistant::availableTo(auth('admin')->user()))
    @php
        $config = [
            'url' => route('admin.assistant.message'),
            'uploadUrl' => route('admin.assistant.upload'),
            'resetUrl' => route('admin.assistant.reset'),
            'chat' => \App\Http\Controllers\Admin\AssistantController::chatId(request()),
            'strings' => [
                'error' => __('assistant.error'),
                'tooMany' => __('assistant.too_many'),
                'uploading' => __('assistant.uploading'),
            ],
        ];
    @endphp
    <div x-data="adminAssistant(@js($config))" class="print:hidden">
        <button type="button" x-show="state === 'closed'" x-cloak @click="open()"
                class="fixed z-40 bottom-5 end-5 h-14 w-14 rounded-full bg-ink text-white shadow-card inline-flex items-center justify-center hover:-translate-y-0.5 transition"
                :aria-expanded="state === 'open'" aria-label="{{ __('assistant.open') }}" title="{{ __('assistant.open') }}">
            <i class="fa-solid fa-wand-magic-sparkles text-brand text-xl"></i>
        </button>

        <section x-show="state === 'open'" x-cloak role="dialog" aria-label="{{ __('assistant.title') }}"
                 @keydown.escape.window="state === 'open' && (state = 'min')"
                 @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop($event)"
                 class="fixed z-50 inset-x-3 bottom-3 sm:inset-x-auto sm:end-5 sm:bottom-5 sm:w-[460px] h-[min(700px,calc(100dvh-1.5rem))] flex flex-col rounded-2xl bg-white shadow-2xl border border-black/10 overflow-hidden"
                 :class="dragging && 'ring-4 ring-brand/40'">
            <header class="bg-ink text-white px-4 py-3 flex items-center gap-2">
                <i class="fa-solid fa-wand-magic-sparkles text-brand"></i>
                <div class="min-w-0 flex-1">
                    <p class="font-extrabold leading-tight">{{ __('assistant.title') }}</p>
                    <p class="text-[11.5px] text-white/60 truncate">{{ __('assistant.subtitle') }}</p>
                </div>
                <a href="{{ route('admin.reference.plan-drafts.index') }}" class="h-8 w-8 rounded-full hover:bg-white/10 inline-flex items-center justify-center" title="{{ __('assistant.drafts.nav') }}" aria-label="{{ __('assistant.drafts.nav') }}"><i class="fa-solid fa-folder-open text-sm"></i></a>
                <button type="button" @click="reset()" class="text-[11.5px] font-bold rounded-full border border-white/25 px-3 py-1 hover:bg-white/10">{{ __('assistant.new_chat') }}</button>
                <button type="button" @click="state = 'min'" class="h-8 w-8 rounded-full hover:bg-white/10 inline-flex items-center justify-center" aria-label="{{ __('assistant.minimize') }}" title="{{ __('assistant.minimize') }}"><i class="fa-solid fa-minus"></i></button>
                <button type="button" @click="state = 'closed'" class="h-8 w-8 rounded-full hover:bg-white/10 inline-flex items-center justify-center" aria-label="{{ __('assistant.close') }}" title="{{ __('assistant.close') }}"><i class="fa-solid fa-xmark"></i></button>
            </header>

            <div x-ref="log" class="flex-1 overflow-y-auto px-4 py-4 space-y-3 bg-canvas/60" aria-live="polite">
                <div class="max-w-[90%] rounded-2xl rounded-ss-sm bg-white border border-black/5 px-3.5 py-2.5 text-[13.5px] leading-relaxed">
                    {{ __('assistant.welcome', ['name' => auth('admin')->user()->name]) }}
                </div>
                <div x-show="items.length === 0" class="flex flex-wrap gap-2">
                    @foreach (__('assistant.suggestions') as $suggestion)
                        <button type="button" @click="send(@js($suggestion))" class="text-start text-[12.5px] rounded-full border border-brand/40 bg-white px-3 py-1.5 hover:bg-brand-soft">{{ $suggestion }}</button>
                    @endforeach
                </div>

                <template x-for="(item, index) in items" :key="index">
                    <div>
                        <template x-if="item.kind === 'text' || item.kind === 'error'">
                            <div class="max-w-[90%] px-3.5 py-2.5 text-[13.5px] leading-relaxed break-words"
                                 :class="item.role === 'user'
                                    ? 'ms-auto rounded-2xl rounded-se-sm bg-ink text-white'
                                    : (item.kind === 'error' ? 'rounded-2xl rounded-ss-sm bg-rose-soft text-rose-deep border border-rose/20' : 'rounded-2xl rounded-ss-sm bg-white border border-black/5')"
                                 :class="item.temporary && 'animate-pulse'"
                                 dir="auto" x-html="format(item.text)"></div>
                        </template>

                        <template x-if="item.kind === 'choices'">
                            <div class="space-y-2">
                                <p class="text-[12.5px] font-bold text-ink/70" x-text="item.ui.question" dir="auto"></p>
                                <div class="flex flex-wrap gap-2">
                                    <template x-for="option in item.ui.options" :key="option">
                                        <button type="button" @click="choose(item, option)" :disabled="item.done"
                                                class="text-[12.5px] rounded-full border px-3 py-1.5 bg-white disabled:opacity-50"
                                                :class="item.ui.multiple && item.picked.includes(option) ? 'border-brand bg-brand-soft font-bold' : 'border-black/15 hover:bg-brand-soft'">
                                            <i x-show="item.ui.multiple" class="fa-regular me-1" :class="item.picked.includes(option) ? 'fa-square-check text-brand-deep' : 'fa-square'"></i>
                                            <span x-text="option"></span>
                                        </button>
                                    </template>
                                </div>
                                <button type="button" x-show="item.ui.multiple && !item.done" @click="confirmChoices(item)" class="btn-primary text-[12.5px] px-3! py-1.5!">{{ __('assistant.confirm_choices') }}</button>
                            </div>
                        </template>

                        <template x-if="item.kind === 'draft'">
                            <div class="rounded-2xl bg-white border border-brand/30 overflow-hidden">
                                <div class="px-3.5 py-2.5 border-b border-black/5 flex items-center gap-2">
                                    <span class="font-mono text-[11.5px] font-bold text-brand-deep" dir="ltr" x-text="item.ui.code"></span>
                                    <span class="font-extrabold text-[13.5px] truncate" x-text="item.ui.name"></span>
                                </div>
                                <div class="px-3.5 py-2.5 flex flex-wrap gap-1.5 text-[11.5px]">
                                    <span class="pill bg-canvas text-ink/70"><span x-text="item.ui.counts.stages"></span> {{ __('assistant.card.stages') }}</span>
                                    <span class="pill bg-canvas text-ink/70"><span x-text="item.ui.counts.hazards"></span> {{ __('assistant.card.hazards') }}</span>
                                    <span class="pill bg-rose-soft text-rose-deep"><span x-text="item.ui.counts.ccp"></span> {{ __('assistant.card.ccp') }}</span>
                                    <span class="pill bg-amber-soft text-amber-deep"><span x-text="item.ui.counts.oprp"></span> {{ __('assistant.card.oprp') }}</span>
                                    <span class="pill bg-emerald-soft text-emerald-deep"><span x-text="item.ui.counts.limits"></span> {{ __('assistant.card.limits') }}</span>
                                    <span x-show="item.ui.counts.ccp_without_limit > 0" class="pill bg-rose-soft text-rose-deep"><span x-text="item.ui.counts.ccp_without_limit"></span> {{ __('assistant.card.missing_limits') }}</span>
                                    <span x-show="item.ui.counts.suggestions > 0" class="pill bg-brand-soft text-brand-deep"><span x-text="item.ui.counts.suggestions"></span> {{ __('assistant.card.suggestions') }}</span>
                                </div>
                                <a :href="item.ui.url" class="block px-3.5 py-2 border-t border-black/5 text-[12.5px] font-bold text-brand-deep hover:bg-brand-soft">
                                    {{ __('assistant.review_draft') }} <i class="fa-solid fa-arrow-left ltr:rotate-180 ms-1"></i>
                                </a>
                            </div>
                        </template>
                    </div>
                </template>

                <div x-show="busy" class="max-w-[90%] rounded-2xl rounded-ss-sm bg-white border border-black/5 px-3.5 py-2.5 text-[13px] text-ink/60 animate-pulse">{{ __('assistant.thinking') }}</div>
            </div>

            <form @submit.prevent="send()" class="border-t border-black/5 p-3 flex items-end gap-2 bg-white">
                <input type="file" x-ref="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="hidden" @change="pickFile($event)">
                <button type="button" @click="$refs.file.click()" :disabled="busy" class="h-10 w-10 shrink-0 rounded-full border border-black/15 inline-flex items-center justify-center hover:bg-brand-soft disabled:opacity-50"
                        aria-label="{{ __('assistant.attach') }}" title="{{ __('assistant.attach') }}"><i class="fa-solid fa-file-excel text-emerald-deep"></i></button>
                <label for="admin-assistant-input" class="sr-only">{{ __('assistant.placeholder') }}</label>
                <textarea id="admin-assistant-input" x-ref="input" x-model="message" @keydown="keydown($event)" rows="1" maxlength="{{ config('assistant.max_message_length') }}"
                          class="fld mt-0! flex-1 resize-none max-h-32 text-[13.5px]" placeholder="{{ __('assistant.placeholder') }}"></textarea>
                <button type="submit" :disabled="busy || !message.trim()" class="btn-primary h-10 px-4! disabled:opacity-50">{{ __('assistant.send') }}</button>
            </form>
            <p class="px-4 pb-2.5 text-[11px] text-ink/50 bg-white">{{ __('assistant.disclaimer') }}</p>
        </section>

        <button type="button" x-show="state === 'min'" x-cloak @click="open()"
                class="fixed z-40 bottom-5 end-24 rounded-full bg-ink text-white px-4 h-11 shadow-card text-[13px] font-bold inline-flex items-center gap-2">
            <i class="fa-solid fa-wand-magic-sparkles text-brand"></i> {{ __('assistant.title') }}
        </button>
    </div>
@endif
