@extends('app')
@section('content')
<div class="mx-auto max-w-5xl space-y-6 px-4 py-8">
    <h1 class="text-2xl">Usunięte komentarze</h1>
    <p>Tu znajdziesz komentarze ukryte przez system lub administratora. Nie są widoczne publicznie.</p>
    <a href="{{ route('profil') }}" class="underline">Wróć do profilu</a>
    @if (session('success')) <p role="status">{{ session('success') }}</p> @endif
    @forelse($reviews as $review)
        <article class="theme-panel rounded-xl p-5 space-y-2">
            <p><strong>{{ $review->product_name ?? 'Produkt usunięty' }}</strong> — {{ $review->rating }}/5</p>
            <p>{{ $review->comment ?: '(bez treści)' }}</p>
            <p>{{ $review->created_at }}</p>
            <form method="POST" action="{{ route('profile.rejected-reviews.delete', $review->id) }}" onsubmit="return confirm('Trwale usunąć ten komentarz?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="underline">Usuń trwale</button>
            </form>
        </article>
    @empty <p>Nie masz usuniętych komentarzy.</p> @endforelse
    {{ $reviews->links() }}
</div>
@endsection
