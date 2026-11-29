@extends('app')
@section('content')
<div class="mx-auto max-w-5xl space-y-6 px-4 py-8">
    <h1 class="text-2xl">Usunięte komentarze</h1>
    <p>Tu znajdziesz komentarze ukryte przez system lub administratora. Nie są widoczne publicznie.</p>
    <a href="{{ route('profil') }}" class="underline">Wróć do profilu</a>
    @forelse($reviews as $review)
        <article class="theme-panel rounded-xl p-5 space-y-2">
            <p><strong>{{ $review->product_name ?? 'Produkt usunięty' }}</strong> — {{ $review->rating }}/5</p>
            <p>{{ $review->comment ?: '(bez treści)' }}</p>
            <p>{{ $review->created_at }}</p>
        </article>
    @empty <p>Nie masz usuniętych komentarzy.</p> @endforelse
    {{ $reviews->links() }}
</div>
@endsection
