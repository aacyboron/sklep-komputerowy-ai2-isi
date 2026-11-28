@extends('app')
@section('content')
<div class="mx-auto max-w-xl px-4 py-16">
    <h1 class="mb-5 text-2xl font-bold">Kod weryfikacyjny</h1>
    @if (app()->environment('local'))
        <p class="mb-5">Kod z aplikacji <strong>(symulacja — wpisz dowolne 6 cyfr)</strong>.</p>
    @else
        <p class="mb-5">Wpisz sześciocyfrowy kod z aplikacji uwierzytelniającej.</p>
    @endif
    @if ($errors->any()) <div class="mb-5 rounded-xl border border-red-500/40 p-4" role="alert">{{ $errors->first() }}</div> @endif
    <form method="POST" action="{{ route('totp.verify') }}" class="space-y-4">
        @csrf
        <label for="code" class="block">Kod z aplikacji @if (app()->environment('local')) (symulacja) @endif</label>
        <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" autofocus class="w-full rounded-xl border border-stone-400 bg-white px-4 py-3 text-gray-900">
        <button type="submit" class="rounded-full bg-purple-600 px-6 py-3 font-bold text-white">Zaloguj się</button>
    </form>
    <a href="{{ route('log_in') }}" class="mt-6 inline-block underline">Wróć do logowania</a>
</div>
@endsection
