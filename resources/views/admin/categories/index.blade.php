{{-- Client center · sector categories (11_ClientCenter.html view "categories"). --}}
@php
    $drafts = $categories->mapWithKeys(fn ($category) => [$category->id => [
        'id' => $category->id,
        'action' => route('admin.categories.update', $category),
        'name_ar' => $category->getTranslation('name', 'ar', false),
        'name_en' => $category->getTranslation('name', 'en', false),
        'icon' => $category->icon ?: 'fa-building',
        'sectors' => $category->sectors->pluck('id')->all(),
        'active' => $category->active,
    ]]);
    $blank = ['id' => null, 'action' => route('admin.categories.store'), 'name_ar' => '', 'name_en' => '', 'icon' => 'fa-building', 'sectors' => [], 'active' => true];
    $reopen = $errors->any() ? [
        'id' => old('category_id') ? (int) old('category_id') : null,
        'action' => old('category_id') ? route('admin.categories.update', (int) old('category_id')) : route('admin.categories.store'),
        'name_ar' => old('name.ar', ''),
        'name_en' => old('name.en', ''),
        'icon' => old('icon', 'fa-building'),
        'sectors' => array_map('intval', old('sectors', [])),
        'active' => (bool) old('active', true),
    ] : null;
@endphp

<x-layouts.admin :title="__('admin.client_center.tabs.categories')" eyebrow="CLIENT MANAGEMENT & PORTAL" :heading="__('admin.clients.heading')" :intro="__('admin.clients.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.dashboard') }}" class="hover:text-ink">{{ __('admin.nav.dashboard') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.client_center.tabs.categories') }}</span>
    </x-slot:breadcrumbs>
    <x-slot:actions><x-client-center-tabs active="categories" /></x-slot:actions>

    <div x-data="{ draft: @js($reopen), drafts: @js($drafts), blank: @js($blank),
                   open(id) { this.draft = JSON.parse(JSON.stringify(id ? this.drafts[id] : this.blank)) },
                   toggle(id) { const i = this.draft.sectors.indexOf(id); i > -1 ? this.draft.sectors.splice(i, 1) : this.draft.sectors.push(id) } }"
         class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-[13px] text-ink/70 max-w-2xl">{{ __('admin.categories.intro') }}</p>
            <button type="button" @click="open(null)" class="btn-primary"><i class="fa-solid fa-plus"></i> {{ __('admin.categories.add') }}</button>
        </div>

        <div class="card overflow-x-auto">
            <table class="w-full text-sm min-w-[860px]">
                <thead>
                    <tr class="text-[11px] font-extrabold text-ink/65 bg-canvas/60">
                        <th class="px-4 py-2.5 text-start">{{ __('admin.categories.columns.category') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('admin.categories.columns.sectors') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('admin.categories.columns.clients') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('admin.categories.columns.status') }}</th>
                        <th class="px-4 py-2.5 text-end">{{ __('admin.clients.columns.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($categories as $category)
                        <tr @class(['border-t border-black/5', 'bg-canvas/40' => ! $category->active])>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center">
                                        <i @class(['fa-solid', $category->icon ?: 'fa-building', 'text-brand-deep' => $category->active, 'text-ink/40' => ! $category->active])></i>
                                    </span>
                                    <div>
                                        <p class="font-extrabold">{{ $category->getTranslation('name', 'ar') }}</p>
                                        <p class="text-[11.5px] text-ink/60" dir="ltr">{{ $category->getTranslation('name', 'en', false) }} <span class="font-mono text-ink/40">· {{ $category->code }}</span></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @forelse ($category->sectors->sortBy('key') as $sector)
                                        <span class="px-1.5 py-0.5 rounded bg-teal-soft text-teal-deep text-[11px] font-bold" title="{{ $sector->key }}">{{ $sector->name }}</span>
                                    @empty
                                        <span class="text-[12px] text-ink/50">—</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="px-4 py-3 font-mono font-bold">{{ $category->clients_count }}</td>
                            <td class="px-4 py-3">
                                <form method="POST" action="{{ route('admin.categories.status', $category) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" role="switch" aria-checked="{{ $category->active ? 'true' : 'false' }}" class="inline-flex items-center gap-2 text-[12px] font-bold">
                                        <span @class(['w-9 h-5 rounded-full relative transition', 'bg-emerald' => $category->active, 'bg-black/15' => ! $category->active])>
                                            <span @class(['absolute top-0.5 w-4 h-4 rounded-full bg-white shadow transition-all', 'start-0.5' => $category->active, 'start-[18px]' => ! $category->active])></span>
                                        </span>
                                        <span @class(['text-emerald-deep' => $category->active, 'text-ink/55' => ! $category->active])>{{ $category->active ? __('admin.categories.active') : __('admin.categories.inactive') }}</span>
                                    </button>
                                </form>
                            </td>
                            <td class="px-4 py-3 text-end whitespace-nowrap">
                                <button type="button" @click="open({{ $category->id }})" class="px-2.5 py-1.5 rounded-lg hover:bg-canvas text-[12px] font-bold text-ink/70"><i class="fa-solid fa-pen text-[10px]"></i> {{ __('common.edit') }}</button>
                                @if ($category->clients_count > 0)
                                    <button type="button" disabled title="{{ __('admin.categories.flash.in_use', ['name' => $category->name, 'count' => $category->clients_count]) }}" class="px-2.5 py-1.5 rounded-lg text-[12px] font-bold text-ink/30 cursor-not-allowed"><i class="fa-solid fa-trash-can text-[10px]"></i> {{ __('common.delete') }}</button>
                                @else
                                    <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" class="inline" onsubmit="return confirm(@js(__('admin.categories.confirm_delete', ['name' => $category->name])))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg hover:bg-rose-soft text-[12px] font-bold text-ink/60 hover:text-rose"><i class="fa-solid fa-trash-can text-[10px]"></i> {{ __('common.delete') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-ink/55">{{ __('admin.categories.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Add / edit dialog --}}
        <div x-show="draft" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @keydown.escape.window="draft = null">
            <template x-if="draft">
                <form method="POST" :action="draft.action" class="bg-white rounded-2xl w-full max-w-xl max-h-[92vh] overflow-y-auto p-5 space-y-3" @click.outside="draft = null">
                    @csrf
                    <template x-if="draft.id"><input type="hidden" name="_method" value="PUT"></template>
                    <input type="hidden" name="category_id" :value="draft.id ?? ''">

                    <p class="font-extrabold" x-text="draft.id ? @js(__('admin.categories.edit')) : @js(__('admin.categories.add'))"></p>

                    @if ($errors->any())
                        <div class="rounded-lg bg-rose-soft px-3 py-2 text-[12.5px] font-bold text-rose-deep" role="alert">
                            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                        </div>
                    @endif

                    <div class="grid grid-cols-2 gap-3">
                        <label class="block"><span class="lbl">{{ __('admin.categories.fields.name_ar') }} *</span><input name="name[ar]" class="fld" x-model="draft.name_ar" required maxlength="120"></label>
                        <label class="block"><span class="lbl">{{ __('admin.categories.fields.name_en') }}</span><input name="name[en]" class="fld" dir="ltr" x-model="draft.name_en" maxlength="120"></label>
                    </div>

                    <div>
                        <span class="lbl">{{ __('admin.categories.fields.icon') }}</span>
                        <input type="hidden" name="icon" :value="draft.icon">
                        <div class="mt-1 flex flex-wrap gap-1.5">
                            @foreach ($icons as $icon)
                                <button type="button" @click="draft.icon = @js($icon)" aria-label="{{ $icon }}" class="w-9 h-9 rounded-lg border flex items-center justify-center"
                                        :class="draft.icon === @js($icon) ? 'bg-ink text-white border-ink' : 'border-black/10 hover:bg-canvas'"><i class="fa-solid {{ $icon }}"></i></button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <span class="lbl">{{ __('admin.categories.fields.sectors') }}</span>
                        <template x-for="id in draft.sectors" :key="id"><input type="hidden" name="sectors[]" :value="id"></template>
                        <div class="mt-1 flex flex-wrap gap-1">
                            @foreach ($sectors as $sector)
                                <button type="button" @click="toggle({{ $sector->id }})" title="{{ $sector->key }}" class="px-2 py-1 rounded-md text-[11.5px] font-bold border"
                                        :class="draft.sectors.includes({{ $sector->id }}) ? 'bg-teal text-white border-teal' : 'border-black/10 text-ink/70 hover:bg-canvas'">{{ $sector->name }}</button>
                            @endforeach
                        </div>
                    </div>

                    <label class="inline-flex items-center gap-2 text-[13px] font-bold">
                        <input type="hidden" name="active" value="0">
                        <input type="checkbox" name="active" value="1" x-model="draft.active" class="w-4 h-4 accent-brand"> {{ __('admin.categories.fields.active') }}
                    </label>

                    <div class="flex gap-2 pt-1">
                        <button type="button" @click="draft = null" class="flex-1 btn-ghost justify-center">{{ __('common.cancel') }}</button>
                        <button type="submit" class="flex-1 btn-primary justify-center">{{ __('common.save') }}</button>
                    </div>
                </form>
            </template>
        </div>
    </div>
</x-layouts.admin>
