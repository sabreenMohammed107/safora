<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\Agent;
use App\Models\ClientUser;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Email + password sign-in shared by the admin and client guards.
 * Five failed attempts per email and IP lock sign-in for a minute (as in the prototype).
 */
class LoginRequest extends FormRequest
{
    public const int MAX_ATTEMPTS = 5;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(string $guard): Authenticatable
    {
        $this->ensureIsNotRateLimited();

        $credentials = $this->only('email', 'password');

        // Admins' hidden support accounts open a company's portal only through "log in as client".
        if ($guard === 'client') {
            $credentials['support_account'] = fn (Builder $query) => $query->whereNull('admin_id')->whereNull('agent_id');
        }

        if (! Auth::guard($guard)->attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($this->throttleKey());

        $user = Auth::guard($guard)->user();

        // Demo sites: accounts from before passwords could be shown are kept at their next sign-in.
        if ($user instanceof ClientUser || $user instanceof Agent) {
            $user->keepReadablePassword($this->string('password')->value());

            if ($user->isDirty('readable_password')) {
                $user->saveQuietly();
            }
        }

        return $user;
    }

    /**
     * Where to go after signing in: the page that sent the guest to this login, but only when it
     * lies inside $area ("admin" or "portal"). Both guards share one session key, so an intended
     * portal URL must not send a freshly signed-in admin to the portal login (and vice versa).
     */
    public function intendedUrlWithin(string $area, string $default): string
    {
        $intended = $this->session()->pull('url.intended');

        if (! is_string($intended)) {
            return $default;
        }

        $path = trim((string) parse_url($intended, PHP_URL_PATH), '/');
        $sameHost = parse_url($intended, PHP_URL_HOST) === $this->getHost();

        return $sameHost && ($path === $area || str_starts_with($path, $area.'/')) ? $intended : $default;
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($this->throttleKey())]),
        ]);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
