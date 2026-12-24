{{--
    Searchable general-hazard picker (hazardPicker() in resources/js/app.js): search by code, name or type,
    type chips, ↑ ↓ Enter Esc. Either server items + a form field:
        <x-hazard-picker name="general_hazard_id" :items="$items" :value="$id" />
    or Alpine items bound to a parent model (no form field):
        <x-hazard-picker items-js="hazards.map(…)" model="h.hazard" @picked="…" />
    Items: [{value, code, name, en?, type?}].
--}}
@props(['name' => null, 'items' => [], 'itemsJs' => null, 'value' => null, 'model' => null, 'required' => false, 'placeholder' => null, 'compact' => false])

<div x-data="hazardPicker({ items: {{ $itemsJs ?? \Illuminate\Support\Js::from($items) }}, value: @js((string) $value) })"
     @if ($model) x-modelable="value" x-model="{{ $model }}" @endif
     @click.outside="open && close()" @keydown.escape.stop="open && close()"
     {{ $attributes->class('relative min-w-0') }}>
    @if ($name)
        <input type="hidden" name="{{ $name }}" :value="value" value="{{ $value }}">
        @if ($required)
            {{-- Native "required" check on the picked value (the hidden field can't carry it). --}}
            <input type="text" tabindex="-1" aria-hidden="true" required :value="value" value="{{ $value }}"
                   class="pointer-events-none absolute inset-x-0 bottom-0 h-px w-full opacity-0" @invalid.prevent="show()">
        @endif
    @endif

    <button type="button" x-ref="button" @click="toggle()" @keydown.down.prevent="show()" :aria-expanded="open"
            @class(['flex w-full items-center gap-2 text-start', 'fld' => ! $compact, 'rounded-md border border-black/10 bg-white px-1.5 py-1 text-[12px]' => $compact])>
        <template x-if="current">
            <span class="flex min-w-0 flex-1 items-center gap-2">
                <span class="shrink-0 font-mono text-[11px] font-bold text-ink/50" dir="ltr" x-text="current.code"></span>
                <span class="truncate" x-text="current.name"></span>
            </span>
        </template>
        <span x-show="! current" class="flex-1 truncate text-ink/40">{{ $placeholder ?? __('reference.hazard_picker.placeholder') }}</span>
        <i class="fa-solid fa-chevron-down ms-auto shrink-0 text-[10px] text-ink/45 transition" :class="open && 'rotate-180'"></i>
    </button>

    <div x-show="open" x-cloak x-transition.opacity.duration.100ms
         class="absolute start-0 z-40 mt-1 w-full min-w-[min(26rem,85vw)] overflow-hidden rounded-xl border border-black/10 bg-white shadow-xl">
        <div class="space-y-2 border-b border-black/5 p-2">
            <label class="flex items-center gap-2 rounded-lg border border-black/5 bg-canvas px-3 py-2">
                <i class="fa-solid fa-magnifying-glass text-xs text-ink/40"></i>
                <input type="search" x-ref="search" x-model="q" autocomplete="off"
                       @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="pickActive()"
                       placeholder="{{ __('reference.hazard_picker.search') }}" aria-label="{{ __('reference.hazard_picker.search') }}"
                       class="w-full min-w-0 bg-transparent text-[13px] outline-none placeholder:text-ink/40">
            </label>
            <div class="flex flex-wrap gap-1 text-[11px]">
                <button type="button" @click="type = ''" class="rounded-full px-2 py-0.5 font-bold" :class="type === '' ? 'bg-ink text-white' : 'bg-canvas text-ink/65 hover:bg-black/5'">{{ __('reference.hazard_picker.all_types') }}</button>
                <template x-for="option in types" :key="option">
                    <button type="button" @click="type = type === option ? '' : option" class="rounded-full px-2 py-0.5 font-bold"
                            :class="type === option ? 'bg-ink text-white' : 'bg-canvas text-ink/65 hover:bg-black/5'" x-text="option"></button>
                </template>
            </div>
        </div>
        <ul x-ref="list" role="listbox" class="max-h-72 overflow-y-auto p-1">
            <template x-for="(item, index) in list" :key="item.value">
                <li>
                    <button type="button" role="option" :data-index="index" :aria-selected="item.value === String(value)"
                            @click="choose(item)" @mouseenter="active = index"
                            class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-start text-[12.5px]"
                            :class="index === active ? 'bg-brand-soft' : (item.value === String(value) ? 'bg-emerald-soft/60' : '')">
                        <span class="w-14 shrink-0 font-mono text-[11px] font-bold text-ink/50" dir="ltr" x-text="item.code"></span>
                        <span class="min-w-0 flex-1 leading-snug" x-text="item.name"></span>
                        <span x-show="item.type" class="shrink-0 rounded-full bg-canvas px-2 py-0.5 text-[10.5px] font-bold text-ink/60" x-text="item.type"></span>
                        <i x-show="item.value === String(value)" class="fa-solid fa-check shrink-0 text-emerald-deep"></i>
                    </button>
                </li>
            </template>
            <li x-show="list.length === 0" class="px-3 py-4 text-center text-[12px] font-bold text-ink/50">{{ __('common.no_results') }}</li>
        </ul>
    </div>
</div>
