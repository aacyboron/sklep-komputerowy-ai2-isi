@extends('app')

@section('content')
@php
    $profilePageScript = file_exists(resource_path('js/profile-page.js'))
        ? file_get_contents(resource_path('js/profile-page.js'))
        : '';

    $fieldLabels = [
        'first_name' => 'Imię',
        'last_name' => 'Nazwisko',
        'address_street' => 'Ulica i numer',
        'address_postal_code' => 'Kod pocztowy',
        'address_city' => 'Miasto',
        'phone' => 'Numer telefonu',
        'email' => 'Adres e-mail',
    ];

@endphp

<div class="mx-auto max-w-7xl space-y-8 text-white">
    <div class="space-y-2">
        <p class="text-xs uppercase tracking-[0.35em] text-highlight-300/70">Panel użytkownika</p>
        <h1 class="font-['Bruno_Ace'] text-3xl text-white sm:text-4xl">Twój profil</h1>
    </div>

    @if (session('success'))
        <div class="rounded-3xl border border-emerald-400/40 bg-emerald-500/10 px-5 py-4 text-sm text-emerald-100">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-3xl border border-rose-400/40 bg-rose-500/10 px-5 py-4 text-sm text-rose-100">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-3xl border border-amber-400/40 bg-amber-500/10 px-5 py-4 text-sm text-amber-50">
            <p class="mb-2 font-semibold">Nie udało się zapisać wszystkich zmian:</p>
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <a href="{{ route('profile.rejected-reviews') }}" class="inline-flex rounded-full border border-brand-500/50 px-5 py-3 font-bold transition hover:bg-brand-500/20">Usunięte komentarze</a>
    <a href="{{ route('totp.settings') }}" class="inline-flex rounded-full border border-brand-500/50 px-5 py-3 font-bold transition hover:bg-brand-500/20">Ustawienia weryfikacji dwuetapowej (TOTP)</a>
    <div class="grid gap-8 xl:grid-cols-[360px_minmax(0,1fr)] items-start">
        <section class="rounded-[2rem] border border-highlight-300/30 theme-panel p-6 shadow-[0_0_45px_rgba(80,180,255,0.12)]">
            <div class="mb-6 flex items-center justify-between gap-4">
                <div>
                    <h2 class="font-['Bruno_Ace'] text-2xl text-white">Dane użytkownika</h2>
                </div>
                <div class="flex h-12 w-12 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-highlight-100">
                    <i class="fa-regular fa-user text-lg"></i>
                </div>
            </div>


            <form method="POST" action="{{ route('profil.update') }}" id="profile-form" class="space-y-6">
                @csrf

                <div class="space-y-4">
                    @foreach ($fieldLabels as $field => $label)
                        <div class="rounded-[1.6rem] border border-white/20 bg-slate-950/15 p-4">
                            <div class="mb-2 flex items-center justify-between gap-4">
                                <label for="{{ $field }}" class="font-['Bruno_Ace'] text-sm text-highlight-50">{{ $label }}</label>
                            </div>
                            <input
                                id="{{ $field }}"
                                name="{{ $field }}"
                                type="{{ $field === 'email' ? 'email' : 'text' }}"
                                value="{{ old($field, $userData[$field]) }}"
                                readonly
                                class="profile-edit-field w-full rounded-full border border-white/15 bg-[linear-gradient(90deg,rgba(123,97,255,0.55),rgba(142,65,255,0.8))] px-4 py-3 text-sm text-white placeholder:text-white/55 outline-none transition focus:border-highlight-300/60 focus:bg-slate-900/40 focus:ring-2 focus:ring-highlight-300/30 read-only:cursor-default read-only:opacity-95"
                            >
                        </div>
                    @endforeach
                </div>


                <div id="password-section" class="hidden rounded-[1.8rem] border border-white/20 bg-slate-950/15 p-4">
                    <h3 class="mb-4 font-['Bruno_Ace'] text-xl text-white">Zabezpieczenia konta</h3>
                    <div class="space-y-4">
                        <div>
                            <label for="current_password" class="mb-2 block text-sm text-highlight-50">
                                Aktualne hasło
                                <span class="text-white/55">(wymagane przy zmianie hasła lub e-maila)</span>
                            </label>
                            <input
                                id="current_password"
                                name="current_password"
                                type="password"
                                autocomplete="current-password"
                                class="w-full rounded-full border border-white/15 bg-[linear-gradient(90deg,rgba(123,97,255,0.55),rgba(142,65,255,0.8))] px-4 py-3 text-sm text-white placeholder:text-white/55 outline-none transition focus:border-highlight-300/60 focus:ring-2 focus:ring-highlight-300/30"
                            >
                        </div>

                        <div>
                            <label for="password" class="mb-2 block text-sm text-highlight-50">Nowe hasło</label>
                            <input
                                id="password"
                                name="password"
                                type="password"
                                autocomplete="new-password"
                                class="w-full rounded-full border border-white/15 bg-[linear-gradient(90deg,rgba(123,97,255,0.55),rgba(142,65,255,0.8))] px-4 py-3 text-sm text-white placeholder:text-white/55 outline-none transition focus:border-highlight-300/60 focus:ring-2 focus:ring-highlight-300/30"
                            >
                            <p class="mt-2 text-xs text-white/55">Minimum 8 znaków, mała i wielka litera oraz cyfra.</p>
                        </div>

                        <div>
                            <label for="password_confirmation" class="mb-2 block text-sm text-highlight-50">Powtórz hasło</label>
                            <input
                                id="password_confirmation"
                                name="password_confirmation"
                                type="password"
                                autocomplete="new-password"
                                class="w-full rounded-full border border-white/15 bg-[linear-gradient(90deg,rgba(123,97,255,0.55),rgba(142,65,255,0.8))] px-4 py-3 text-sm text-white placeholder:text-white/55 outline-none transition focus:border-highlight-300/60 focus:ring-2 focus:ring-highlight-300/30"
                            >
                        </div>

                        <p id="password-mismatch-message" class="hidden rounded-2xl border border-rose-300/40 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                            Hasło i powtórzone hasło muszą być takie same.
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    id="profile-toggle-edit-button"
                    class="w-full rounded-full bg-[linear-gradient(90deg,rgba(129,150,255,0.95),rgba(164,66,255,0.95))] px-6 py-4 font-['Bruno_Ace'] text-lg text-white shadow-[0_12px_35px_rgba(126,76,255,0.35)] transition hover:scale-[1.01]"
                >
                    Edytuj profil
                </button>

                <button
                    type="submit"
                    id="profile-submit-button"
                    class="hidden w-full rounded-full bg-[linear-gradient(90deg,rgba(129,150,255,0.95),rgba(164,66,255,0.95))] px-6 py-4 font-['Bruno_Ace'] text-lg text-white shadow-[0_12px_35px_rgba(126,76,255,0.35)] transition hover:scale-[1.01] disabled:cursor-not-allowed disabled:opacity-60"
                >
                    Potwierdź
                </button>
            </form>
        </section>

        <div class="space-y-8">
            <section class="rounded-[2rem] border border-highlight-300/30 theme-panel p-6 shadow-[0_0_45px_rgba(80,180,255,0.12)]">
                <div class="mb-5 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 class="font-['Bruno_Ace'] text-2xl text-white">Zamówienia w trakcie</h2>
                    </div>


                </div>


                <div class="space-y-4" id="shipment-list">
                    @forelse ($shipments as $shipment)
                        @include('partials.profile-shipment-card', ['shipment' => $shipment, 'selectable' => false])
                    @empty
                        <div class="rounded-[1.8rem] border border-dashed border-white/20 bg-slate-950/15 px-5 py-8 text-center text-sm text-highlight-50/80" data-empty-shipments>
                            Nie ma aktualnie zamówień w trakcie.
                        </div>
                    @endforelse
                </div>
            </section>

            <section class="rounded-[2rem] border border-highlight-300/30 theme-panel p-6 shadow-[0_0_45px_rgba(80,180,255,0.12)]">
                <details class="group">
                    <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-4">
                        <h2 class="font-['Bruno_Ace'] text-2xl text-white">Historia zamówień</h2>
                        <span class="rounded-full border border-white/15 bg-slate-950/15 px-4 py-2 text-sm text-white/70 transition group-open:bg-white/10">
                            Rozwiń / zwiń
                        </span>
                    </summary>

                    <div class="mt-5 space-y-4">
                        @forelse ($shipmentHistory as $shipment)
                            @include('partials.profile-shipment-card', ['shipment' => $shipment, 'selectable' => false])
                        @empty
                            <div class="rounded-[1.8rem] border border-dashed border-white/20 bg-slate-950/15 px-5 py-8 text-center text-sm text-highlight-50/80">
                                Nie masz jeszcze zamówień w historii.
                            </div>
                        @endforelse
                    </div>
                </details>
            </section>


        </div>
    </div>
</div>

@if ($profilePageScript !== '')
    <script>
        {!! $profilePageScript !!}
    </script>
@endif


@endsection
