{{--
    Password field with an eye button that shows / hides what is typed. Other attributes (required, autocomplete…)
    go to the input. `login` = the large sign-in style with a lock icon.
    The input is always LTR while the button follows the page, so the padding is set on the button's side.
--}}
@props(['name' => 'password', 'login' => false])

<span class="relative mt-1 block" x-data="{ show: false }">
    @if ($login)
        <i class="fa-solid fa-lock absolute start-3.5 top-1/2 -translate-y-1/2 text-ink/40"></i>
    @endif
    <input name="{{ $name }}" type="password" :type="show ? 'text' : 'password'" dir="ltr"
           {{ $attributes->class([
               'w-full rounded-xl border border-black/10 bg-white ps-10 pe-11 rtl:ps-11 py-3 text-[14.5px] font-mono outline-none focus:border-teal focus:ring-4 focus:ring-teal/10' => $login,
               'fld mt-0 pe-11 rtl:ps-11 font-mono' => ! $login,
           ]) }}>
    <button type="button" @click="show = ! show" class="absolute end-2 top-1/2 -translate-y-1/2 w-8 h-8 rounded-lg text-ink/50 hover:bg-canvas"
            title="{{ __('common.show_password') }}" aria-label="{{ __('common.show_password') }}"
            :title="show ? @js(__('common.hide_password')) : @js(__('common.show_password'))"
            :aria-label="show ? @js(__('common.hide_password')) : @js(__('common.show_password'))">
        <i class="fa-regular fa-eye" :class="{ 'fa-eye': ! show, 'fa-eye-slash': show }"></i>
    </button>
</span>
