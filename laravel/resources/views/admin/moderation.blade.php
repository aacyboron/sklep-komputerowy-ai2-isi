@extends('app')
@section('content')
<div class="w-full px-2 lg:px-6 py-8 flex flex-col xl:flex-row gap-8">
<div class="flex-1 min-w-0 space-y-6">
    <div class="space-y-2">
        <p class="text-xs uppercase tracking-[0.3em] text-highlight-300/70">Panel administratora</p>
        <h1 class="text-3xl font-bruno">Moderacja komentarzy</h1>
        <p class="text-sm">{{ match ($status) { 'approved' => 'Komentarze opublikowane', 'rejected' => 'Komentarze usunięte', default => 'Komentarze oczekujące' } }}</p>
    </div>

    @if(session('status'))
        <div class="rounded-2xl border border-emerald-400/30 bg-emerald-500/10 px-5 py-4">{{ session('status') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-2xl border border-red-400/30 bg-red-500/10 px-5 py-4">{{ session('error') }}</div>
    @endif



    <form method="GET" action="{{ route('admin.moderation') }}" class="moderation-filters">
        <input type="hidden" name="status" value="{{ $status }}">
        <label class="moderation-filter-search">
            <span>Szukaj komentarza, produktu lub autora</span>
            <input class="moderation-field" name="search" type="search" maxlength="100" value="{{ $search }}" placeholder="Wpisz szukaną treść">
        </label>
        <label>
            <span>Sortuj</span>
            <select class="moderation-field" name="sort">
                <option value="newest" @selected($sort === 'newest')>Najnowsze</option>
                <option value="oldest" @selected($sort === 'oldest')>Najstarsze</option>
                <option value="comment" @selected($sort === 'comment')>Treść A–Z</option>
            </select>
        </label>
        <button class="moderation-action" type="submit">Zastosuj</button>
        <a class="moderation-action moderation-action-secondary" href="{{ route('admin.moderation', ['status' => $status]) }}">Wyczyść</a>
    </form>
    <p class="text-sm">Znaleziono komentarzy: {{ $reviews->total() }}</p>

    <div class="space-y-4">
        @forelse($reviews as $review)
            @php $analysis = json_decode($review->moderation_result ?? '', true); @endphp
            <article class="moderation-row">
                <details class="moderation-details">
                    <summary class="moderation-summary">
                        <span>
                            <span class="moderation-label">Komentarz</span>
                            <span class="moderation-comment">{{ $review->comment ?: '(bez treści)' }}</span>
                        </span>
                        <span class="moderation-score">
                            <span class="moderation-label">Toksyczność</span>
                            <span>{{ isset($analysis['score']) ? number_format((float) $analysis['score'], 2, ',', '') : (($analysis['reason'] ?? null) === 'no_features' ? 'Brak pewności' : 'Brak analizy') }}</span>
                        </span>
                        <span class="moderation-chevron" aria-hidden="true">⌄</span>
                    </summary>
                    <div class="moderation-extra space-y-3">
                        <p><strong>Produkt:</strong> {{ $review->product_name ?? 'Produkt usunięty' }}</p>
                        <p><strong>Autor:</strong> {{ $review->email ?? 'Użytkownik usunięty' }}</p>
                        <p><strong>Ocena produktu:</strong> {{ $review->rating }}/5</p>
                        <p><strong>Pełny komentarz:</strong> {{ $review->comment ?: '(bez treści)' }}</p>
                        @if($status === 'rejected')
                            <p>{{ $review->moderation_source === 'ai' ? 'Ukryte automatycznie przez model.' : 'Ukryte przez administratora.' }}</p>
                        @endif
                        @if(!empty($analysis['targeted_insult']))
                            <p><strong>Powód odrzucenia:</strong> wykryto bezpośrednią obelgę skierowaną do osoby.</p>
                        @endif
                        @if(isset($analysis['score']))
                            <p><strong>Wynik analizy:</strong> {{ round($analysis['score'] * 100, 1) }}% — {{ $analysis['toxic'] ? 'możliwa toksyczność' : 'nie wykryto toksyczności' }}.</p>
                            <p><strong>Wpływ słów:</strong> @forelse($analysis['words'] as $word) {{ $word['word'] }} ({{ $word['weight'] }}){{ $loop->last ? '' : ',' }} @empty brak znanych słów @endforelse</p>
                            <div><strong>Podobne przykłady:</strong>
                                <ul class="mt-2 list-inside list-disc">
                                    @forelse($analysis['precedents'] as $precedent)
                                        <li>{{ $precedent['text'] }} — {{ $precedent['toxic'] ? 'toksyczny' : 'nietoksyczny' }} ({{ $precedent['similarity'] }})</li>
                                    @empty
                                        <li>Nie znaleziono podobnych przykładów.</li>
                                    @endforelse
                                </ul>
                            </div>
                        @elseif(($analysis['reason'] ?? null) === 'no_features')
                            <p>Model nie rozpoznał słów w komentarzu i nie może go ocenić. Decyzję podejmuje administrator.</p>
                        @else
                            <p>Brak analizy. Możesz sprawdzić komentarz ponownie.</p>
                        @endif
                    </div>
                </details>
                <form method="POST" action="{{ route('admin.moderation.decide', $review->id) }}" class="moderation-actions">
                    @csrf
                    @if($status !== 'approved')
                        <button class="moderation-action" name="decision" value="approve">Zatwierdź</button>
                    @endif
                    @if($status !== 'rejected')
                        <button class="moderation-action moderation-action-secondary" name="decision" value="delete">Usuń</button>
                    @endif
                    <button class="moderation-action moderation-action-secondary" name="decision" value="reanalyze">Sprawdź ponownie</button>
                </form>
            </article>
        @empty
            <div class="moderation-row">Brak opinii w tej kategorii.</div>
        @endforelse
    </div>
    {{ $reviews->links() }}
    <section class="space-y-4">
        <div class="space-y-2">
            <h2 class="text-xl">Ostatnie decyzje</h2>
            <p class="text-sm">Ostatnie 30 decyzji administratorów. Kliknij wpis, aby zobaczyć szczegóły.</p>
        </div>
        @forelse($audits as $audit)
            <details class="moderation-row audit-row moderation-details">
                <summary class="audit-summary">
                    <span>
                        <span class="moderation-label">Komentarz</span>
                        <span class="moderation-comment">{{ $audit->comment_snapshot !== null && $audit->comment_snapshot !== '' ? $audit->comment_snapshot : '(brak zapisanej treści)' }}</span>
                    </span>
                    <span>
                        <span class="moderation-label">Decyzja</span>
                        <span class="audit-decision">{{ $audit->action === 'approve' ? 'Zatwierdzono' : ($audit->action === 'delete' ? 'Usunięto' : $audit->action) }}</span>
                    </span>
                    <span>
                        <span class="moderation-label">Data</span>
                        <span class="audit-date">{{ \Carbon\Carbon::parse($audit->created_at)->format('d.m.Y H:i') }}</span>
                    </span>
                    <span class="moderation-chevron" aria-hidden="true">⌄</span>
                </summary>
                <div class="moderation-extra space-y-3">
                    <p><strong>Treść w chwili decyzji:</strong> {{ $audit->comment_snapshot !== null && $audit->comment_snapshot !== '' ? $audit->comment_snapshot : 'Brak zapisanej treści.' }}</p>
                    <p><strong>Administrator:</strong> {{ $audit->admin_email ?? ('konto #' . $audit->admin_id) }}</p>
                    <p><strong>Identyfikator opinii:</strong> #{{ $audit->review_id }}</p>
                    @if($audit->current_review_id)
                        <p><strong>Produkt:</strong> {{ $audit->product_name ?? 'Niedostępny' }}</p>
                        <p><strong>Autor opinii:</strong> {{ $audit->author_email ?? 'Niedostępny' }}</p>
                        <p class="audit-note">Dane produktu i autora pochodzą z aktualnej opinii i mogły się zmienić.</p>
                    @else
                        <p class="audit-note">Opinia nie jest już dostępna, ale zapisana treść decyzji pozostaje w historii.</p>
                    @endif
                </div>
            </details>
        @empty
            <div class="moderation-row audit-row">Brak zapisanych decyzji.</div>
        @endforelse
    </section>
</div>
@include('admin.menu')
</div>
@endsection
