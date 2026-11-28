<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use PragmaRX\Google2FA\Google2FA;

class TotpService
{
    public function newSecret(): string
    {
        return (new Google2FA())->generateSecretKey();
    }

    public function verifySecret(string $secret, string $code): bool
    {
        if (app()->environment('local')) {
            // Demonstration only: this is not a second factor.
            return preg_match('/^[0-9]{6}$/D', $code) === 1;
        }

        return (new Google2FA())->verifyKey($secret, $code, 1);
    }

    public function verifyUser(User $user, string $code): bool
    {
        if (!$user->totp_secret || !$user->totp_enabled_at) return false;
        try {
            return $this->verifySecret(Crypt::decryptString($user->totp_secret), $code);
        } catch (\Throwable) {
            return false;
        }
    }
}
