<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Password changes for Admin, Agent and ClientUser. Every change rotates the "remember me" token so
 * remembered devices are signed out; other active sessions are ended by the auth.session middleware.
 */
trait ManagesPasswords
{
    /**
     * A password chosen by an administrator or company manager: the owner must replace it at next sign-in.
     */
    public function assignTemporaryPassword(string $password): static
    {
        return $this->changePassword($password, mustChange: true);
    }

    /**
     * A password the account holder chose themselves.
     */
    public function assignOwnPassword(string $password): static
    {
        return $this->changePassword($password, mustChange: false);
    }

    /**
     * A random password that satisfies Password::defaults() (letters and numbers).
     */
    public static function generatePassword(): string
    {
        return Str::password(12, symbols: false);
    }

    /**
     * Whether an encrypted copy of this account's password may be kept for admins to show. Off for
     * everyone unless the model says otherwise and config('safora.show_passwords') is on.
     */
    protected function allowsReadablePassword(): bool
    {
        return false;
    }

    /**
     * Keeps the encrypted copy admins can show (demo sites only). Does not save.
     */
    public function keepReadablePassword(string $password): static
    {
        if ($this->allowsReadablePassword() && config('safora.show_passwords') && $this->readablePassword() !== $password) {
            $this->setAttribute('readable_password', Crypt::encryptString($password));
        }

        return $this;
    }

    /**
     * The current password, or null when it is not known: showing is off, no copy was kept yet, or the
     * password was changed since.
     */
    public function readablePassword(): ?string
    {
        $kept = $this->getAttributes()['readable_password'] ?? null;

        if ($kept === null || ! config('safora.show_passwords')) {
            return null;
        }

        try {
            $password = Crypt::decryptString($kept);
        } catch (DecryptException) {
            return null;
        }

        return Hash::check($password, $this->password) ? $password : null;
    }

    private function changePassword(string $password, bool $mustChange): static
    {
        $this->password = $password;
        $this->must_change_password = $mustChange;
        $this->setRememberToken(Str::random(60));

        if ($this->allowsReadablePassword()) {
            $this->setAttribute('readable_password', null);
            $this->keepReadablePassword($password);
        }

        return $this;
    }
}
