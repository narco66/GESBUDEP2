<?php

namespace App\Livewire\Auth;

use App\Models\LoginLog;
use App\Models\User;
use App\Services\Security\MfaService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Connexion — GESBUDEP')]
class Login extends Component
{
    public string $login = '';

    public string $password = '';

    public bool $remember = false;

    public bool $mfaStep = false;

    public string $mfa_code = '';

    public ?string $pendingUserId = null;

    public function authenticate(MfaService $mfa): void
    {
        $this->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $this->login = trim($this->login);
        $key = 'login:'.request()->ip().':'.$this->login;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'login' => 'Trop de tentatives. Réessayez dans '.RateLimiter::availableIn($key).' secondes.',
            ]);
        }

        $user = User::query()
            ->where('email', $this->login)
            ->orWhere('username', $this->login)
            ->first();

        if (! $user || ! Hash::check($this->password, $user->password)) {
            RateLimiter::hit($key, 300);
            $this->logAttempt($user, false, 'invalid_credentials');

            throw ValidationException::withMessages([
                'login' => 'Identifiants incorrects.',
            ]);
        }

        if ($user->status !== 'active') {
            $this->logAttempt($user, false, 'inactive_account');
            throw ValidationException::withMessages([
                'login' => 'Compte inactif. Contactez l\'administrateur.',
            ]);
        }

        if ($user->isLocked()) {
            $this->logAttempt($user, false, 'account_locked');
            throw ValidationException::withMessages([
                'login' => 'Compte verrouillé temporairement.',
            ]);
        }

        RateLimiter::clear($key);

        if ($user->mfa_enabled) {
            $this->pendingUserId = $user->id;
            $this->mfaStep = true;
            $this->password = '';

            return;
        }

        $this->completeLogin($user);
    }

    public function verifyMfa(MfaService $mfa): void
    {
        $this->validate(['mfa_code' => 'required|string|size:6']);

        $user = User::query()->find($this->pendingUserId);
        if (! $user || ! $mfa->verifyUser($user, $this->mfa_code)) {
            $this->logAttempt($user, false, 'invalid_mfa');
            throw ValidationException::withMessages(['mfa_code' => 'Code MFA invalide.']);
        }

        $this->completeLogin($user);
    }

    private function completeLogin(User $user): void
    {
        $user->update([
            'last_login_at' => now(),
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ]);

        Auth::login($user, $this->remember);
        session()->regenerate();
        $this->logAttempt($user, true);

        $this->redirect(\App\Support\Navigation::postLoginUrl(), navigate: true);
    }

    private function logAttempt(?User $user, bool $successful, ?string $reason = null): void
    {
        LoginLog::query()->create([
            'user_id' => $user?->id,
            'email_attempted' => $this->login,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'successful' => $successful,
            'failure_reason' => $reason,
            'logged_at' => now(),
        ]);
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
