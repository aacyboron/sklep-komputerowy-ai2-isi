<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function requestForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        $email = Str::lower(trim($data['email']));
        Password::sendResetLink(['email' => $email]);
        return back()->with('status', 'Jeśli konto o tym adresie istnieje, wysłaliśmy instrukcję zmiany hasła.');
    }

    public function resetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email', '')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'confirmed', 'max:255', PasswordRule::min(8)->mixedCase()->numbers()],
        ]);
        $data['email'] = Str::lower(trim($data['email']));
        $status = Password::reset($data, function (User $user, string $password) {
            $user->password_hash = Hash::make($password);
            $user->save();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'Link jest nieprawidłowy lub wygasł. Poproś o nowy.'])->onlyInput('email');
        }
        return redirect()->route('log_in')->with('status', 'Hasło zostało zmienione. Możesz się zalogować.');
    }
}
