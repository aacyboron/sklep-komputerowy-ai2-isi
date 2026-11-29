@extends('app')
@section('content')
<div class="mx-auto max-w-5xl space-y-6 px-4 py-8">
    <h1 class="text-2xl">Moderacja opinii</h1>
    <a href="{{ route('admin') }}" class="underline">Wróć do panelu administratora</a>
    @if(session('status')) <p>{{ session('status') }}</p> @endif
    @if(session('error')) <p>{{ session('error') }}</p> @endif
    <nav class="flex flex-wrap gap-4"><a class="underline" href="{{ route('admin.moderation') }}">Niepewne / oczekujące</a><a class="underline" href="{{ route('admin.moderation', ['status' => 'rejected']) }}">Usunięte przez system lub administratora</a><a class="underline" href="{{ route('admin.moderation', ['status' => 'approved']) }}">Opublikowane</a></nav>
    @forelse($reviews as $review)
        @php $analysis = json_decode($review->moderation_result ?? '', true); @endphp
        <article class="theme-panel rounded-xl p-5 space-y-3">
            <p><strong>{{ $review->product_name ?? 'Produkt usunięty' }}</strong> — {{ $review->email ?? 'Użytkownik usunięty' }}</p>
            <p>Ocena: {{ $review->rating }}/5</p>
            @if($status === 'rejected') <p>{{ $review->moderation_source === 'ai' ? 'Ukryte automatycznie przez model' : 'Ukryte przez administratora' }}</p> @endif
            <p>{{ $review->comment ?: '(bez treści)' }}</p>
            @if($analysis)
                <p>Wynik: {{ round($analysis['score'] * 100, 1) }}% — {{ $analysis['toxic'] ? 'możliwa toksyczność' : 'nie wykryto toksyczności' }}. Decyzję podejmuje administrator.</p>
                <p>Wpływ słów: @forelse($analysis['words'] as $word) {{ $word['word'] }} ({{ $word['weight'] }}){{ $loop->last ? '' : ',' }} @empty brak znanych słów @endforelse</p>
                <p>Podobne przykłady:</p>
                <ul>@forelse($analysis['precedents'] as $precedent)<li>{{ $precedent['text'] }} — {{ $precedent['toxic'] ? 'toksyczny' : 'nietoksyczny' }} ({{ $precedent['similarity'] }})</li>@empty<li>Nie znaleziono podobnych przykładów.</li>@endforelse</ul>
            @else
                <p>Brak analizy. Komentarz pozostaje w kolejce.</p>
            @endif
            <form method="POST" action="{{ route('admin.moderation.decide', $review->id) }}" class="flex flex-wrap gap-2">
                @csrf
                @if($status !== 'approved') <button class="rounded-lg bg-brand-900 px-4 py-2 text-white" name="decision" value="approve">Oznacz jako nietoksyczny i opublikuj</button> @endif
                @if($status !== 'rejected') <button class="rounded-lg bg-brand-900 px-4 py-2 text-white" name="decision" value="delete">Usuń</button> @endif
                <button class="rounded-lg bg-brand-900 px-4 py-2 text-white" name="decision" value="reanalyze">Sprawdź ponownie</button>
            </form>
        </article>
    @empty <p>Brak opinii w tej kategorii.</p> @endforelse
    {{ $reviews->links() }}
    <h2 class="text-xl">Jakość modelu na próbce testowej</h2>
    @if($metrics)
        <p>Accuracy: {{ round($metrics['accuracy'] * 100, 1) }}% ({{ $metrics['correct'] }}/{{ $metrics['total'] }} poprawnych klasyfikacji, próg {{ $metrics['classification_threshold'] }}).</p>
        <p>Korelacja Pearsona między oceną modelu a etykietą: {{ $metrics['pearson_label_score'] === null ? 'nie można obliczyć' : round($metrics['pearson_label_score'], 3) }}.</p>
        <p>{{ $metrics['limitation'] }} To ocena klasyfikatora; decyzje automatyczne mają osobne progi 0,3 i 0,8.</p>
    @else <p>Uruchom usługę Python, aby zobaczyć wyniki.</p> @endif
    <h2 class="text-xl">Fałszywe alarmy w próbie demonstracyjnej</h2>
    @if($fairness)
        <p>Próg automatycznego odrzucenia: {{ $fairness['threshold'] ?? 0.8 }}. {{ $fairness['mitigation'] }} {{ $fairness['limitation'] }}</p>
        @foreach($fairness['groups'] as $group)
            <p>{{ $group['group'] }}: przed maskowaniem {{ $group['false_positives_before'] }}/{{ $group['negative_count'] }} ({{ round($group['fpr_before'] * 100, 1) }}%), po maskowaniu {{ $group['false_positives'] }}/{{ $group['negative_count'] }} ({{ round($group['fpr'] * 100, 1) }}%).</p>
        @endforeach
    @else <p>Uruchom usługę Python, aby zobaczyć wyniki.</p> @endif
    <h2 class="text-xl">Ostatnie decyzje</h2>
    @forelse($audits as $audit)
        <p>Administrator #{{ $audit->admin_id }}, opinia #{{ $audit->review_id }}: {{ $audit->action === 'approve' ? 'zatwierdzono' : 'usunięto' }}, {{ $audit->created_at }}</p>
    @empty <p>Brak zapisanych decyzji.</p> @endforelse
</div>
@endsection
