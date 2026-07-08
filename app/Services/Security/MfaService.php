<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use PragmaRX\Google2FA\Google2FA;

class MfaService
{
    public function __construct(private readonly Google2FA $google2fa) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey();
    }

    public function storeSecret(User $user, string $secret): void
    {
        $user->update(['mfa_secret' => Crypt::encryptString($secret)]);
    }

    public function enable(User $user, string $secret, string $code): bool
    {
        if (! $this->verifyCode($secret, $code)) {
            return false;
        }

        $user->update([
            'mfa_secret' => Crypt::encryptString($secret),
            'mfa_enabled' => true,
        ]);

        return true;
    }

    public function disable(User $user): void
    {
        $user->update(['mfa_secret' => null, 'mfa_enabled' => false]);
    }

    public function verifyUser(User $user, string $code): bool
    {
        if (! $user->mfa_enabled || ! $user->mfa_secret) {
            return true;
        }

        return $this->verifyCode(Crypt::decryptString($user->mfa_secret), $code);
    }

    public function getQrUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(
            config('app.name'),
            $user->email,
            $secret
        );
    }

    private function verifyCode(string $secret, string $code): bool
    {
        return $this->google2fa->verifyKey($secret, $code);
    }
}
