@extends('app')
@section('content')
<div class="mx-auto max-w-xl py-16 px-4">
    <h1 class="text-2xl font-bold mb-6">Ustaw nowe hasło</h1>
    @if ($errors->any())
        <div class="mb-5 rounded-xl border border-red-500/40 p-4" role="alert">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div><label for="email" class="block mb-2">Adres e-mail</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email" maxlength="254" class="w-full rounded-xl border border-stone-400 bg-white px-4 py-3 text-gray-900"></div>
        <div><label for="password" class="block mb-2">Nowe hasło</label>
            <input id="password" name="password" type="password" required autocomplete="new-password" maxlength="255" class="w-full rounded-xl border border-stone-400 bg-white px-4 py-3 text-gray-900"></div>
        <p class="text-sm">Co najmniej 8 znaków, mała i wielka litera oraz cyfra.</p>
        <div><label for="password_confirmation" class="block mb-2">Powtórz hasło</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" maxlength="255" class="w-full rounded-xl border border-stone-400 bg-white px-4 py-3 text-gray-900"></div>
        <button type="submit" class="rounded-full bg-purple-600 px-6 py-3 font-bold text-white">Zmień hasło</button>
    </form>
</div>
@endsection
