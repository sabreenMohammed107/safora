{{-- To / CC picker. Expects $area, $name ("to" or "cc"), $initial (picker entries) and $label. --}}
<div x-data="recipientInput({ url: @js(route($area.'.mailbox.recipients')), name: @js($name), initial: @js($initial) })"
     @click.outside="open = false" class="relative">
    <div class="flex flex-wrap items-center gap-1.5 min-h-[44px] rounded-xl border border-black/10 bg-white px-2 py-1.5 focus-within:border-brand focus-within:ring-2 focus-within:ring-brand/20">
        <span class="text-[12px] font-extrabold text-ink/50 px-1">{{ $label }}</span>
        <template x-for="chip in chips" :key="chip.token">
            <span class="inline-flex items-center gap-1.5 rounded-lg bg-brand-soft text-brand-deep ps-2 pe-1 py-1 text-[12px] font-bold">
                <i class="fa-solid text-[10px]" :class="chip.icon"></i>
                <span x-text="chip.label"></span>
                <button type="button" @click="remove(chip.token)" class="w-5 h-5 rounded hover:bg-white/60" :aria-label="@js(__('mailbox.remove_recipient')) + ' ' + chip.label"><i class="fa-solid fa-xmark text-[10px]"></i></button>
                <input type="hidden" name="{{ $name }}[]" :value="chip.token">
            </span>
        </template>
        <input x-ref="input" x-model="q" @input="search()" @focus="search()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
               @keydown.enter.prevent="pick()" @keydown.backspace="backspace()" @keydown.escape="open = false"
               type="text" autocomplete="off" class="flex-1 min-w-[160px] border-0 bg-transparent p-1 text-[13px] focus:ring-0 focus:outline-none"
               placeholder="{{ __('mailbox.recipient_placeholder') }}" aria-label="{{ $label }}">
        <i x-show="loading" x-cloak class="fa-solid fa-spinner fa-spin text-ink/40 text-xs"></i>
    </div>
    <ul x-show="open" x-cloak class="absolute z-30 mt-1 w-full max-h-80 overflow-y-auto rounded-xl border border-black/10 bg-white shadow-card py-1">
        <template x-for="(entry, index) in results" :key="entry.token">
            <li>
                <button type="button" @click="add(entry)" @mouseenter="active = index"
                        class="w-full flex items-center gap-3 px-3 py-2 text-start" :class="index === active ? 'bg-brand-soft/60' : ''">
                    <span class="w-8 h-8 shrink-0 rounded-lg bg-canvas grid place-items-center text-ink/60"><i class="fa-solid text-[12px]" :class="entry.icon"></i></span>
                    <span class="min-w-0">
                        <span class="block text-[13px] font-bold truncate" x-text="entry.label"></span>
                        <span class="block text-[11.5px] text-ink/55 truncate" x-text="entry.detail"></span>
                    </span>
                </button>
            </li>
        </template>
        <li x-show="results.length === 0" class="px-3 py-3 text-[12.5px] text-ink/55">{{ __('mailbox.no_matches') }}</li>
    </ul>
</div>
