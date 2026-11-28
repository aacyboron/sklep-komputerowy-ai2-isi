@extends('app')
@section('content')
<div class="mx-auto max-w-xl py-16 px-4">
    <h1 class="text-2xl font-bold mb-6">Odzyskiwanie hasła</h1>
    <p class="mb-6">Podaj adres e-mail powiązany z kontem. Wyślemy instrukcję zmiany hasła.</p>
    @if (session('status'))
        <p class="mb-5 rounded-xl border border-emerald-500/40 p-4" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="mb-5 rounded-xl border border-red-500/40 p-4" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf
        <label for="email" class="block">Adres e-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" maxlength="254" class="w-full rounded-xl border border-stone-400 bg-white px-4 py-3 text-gray-900">
        <button type="submit" class="rounded-full bg-purple-600 px-6 py-3 font-bold text-white">Wyślij instrukcję</button>
        <a href="{{ route('log_in') }}" class="inline-block ml-3 underline">Wróć do logowania</a>
    </form>
</div>
@endsection
