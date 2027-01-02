{{--
    Eye button that shows an account's password to an admin (config safora.show_passwords, demo sites only).
    The password is fetched on click, never printed in the page. Params: $action (POST url, JSON), $label (bool, optional).
--}}
@if (config('safora.show_passwords'))
    <span class="relative inline-block" x-data="{
              open: false, busy: false, copied: false, password: null, message: '',
              async toggle() {
                  if (this.open) { this.close(); return; }
                  this.busy = true;
                  try {
                      const response = await fetch(@js($action), { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
                      if (! response.ok) { throw new Error(response.status); }
                      this.password = (await response.json()).password;
                      this.message = this.password === null ? @js(__('accounts.password.unknown')) : '';
                  } catch (error) {
                      this.message = @js(__('accounts.password.show_failed'));
                  }
                  this.busy = false;
                  this.open = true;
              },
              close() { this.open = false; this.password = null; this.message = ''; },
              copy() { navigator.clipboard.writeText(this.password).then(() => { this.copied = true; setTimeout(() => this.copied = false, 2000) }) },
          }" @keydown.escape="close()">
        <button type="button" @click="toggle()" :disabled="busy" :aria-expanded="open" class="btn-ghost {{ ($label ?? false) ? '' : 'px-2.5!' }}"
                title="{{ __('common.show_password') }}" aria-label="{{ __('common.show_password') }}">
            <i class="fa-regular" :class="open ? 'fa-eye-slash' : 'fa-eye'"></i>
            @if ($label ?? false)
                <span x-text="open ? @js(__('common.hide_password')) : @js(__('common.show_password'))">{{ __('common.show_password') }}</span>
            @endif
        </button>
        <span x-show="open" x-cloak role="status" class="inline-flex items-center gap-2 rounded-lg border border-black/10 bg-white px-2.5 py-1.5 text-[12.5px]">
            <span x-show="password !== null" x-text="password" dir="ltr" class="font-mono font-bold"></span>
            <button type="button" x-show="password !== null" @click="copy()" class="text-ink/50 hover:text-ink" title="{{ __('accounts.password.copy') }}" aria-label="{{ __('accounts.password.copy') }}">
                <i class="fa-regular" :class="copied ? 'fa-circle-check' : 'fa-copy'"></i>
            </button>
            <span x-show="message" x-text="message" class="font-semibold text-amber-deep whitespace-normal"></span>
        </span>
    </span>
@endif
