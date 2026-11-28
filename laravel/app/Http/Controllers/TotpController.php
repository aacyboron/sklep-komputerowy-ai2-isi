<?php

namespace App\Http\Controllers;

use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class TotpController extends Controller
{
    public function show(Request $request): Response
    {
        $pending = $request->session()->get('totp_setup');
        $secret = null;
        if (!$request->user()->totp_enabled_at && is_array($pending)
            && (int) ($pending['user_id'] ?? 0) === (int) $request->user()->id
            && (int) ($pending['expires_at'] ?? 0) >= time()) {
            try { $secret = Crypt::decryptString($pending['secret']); } catch (\Throwable) { $request->session()->forget('totp_setup'); }
        }
        return response()->view('auth.totp-settings', ['enabled' => (bool) $request->user()->totp_enabled_at, 'secret' => $secret])
            ->header('Cache-Control', 'no-store, private');
    }

    public function start(Request $request, TotpService $totp): RedirectResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string', 'max:255']]);
        if (!Hash::check($data['current_password'], $request->user()->password_hash)) {
            return back()->withErrors(['current_password' => 'Nieprawidłowe hasło.']);
        }
        if ($request->user()->totp_enabled_at) return back()->withErrors(['code' => 'TOTP jest już włączone.']);
        $request->session()->put('totp_setup', [
            'user_id' => $request->user()->id,
            'secret' => Crypt::encryptString($totp->newSecret()),
            'expires_at' => time() + 600,
        ]);
        return redirect()->route('totp.settings');
    }

    public function confirm(Request $request, TotpService $totp): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $pending = $request->session()->get('totp_setup');
        if (!is_array($pending) || (int) ($pending['user_id'] ?? 0) !== (int) $request->user()->id || (int) ($pending['expires_at'] ?? 0) < time() || $request->user()->totp_enabled_at) {
            $request->session()->forget('totp_setup');
            return redirect()->route('totp.settings')->withErrors(['code' => 'Konfiguracja wygasła. Zacznij ponownie.']);
        }
        try { $secret = Crypt::decryptString($pending['secret']); } catch (\Throwable) { return back()->withErrors(['code' => 'Nie można odczytać klucza. Zacznij ponownie.']); }
        if (!$totp->verifySecret($secret, $data['code'])) return back()->withErrors(['code' => 'Nieprawidłowy kod.']);
        $request->user()->forceFill(['totp_secret' => $pending['secret'], 'totp_enabled_at' => now()])->save();
        $request->session()->forget('totp_setup');
        return redirect()->route('totp.settings')->with('status', 'Weryfikacja dwuetapowa została włączona.');
    }

    public function disable(Request $request, TotpService $totp): RedirectResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string', 'max:255'], 'code' => ['required', 'digits:6']]);
        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password_hash) || !$totp->verifyUser($user, $data['code'])) {
            return back()->withErrors(['code' => 'Nieprawidłowe hasło lub kod.']);
        }
        $user->forceFill(['totp_secret' => null, 'totp_enabled_at' => null])->save();
        $request->session()->forget('totp_setup');
        return redirect()->route('totp.settings')->with('status', 'Weryfikacja dwuetapowa została wyłączona.');
    }
}
