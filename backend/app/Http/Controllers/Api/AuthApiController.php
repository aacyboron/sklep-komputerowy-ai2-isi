<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthApiController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $user = User::where('email', Str::lower(trim($data['email'])))->first();
        if (!$user || !Hash::check($data['password'], $user->password_hash)) {
            return response()->json(['message' => 'Nieprawidłowy e-mail lub hasło.'], 401);
        }
        if (self::accountBlocked($user)) {
            return response()->json(['message' => 'Konto jest zablokowane.'], 403);
        }
        if ($user->totp_enabled_at) {
            $challenge = bin2hex(random_bytes(32));
            Cache::put('totp-login:' . hash('sha256', $challenge), [
                'user_id' => $user->id,
                'fingerprint' => $user->passwordTokenFingerprint(),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(5)->timestamp,
            ], now()->addMinutes(5));
            return response()->json(['requires_totp' => true, 'challenge' => $challenge, 'expires_in' => 300])
                ->header('Cache-Control', 'no-store, private');
        }
        return $this->issueToken($user);
    }

    public function verifyTotp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'code' => ['required', 'digits:6'],
        ]);
        $key = 'totp-login:' . hash('sha256', $data['challenge']);
        return Cache::lock($key . ':lock', 10)->block(3, function () use ($key, $data) {
            $pending = Cache::get($key);
            if (!is_array($pending) || ($pending['expires_at'] ?? 0) <= now()->timestamp) {
                Cache::forget($key);
                return response()->json(['message' => 'Logowanie wygasło. Podaj ponownie e-mail i hasło.'], 401);
            }
            $user = User::find($pending['user_id']);
            if (!$user || !$user->totp_enabled_at || self::accountBlocked($user)
                || !hash_equals($pending['fingerprint'], $user->passwordTokenFingerprint())) {
                Cache::forget($key);
                return response()->json(['message' => 'Logowanie wygasło. Podaj ponownie e-mail i hasło.'], 401);
            }
            if (!app(\App\Services\TotpService::class)->verifyUser($user, (string) $data['code'])) {
                $pending['attempts']++;
                if ($pending['attempts'] >= 5) {
                    Cache::forget($key);
                    return response()->json(['message' => 'Za dużo prób. Zaloguj się ponownie.'], 401);
                }
                Cache::put($key, $pending, now()->addSeconds(max(1, $pending['expires_at'] - now()->timestamp)));
                return response()->json(['message' => 'Nieprawidłowy kod uwierzytelniający.'], 401);
            }
            Cache::forget($key);
            return $this->issueToken($user);
        });
    }

    private function issueToken(User $user): JsonResponse
    {
        $token = auth('api')->login($user);
        return response()->json(['access_token' => $token, 'token_type' => 'bearer', 'expires_in' => auth('api')->factory()->getTTL() * 60])
            ->header('Cache-Control', 'no-store, private');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        return response()->json(['data' => [
            'id' => $user->id, 'email' => $user->email, 'first_name' => $user->first_name,
            'last_name' => $user->last_name, 'phone' => $user->phone, 'is_admin' => (bool) $user->is_Admin,
            'totp_enabled' => $user->totp_enabled_at !== null,
        ]]);
    }

    public function logout(): JsonResponse
    {
        auth('api')->logout();
        return response()->json(['message' => 'Wylogowano.']);
    }

    public static function accountBlocked(User $user): bool
    {
        $ban = DB::table('bans')->where('id_users', $user->id)->orderByDesc('id')->first(['end_time']);
        if (!$ban) return false;
        if ($ban->end_time === null || in_array(strtolower(trim((string) $ban->end_time)), ['infinity', 'infinite'], true)) return true;
        try { return now()->lt(Carbon::parse($ban->end_time)); } catch (\Throwable) { return true; }
    }
}
