<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthApiController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
            'totp_code' => ['nullable', 'digits:6'],
        ]);
        $user = User::where('email', Str::lower(trim($data['email'])))->first();
        if (!$user || !Hash::check($data['password'], $user->password_hash)) {
            return response()->json(['message' => 'Nieprawidłowy e-mail lub hasło.'], 401);
        }
        if (self::accountBlocked($user)) {
            return response()->json(['message' => 'Konto jest zablokowane.'], 403);
        }
        if ($user->totp_enabled_at && (empty($data['totp_code']) || !app(\App\Services\TotpService::class)->verifyUser($user, $data['totp_code']))) {
            return response()->json(['message' => 'Podaj poprawny kod uwierzytelniający.'], 401);
        }
        $token = auth('api')->login($user);
        return response()->json(['access_token' => $token, 'token_type' => 'bearer', 'expires_in' => auth('api')->factory()->getTTL() * 60]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        return response()->json(['data' => [
            'id' => $user->id, 'email' => $user->email, 'first_name' => $user->first_name,
            'last_name' => $user->last_name, 'phone' => $user->phone, 'is_admin' => (bool) $user->is_Admin,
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
