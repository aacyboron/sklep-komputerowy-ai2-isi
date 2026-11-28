@extends('app')
@section('content')
<div class="mx-auto max-w-xl px-4 py-16">
    <h1 class="mb-6 text-2xl font-bold">Weryfikacja dwuetapowa</h1>
    @if (app()->environment('local') && ($secret || $enabled))
        <p class="mb-5 rounded-xl border border-amber-500/50 p-4" role="note">Symulacja na potrzeby projektu — wpisz dowolne 6 cyfr. To nie jest rzeczywiste zabezpieczenie dwuetapowe.</p>
    @endif
    @if (session('status')) <p class="mb-5 rounded-xl border border-emerald-500/40 p-4" role="status">{{ session('status') }}</p> @endif
    @if ($errors->any()) <div class="mb-5 rounded-xl border border-red-500/40 p-4" role="alert">{{ $errors->first() }}</div> @endif
    @if ($enabled)
        <p class="mb-5">Weryfikacja kodem jest włączona. Aby ją wyłączyć, podaj hasło i aktualny kod.</p>
        <form method="POST" action="{{ route('totp.disable') }}" class="space-y-4">
            @csrf
            <div><label for="current_password" class="mb-2 block">Aktualne hasło</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="w-full rounded-xl border border-stone-400 bg-white px-4 py-3 text-gray-900"></div>
            <div><label for="code" class="mb-2 block">Sześciocyfrowy kod</label><input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" class="w-full rounded-xl border border-stone-400 bg-white px-4 py-3 text-gray-900"></div>
            <button type="submit" class="rounded-full bg-purple-600 px-6 py-3 font-bold text-white">Wyłącz TOTP</button>
        </form>
    @elseif ($secret)
        @if (app()->environment('local'))
            <p class="mb-4">Aby potwierdzić symulację, wpisz dowolne 6 cyfr.</p>
        @else
            <p class="mb-4">Dodaj konto ręcznie w aplikacji uwierzytelniającej, wpisując poniższy klucz. Następnie podaj aktualny sześciocyfrowy kod.</p>
        @endif
        @unless (app()->environment('local'))
            <p class="mb-5 break-all rounded-xl border border-stone-400 p-4 font-mono" aria-label="Klucz konfiguracji">{{ $secret }}</p>
        @endunless
        <form method="POST" action="{{ route('totp.confirm') }}" class="space-y-4">
            @csrf
            <label for="code" class="block">Kod z aplikacji @if (app()->environment('local')) (symulacja — dowolne 6 cyfr) @endif</label><input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" class="w-full rounded-xl border border-stone-400 bg-white px-4 py-3 text-gray-900">
            <button type="submit" class="rounded-full bg-purple-600 px-6 py-3 font-bold text-white">Potwierdź i włącz</button>
        </form>
    @else
        @if (app()->environment('local'))
            <p class="mb-5">Aby rozpocząć konfigurację, najpierw potwierdź swoje hasło.</p>
        @else
            <p class="mb-5">Włącz dodatkowy kod z aplikacji uwierzytelniającej. Najpierw potwierdź swoje hasło.</p>
        @endif
        <form method="POST" action="{{ route('totp.start') }}" class="space-y-4">
            @csrf
            <label for="current_password" class="block">Aktualne hasło</label><input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="w-full rounded-xl border border-stone-400 bg-white px-4 py-3 text-gray-900">
            <button type="submit" class="rounded-full bg-purple-600 px-6 py-3 font-bold text-white">Rozpocznij konfigurację</button>
        </form>
    @endif
    <a href="{{ route('profil') }}" class="mt-6 inline-block underline">Wróć do profilu</a>
</div>
@endsection
