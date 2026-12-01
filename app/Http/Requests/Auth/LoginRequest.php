<?php

namespace App\Http\Requests\Auth;

use App\Exceptions\LdapUnavailableException;
use App\Models\User;
use App\Services\LdapAuthenticator;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const int MAX_ATTEMPTS = 5;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Authenticate against LDAP, then log in the matching local user (created on first login).
     *
     * @throws ValidationException
     */
    public function authenticate(LdapAuthenticator $ldap): void
    {
        $this->ensureIsNotRateLimited();

        $uid = $this->uid();
        try {
            $profile = $uid === null ? null : $ldap->authenticate($uid, (string) $this->input('password'));
        } catch (LdapUnavailableException $e) {
            Log::error('LDAP login unavailable', ['message' => $e->getMessage()]);

            throw ValidationException::withMessages(['username' => 'Layanan autentikasi sedang tidak tersedia. Coba lagi nanti.']);
        }

        if ($profile === null) {
            RateLimiter::hit($this->throttleKey(), 60);

            throw ValidationException::withMessages(['username' => trans('auth.failed')]);
        }

        RateLimiter::clear($this->throttleKey());

        $user = User::firstOrNew(['email' => $profile['email']]);
        $user->name = $profile['name'];
        $user->password ??= Str::random(64);
        $user->save();

        Auth::login($user, $this->boolean('remember'));
    }

    /**
     * The LDAP uid from "uid" or "uid@<ldap domain>"; null for other domains or invalid characters.
     */
    public function uid(): ?string
    {
        $username = Str::lower(trim((string) $this->input('username')));
        [$uid, $domain] = array_pad(explode('@', $username, 2), 2, null);

        if ($domain !== null && $domain !== Str::lower((string) config('services.ldap.domain'))) {
            return null;
        }

        return preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $uid) ? $uid : null;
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
            'username' => trans('auth.throttle', ['seconds' => RateLimiter::availableIn($this->throttleKey())]),
        ]);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower((string) $this->input('username')).'|'.$this->ip());
    }
}
