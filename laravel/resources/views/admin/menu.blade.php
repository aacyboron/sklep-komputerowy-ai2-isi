<aside class="w-full xl:w-[260px] xl:sticky xl:top-8 self-start bg-black/40 backdrop-blur-xl border border-white/10 rounded-3xl p-6 shadow-xl">
    <h2 class="text-white text-xl mb-6 font-bruno">Menu</h2>
    <nav class="admin-menu flex flex-col gap-3 text-sm uppercase tracking-[0.25em] text-brand-300" aria-label="Menu administratora" @if(request()->routeIs('admin') && request('action') !== 'add-product') data-admin-sections @endif>
        <a href="{{ route('admin') }}#sklep" data-admin-section class="rounded-xl border border-transparent px-3 py-2 hover:text-white hover:border-white/10 hover:bg-white/5 transition">Sklep</a>
        <a href="{{ route('admin') }}#konta" data-admin-section class="rounded-xl border border-transparent px-3 py-2 hover:text-white hover:border-white/10 hover:bg-white/5 transition">Konta</a>
        <a href="{{ route('admin') }}#statystyki" data-admin-section class="rounded-xl border border-transparent px-3 py-2 hover:text-white hover:border-white/10 hover:bg-white/5 transition">Statystyki</a>
        <a href="{{ route('admin') }}#wykresy" data-admin-section class="rounded-xl border border-transparent px-3 py-2 hover:text-white hover:border-white/10 hover:bg-white/5 transition">Wykresy</a>
        <a href="{{ route('admin') }}#stany-magazynowe" data-admin-section class="rounded-xl border border-transparent px-3 py-2 hover:text-white hover:border-white/10 hover:bg-white/5 transition">Stany</a>
        <a href="{{ route('admin') }}#uzytkownicy" data-admin-section class="rounded-xl border border-transparent px-3 py-2 hover:text-white hover:border-white/10 hover:bg-white/5 transition">Użytkownicy</a>
        <a href="{{ route('admin') }}#zarzadzanie" data-admin-section class="rounded-xl border border-transparent px-3 py-2 hover:text-white hover:border-white/10 hover:bg-white/5 transition">Zarządzanie</a>
        <a href="{{ route('admin.moderation') }}" class="rounded-xl border border-transparent px-3 py-2 hover:text-white hover:border-white/10 hover:bg-white/5 transition" @if(request()->routeIs('admin.moderation')) aria-current="page" @endif>Moderacja komentarzy</a>
        @if(request()->routeIs('admin.moderation'))
            <div class="flex flex-col gap-2 pl-3 text-xs tracking-normal normal-case">
                <a href="{{ route('admin.moderation', array_merge(request()->only(['search', 'sort']), ['status' => 'pending'])) }}" class="rounded-xl px-3 py-2 hover:bg-white/5" @if($status === 'pending') aria-current="page" @endif>Komentarze oczekujące</a>
                <a href="{{ route('admin.moderation', array_merge(request()->only(['search', 'sort']), ['status' => 'rejected'])) }}" class="rounded-xl px-3 py-2 hover:bg-white/5" @if($status === 'rejected') aria-current="page" @endif>Komentarze usunięte</a>
                <a href="{{ route('admin.moderation', array_merge(request()->only(['search', 'sort']), ['status' => 'approved'])) }}" class="rounded-xl px-3 py-2 hover:bg-white/5" @if($status === 'approved') aria-current="page" @endif>Komentarze opublikowane</a>
            </div>
        @endif
        <hr class="border-white/10 my-2">
        <a href="{{ route('admin', ['action' => 'add-product']) }}" class="flex items-center gap-3 p-3 rounded-xl hover:bg-white/10 transition" @if(request()->routeIs('admin') && request('action') === 'add-product') aria-current="page" @endif>
            <i class="fa-solid fa-plus text-highlight-400"></i><span>Dodaj produkt</span>
        </a>
    </nav>
</aside>
