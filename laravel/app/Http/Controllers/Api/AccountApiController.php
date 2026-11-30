<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rule;

class AccountApiController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $request->merge(['email' => is_string($request->input('email')) ? Str::lower(trim($request->input('email'))) : $request->input('email')]);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'min:2', 'max:100', "regex:/^[\\pL\\pM '\\-]+$/u"],
            'last_name' => ['required', 'string', 'min:2', 'max:100', "regex:/^[\\pL\\pM '\\-]+$/u"],
            'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]+$/'],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::min(8)->mixedCase()->numbers()],
        ]);
        $user = User::create([
            'first_name' => trim($data['first_name']), 'last_name' => trim($data['last_name']),
            'email' => $data['email'], 'phone' => $data['phone'] ?? null,
            'password_hash' => Hash::make($data['password']), 'is_Admin' => false,
        ]);
        return response()->json(['data' => ['id' => $user->id, 'email' => $user->email], 'message' => 'Konto utworzone. Zaloguj się.'], 201);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        PasswordBroker::sendResetLink(['email' => Str::lower(trim($data['email']))]);
        return response()->json(['message' => 'Jeśli konto istnieje, wysłano instrukcję zmiany hasła.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'], 'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::min(8)->mixedCase()->numbers()],
        ]);
        $data['email'] = Str::lower(trim($data['email']));
        $status = PasswordBroker::reset($data, function (User $user, string $password) {
            $user->password_hash = Hash::make($password);
            $user->save();
            event(new PasswordReset($user));
        });
        if ($status !== PasswordBroker::PASSWORD_RESET) {
            return response()->json(['message' => 'Link jest nieprawidłowy lub wygasł.'], 422);
        }
        return response()->json(['message' => 'Hasło zostało zmienione. Zaloguj się ponownie.']);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($request->has('email') && is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'first_name' => ['sometimes', 'required', 'string', 'min:2', 'max:100', "regex:/^[\\pL\\pM '\\-]+$/u"],
            'last_name' => ['sometimes', 'required', 'string', 'min:2', 'max:100', "regex:/^[\\pL\\pM '\\-]+$/u"],
            'email' => ['sometimes', 'required', 'email:rfc', 'max:254', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]+$/'],
            'current_password' => ['required_with:password,email', 'string', 'max:255'],
            'password' => ['sometimes', 'required', 'string', 'confirmed', 'max:255', Password::min(8)->mixedCase()->numbers()],
        ]);
        if (!array_intersect(array_keys($data), ['first_name', 'last_name', 'email', 'phone', 'password'])) {
            return response()->json(['message' => 'Podaj dane do zmiany.'], 422);
        }
        if ((isset($data['password']) || isset($data['email'])) && !Hash::check($data['current_password'], $user->password_hash)) {
            return response()->json(['message' => 'Nieprawidłowe aktualne hasło.'], 422);
        }
        foreach (['first_name', 'last_name', 'email', 'phone'] as $field) {
            if (array_key_exists($field, $data)) $user->{$field} = $data[$field];
        }
        if (isset($data['password'])) $user->password_hash = Hash::make($data['password']);
        $user->save();
        return response()->json(['data' => ['id' => $user->id, 'email' => $user->email,
            'first_name' => $user->first_name, 'last_name' => $user->last_name, 'phone' => $user->phone],
            'message' => isset($data['password']) ? 'Dane zmienione. Zaloguj się ponownie.' : 'Dane zmienione.']);
    }

    public function startTotp(Request $request, TotpService $totp): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string', 'max:255']]);
        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password_hash)) return response()->json(['message' => 'Nieprawidłowe hasło.'], 422);
        if ($user->totp_enabled_at) return response()->json(['message' => 'TOTP jest już włączone.'], 409);
        $secret = $totp->newSecret();
        Cache::put('totp-api-setup:' . $user->id, Crypt::encryptString($secret), now()->addMinutes(10));
        $simulation = app()->environment('local');
        $issuer = config('app.name', 'Techblef');
        $uri = 'otpauth://totp/' . rawurlencode($issuer . ':' . $user->email)
            . '?' . http_build_query(['secret' => $secret, 'issuer' => $issuer], '', '&', PHP_QUERY_RFC3986);
        return response()->json(['data' => [
            'secret' => $simulation ? null : $secret,
            'otpauth_uri' => $simulation ? null : $uri,
            'simulation' => $simulation, 'expires_in' => 600,
        ]])->header('Cache-Control', 'no-store, private');
    }

    public function confirmTotp(Request $request, TotpService $totp): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        if ($user->totp_enabled_at) return response()->json(['message' => 'TOTP jest już włączone.'], 409);
        $encrypted = Cache::get('totp-api-setup:' . $user->id);
        if (!is_string($encrypted)) return response()->json(['message' => 'Konfiguracja wygasła. Zacznij ponownie.'], 422);
        try { $secret = Crypt::decryptString($encrypted); } catch (\Throwable) { return response()->json(['message' => 'Nie można odczytać konfiguracji.'], 422); }
        if (!$totp->verifySecret($secret, (string) $data['code'])) return response()->json(['message' => 'Nieprawidłowy kod.'], 422);
        $user->forceFill(['totp_secret' => $encrypted, 'totp_enabled_at' => now()])->save();
        Cache::forget('totp-api-setup:' . $user->id);
        return response()->json(['message' => 'TOTP włączone. Zaloguj się ponownie.']);
    }

    public function disableTotp(Request $request, TotpService $totp): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string', 'max:255'], 'code' => ['required', 'digits:6']]);
        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password_hash) || !$totp->verifyUser($user, (string) $data['code'])) {
            return response()->json(['message' => 'Nieprawidłowe hasło lub kod.'], 422);
        }
        $user->forceFill(['totp_secret' => null, 'totp_enabled_at' => null])->save();
        Cache::forget('totp-api-setup:' . $user->id);
        return response()->json(['message' => 'TOTP wyłączone. Zaloguj się ponownie.']);
    }
}
