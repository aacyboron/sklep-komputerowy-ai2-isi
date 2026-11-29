@extends('app')

@section('content')
@php
    $panelCardClass = 'product-detail-panel relative overflow-hidden rounded-[2rem] border';
    $buttonClass = 'w-60 py-3 bg-linear-to-r from-brand-secondary-600 to-brand-600 hover:from-brand-secondary-500 hover:to-brand-500 text-white font-bold rounded-full transition';
@endphp

@if (!$product)
    <section class="product-detail-page mx-auto flex w-full max-w-6xl flex-col gap-6  max-md:text-[14px]">
        <article class="{{ $panelCardClass }} p-6 text-center md:p-8">
            <h1 class="text-2xl md:text-[2rem]">Nie znaleziono produktu</h1>
            <p class="mt-4 text-white/80">Wybrany produkt jest niedostępny lub nie istnieje.</p>
        </article>
    </section>
@else
    <section
        class="product-detail-page mx-auto flex w-full max-w-6xl flex-col gap-6  max-md:text-[14px]"
    >
        @if (session('success'))
            <div class="rounded-[1.8rem] border border-emerald-400/40 bg-emerald-500/10 px-5 py-4 text-sm text-emerald-100" data-page-flash-success>
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="rounded-[1.8rem] border border-rose-400/40 bg-rose-500/10 px-5 py-4 text-sm text-rose-100" data-page-flash-error>
                {{ session('error') }}
            </div>
        @endif

        <div class="hidden rounded-[1.8rem] px-5 py-4 text-sm" data-observed-notice></div>

        <div class="px-4 md:px-6">
            <h1 class="mx-auto max-w-4xl text-center text-2xl leading-tight md:text-[2rem]">
                {{ $product->name }}
            </h1>
        </div>

        <section class="grid gap-6 xl:grid-cols-[1.35fr_0.8fr] xl:items-stretch">
            <article class="{{ $panelCardClass }} flex p-6 md:p-10 xl:min-h-[34rem]">
                <div class="mx-auto flex w-full items-center justify-center rounded-[1.75rem] border border-white/8 bg-white p-6 shadow-[inset_0_0_0_1px_rgba(255,255,255,0.1)]">
                    @if ($imagePath)
                        <img
                            src="{{ $imagePath }}"
                            alt="{{ $product->name }}"
                            class="block h-auto max-h-[26rem] w-auto max-w-full object-contain"
                        >
                    @else
                        <div class="text-center text-white/60">Brak zdjęcia</div>
                    @endif
                </div>
            </article>

            <aside class="flex flex-col gap-6 xl:h-full">
                <div class="{{ $panelCardClass }} p-6 md:p-7 xl:flex-1">
                    <h2 class="mb-5 text-center text-[1.55rem] ">Szczegóły</h2>
                    <dl class="grid gap-3">
                        @forelse ($topSpecs as $spec)
                            <div class="flex items-center justify-between gap-4">
                                <dt class="text-[0.96rem] ">{{ $spec['label'] }}:</dt>
                                <dd class="text-right text-base ">{{ $spec['value'] }}</dd>
                            </div>
                        @empty
                            <div class="text-center text-white/70">Brak dodatkowych danych.</div>
                        @endforelse
                    </dl>
                </div>

                <div class="{{ $panelCardClass }} flex flex-col gap-4 p-5 md:p-6 xl:flex-1">
                    <div class="flex flex-col items-center justify-center gap-3 px-2 py-1 text-center">
                        <p class="text-[0.8rem] uppercase tracking-[0.18em] text-white/65">
                            {{ $hasPromotion ? 'Cena promocyjna' : 'Cena' }}
                        </p>
                        <div class="flex w-full flex-col items-center gap-[0.7rem]">
                            <p class="max-w-full whitespace-nowrap text-center text-[clamp(1.95rem,3.35vw,3.15rem)] font-semibold leading-[1.05]">
                                {{ number_format($currentPrice, 2, '.', ' ') }} zł
                            </p>
                            @if ($hasPromotion)
                                <div class="flex flex-wrap items-center justify-center gap-2">
                                    <p class="inline-flex min-h-[2.15rem] items-center justify-center whitespace-nowrap rounded-full border border-white/12 bg-[rgba(7,13,32,0.22)] px-[0.85rem] py-[0.3rem] text-[0.9rem] leading-none text-[rgba(232,238,255,0.64)] line-through decoration-[1.5px] decoration-[rgba(255,255,255,0.5)]">
                                        {{ number_format($originalPrice, 2, '.', ' ') }} zł
                                    </p>
                                    <span class="inline-flex items-center justify-center rounded-full bg-red-600/90 px-3 py-1 text-sm font-bold text-white shadow-[0_0_15px_rgba(220,38,38,0.5)]">
                                        -{{ $discountPercent }}%
                                    </span>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-3">
                        <form action="{{ route('cart.add') }}" method="POST" id="add-to-cart-form" class="flex-1">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                            <input type="hidden" name="quantity" value="1">

                            <button type="submit" class="{{ $buttonClass }} profile-direct-cart-btn relative z-10 w-full shrink-0 py-3 text-base">
                                Do koszyka
                            </button>
                        </form>


                    </div>
                </div>
            </aside>
        </section>

        <article class="{{ $panelCardClass }} hidden p-6 md:p-8">
            <h2 class="mb-4 text-center text-xl  md:text-[2rem]">{{ $product->name }}</h2>
            <p class="mx-auto max-w-4xl text-sm leading-7 text-white/90 md:text-base">
                {{ $description }}
            </p>

            <div class="mt-6 flex justify-center">
                <button type="button" class="{{ $buttonClass }} min-w-[13rem]">Rozwiń</button>
            </div>
        </article>

        @if ($specs->isNotEmpty())
            <article id="specyfikacja" class="{{ $panelCardClass }} p-6 md:p-8">
                <h2 class="mb-6 text-2xl  md:pl-6 md:text-[2.15rem]">Specyfikacja</h2>

                <div class="mx-auto flex max-w-5xl flex-col gap-0" data-spec-list>
                    @foreach ($specs as $index => $spec)
                        <div class="flex items-center justify-between gap-6 border-b border-white/8 py-[0.55rem] {{ $index >= 5 ? 'hidden' : 'flex' }}" @if ($index >= 5) data-spec-extra @endif>
                            <span class="text-[0.96rem] ">{{ $spec['label'] }}</span>
                            <span class="text-right text-base ">{{ $spec['value'] }}</span>
                        </div>
                    @endforeach
                </div>

                @if ($specs->count() > 5)
                    <div class="mt-8 flex justify-center">
                        <button type="button" class="{{ $buttonClass }} min-w-[13rem]" data-spec-toggle>Rozwiń</button>
                    </div>
                @endif
            </article>
        @endif

        <article class="{{ $panelCardClass }} p-6 md:p-8">
            <h2 class="mb-6 text-2xl  md:pl-6 md:text-[2.15rem]">Opinie</h2>

            <div class="grid items-center gap-8 md:grid-cols-[0.8fr_1.2fr]">
                <div class="flex justify-center text-6xl md:text-[5.5rem]">
                    {{ number_format($rating, 2) }}
                </div>

                <div class="flex justify-center">
                    <div class="mx-auto aspect-square w-[15rem] max-w-full">
                        <svg viewBox="0 0 100 100" aria-hidden="true" focusable="false" class="block h-full w-full overflow-visible">
                            <defs>
                                <polygon id="star-arm-shape" points="50,50 38,33 50,6 62,33" />
                            </defs>
                            @foreach ($ratingColorSegments as $segmentFill)
                                @php
                                    $segmentStyle = '--arm-fill:' . number_format($segmentFill, 2, '.', '') . ';';
                                @endphp
                                <use
                                    href="#star-arm-shape"
                                    class="segmented-star__arm"
                                    style="{{ $segmentStyle }}"
                                    transform="rotate({{ $loop->index * 72 }} 50 50)"
                                />
                            @endforeach
                        </svg>
                    </div>
                </div>
            </div>
        </article>

        <form method="GET" action="{{ route('products.show', $product->id) }}#opinie" class="moderation-filters">
            <label class="moderation-filter-search">
                <span>Szukaj w opiniach</span>
                <input class="moderation-field" type="search" name="review_search" maxlength="100" value="{{ $reviewFilters['review_search'] ?? '' }}" placeholder="Treść opinii">
            </label>
            <label>
                <span>Ocena</span>
                <select class="moderation-field" name="review_rating">
                    <option value="">Wszystkie</option>
                    @for($stars = 1; $stars <= 5; $stars++)
                        <option value="{{ $stars }}" @selected((int) ($reviewFilters['review_rating'] ?? 0) === $stars)>{{ $stars }}/5</option>
                    @endfor
                </select>
            </label>
            <label>
                <span>Sortuj</span>
                <select class="moderation-field" name="review_sort">
                    <option value="newest" @selected(($reviewFilters['review_sort'] ?? 'newest') === 'newest')>Najnowsze</option>
                    <option value="oldest" @selected(($reviewFilters['review_sort'] ?? '') === 'oldest')>Najstarsze</option>
                    <option value="rating_high" @selected(($reviewFilters['review_sort'] ?? '') === 'rating_high')>Najwyższa ocena</option>
                    <option value="rating_low" @selected(($reviewFilters['review_sort'] ?? '') === 'rating_low')>Najniższa ocena</option>
                </select>
            </label>
            <button class="moderation-action" type="submit">Zastosuj</button>
            <a class="moderation-action moderation-action-secondary" href="{{ route('products.show', $product->id) }}#opinie">Wyczyść</a>
        </form>

        <article id="opinie" class="{{ $panelCardClass }} p-4 md:p-5 space-y-4">
            @forelse ($reviews as $review)
                <div class="rounded-xl border border-white/25 p-4 space-y-3">
                    <div class="flex flex-wrap justify-between gap-2">
                        <p>{{ $review['author'] }}</p>
                        <span class="review-stars" aria-label="Ocena {{ $review['stars'] }} na 5"><span class="review-stars-filled" aria-hidden="true">{{ str_repeat('★', $review['stars']) }}</span><span class="review-stars-empty" aria-hidden="true">{{ str_repeat('☆', 5 - $review['stars']) }}</span></span>
                    </div>
                    <p>{{ $review['content'] }}</p>
                    @if ($review['status'] === 'pending')
                        <p class="review-pending">Opinia oczekuje na decyzję administratora i jest widoczna tylko dla Ciebie.</p>
                    @endif
                    @if ($review['own'])
                        <div class="flex flex-wrap gap-3">
                            <a href="{{ route('products.show', ['id' => $product->id, 'edit_review' => $review['id']]) }}#formularz-opinii" class="underline" aria-label="Edytuj opinię"><i class="fa-regular fa-pen-to-square" aria-hidden="true"></i> Edytuj</a>
                            <form method="POST" action="{{ route('products.reviews.delete', ['id' => $product->id, 'review' => $review['id']]) }}" onsubmit="return confirm('Usunąć tę opinię?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="underline" aria-label="Usuń opinię"><i class="fa-regular fa-trash-can" aria-hidden="true"></i> Usuń</button>
                            </form>
                        </div>
                    @endif
                </div>
            @empty
                <div class="text-center text-white/75">Brak opinii pasujących do wybranych kryteriów.</div>
            @endforelse
        </article>
        {{ $reviews->links() }}

        <article id="formularz-opinii" class="{{ $panelCardClass }} p-4 md:p-5">
            @if (auth()->check())
                <p class="mb-3 text-lg text-white/90">{{ $editingReview ? 'Edytuj opinię' : 'Dodaj opinię' }}</p>

                @if ($errors->any())
                    <div class="mb-4 rounded-xl border border-red-400/30 bg-red-500/15 px-4 py-3 text-sm text-red-200">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form class="grid gap-4" action="{{ $editingReview ? route('products.reviews.update', ['id' => $product->id, 'review' => $editingReview->id]) : route('products.reviews.store', $product->id) }}" method="POST" data-review-form>
                    @csrf
                    @if ($editingReview) @method('PATCH') @endif
                    <textarea
                        name="comment"
                        rows="6"
                        maxlength="{{ \App\Support\ReviewComment::MAX_LENGTH }}"
                        placeholder="Treść opinii..."
                        class="w-full rounded-xl border border-white/25 bg-white/4 px-4 py-3 text-white placeholder:text-white/45 focus:outline-none"
                    >{{ old('comment', $editingReview->comment ?? '') }}</textarea>

                    <input type="hidden" name="rating" value="{{ old('rating', $editingReview->rating ?? '') }}" data-rating-input>

                    <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                        <div class="flex items-center gap-2" data-rating-stars>
                            @for ($i = 0; $i < 5; $i++)
                                @php($ratingValue = $i + 1)
                                <button
                                    type="button"
                                    class="text-4xl leading-none text-white/45 transition hover:scale-105"
                                    data-rating-star
                                    data-value="{{ $ratingValue }}"
                                    aria-label="Oceń na {{ $ratingValue }} {{ $ratingValue === 1 ? 'gwiazdkę' : ($ratingValue < 5 ? 'gwiazdki' : 'gwiazdek') }}"
                                >&#9734;</button>
                            @endfor
                        </div>

                        <button type="submit" class="{{ $buttonClass }} min-w-[11rem] self-end opacity-30" data-review-submit disabled>
                            {{ $editingReview ? 'Zapisz zmiany' : 'Dodaj opinię' }}
                        </button>
                    </div>
                </form>
            @else
                <div class="py-4 text-center text-white/85">
                    <a href="{{ route('log_in') }}" class="text-white underline decoration-white/60 underline-offset-4 hover:text-[#cfd8ff]">Zaloguj się</a>
                    aby zostawić ocenę.
                </div>
            @endif
        </article>
    </section>
@endif


<div id="cartModal" style="display: none !important;" class="fixed inset-0 z-50 items-center justify-center bg-black/60 backdrop-blur-sm">
    <div class="relative mx-4 w-full max-w-4xl rounded-2xl border border-gray-700 bg-[#1a202c] p-6 text-white">
        <div class="mb-6 flex items-center gap-3 font-bruno text-emerald-400">
            <span class="relative flex h-3 w-3">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex h-3 w-3 rounded-full bg-emerald-500"></span>
            </span>
            Pomyślnie dodano produkt do koszyka!
        </div>

        <div class="mb-8 flex gap-4">
            <button onclick="closeModal()" class="rounded-xl bg-gray-700 px-6 py-2 text-xs font-bold uppercase transition hover:bg-gray-600">
                Kontynuuj zakupy
            </button>
            <a href="/koszyk" class="rounded-xl bg-brand-600 px-6 py-2 text-center text-xs font-bold uppercase transition hover:bg-brand-500">
                Przejdź do koszyka
            </a>
        </div>

        <hr class="mb-6 border-white/10">

        <div>
            <h4 class="mb-4 text-sm uppercase tracking-wider text-brand-300">
                Polecamy również:
            </h4>

            <div id="modal-recommendations" class="grid grid-cols-2 gap-4 md:grid-cols-4"></div>
        </div>

        <button onclick="closeModal()" class="absolute right-4 top-4 text-xl text-gray-400 hover:text-white">✕</button>
    </div>
</div>

<script>
function closeModal() {
    const modal = document.getElementById('cartModal');
    if (modal) {
        modal.style.setProperty('display', 'none', 'important');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const cartModal = document.getElementById('cartModal');

    if (cartModal) {
        cartModal.addEventListener('click', function (event) {
            if (event.target === this) {
                closeModal();
            }
        });
    }

    document.querySelectorAll('.profile-direct-cart-btn').forEach((button) => {
        button.addEventListener('click', function (event) {
            event.preventDefault();

            const form = this.closest('form');
            if (!form) {
                return;
            }

            const formData = new FormData(form);
            const token = form.querySelector('input[name="_token"]')?.value || document.querySelector('input[name="_token"]')?.value;

            fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body: formData,
            })
                .then((response) => response.json())
                .then((data) => {
                    if (!data.success) {
                        return;
                    }

                    const modal = document.getElementById('cartModal');
                    const recContainer = document.getElementById('modal-recommendations');

                    if (recContainer && data.recommended) {
                        recContainer.innerHTML = '';

                        data.recommended.forEach((item) => {
                            const basePrice = parseFloat(item.base_price);
                            const promoPrice = item.promo_price ? parseFloat(item.promo_price) : null;
                            const hasDiscount = promoPrice && basePrice > 0;
                            const discountPercent = hasDiscount ? Math.round(((basePrice - promoPrice) / basePrice) * 100) : 0;

                            const cardHtml = `
                                <div class="group relative flex h-full flex-col justify-between rounded-xl border border-white/5 bg-black/40 p-3 transition duration-300 hover:border-brand-500/40">
                                    <div>
                                        <div class="relative mb-2 flex aspect-square w-full items-center justify-center overflow-hidden rounded-lg bg-white/5">
                                            <img src="/images/${item.image_url}" alt="${item.name}" class="h-4/5 w-4/5 object-contain transition duration-300 group-hover:scale-105">
                                            ${hasDiscount ? `<span class="absolute right-1 top-1 animate-pulse rounded-md bg-red-600 px-1.5 py-0.5 text-[9px] font-bold text-white">-${discountPercent}%</span>` : ''}
                                        </div>

                                        <h5 class="line-clamp-2 h-8 text-xs font-bold uppercase tracking-tighter text-white/80 transition group-hover:text-brand-400">
                                            <a href="/produkt/${item.id}">${item.name}</a>
                                        </h5>
                                    </div>

                                    <div class="mt-2">
                                        <div class="mb-2 text-xs">
                                            ${hasDiscount ? `
                                                <span class="font-black text-green-400">${promoPrice.toFixed(2).replace('.', ',')} zł</span>
                                                <span class="block text-[10px] text-gray-500 line-through">${basePrice.toFixed(2).replace('.', ',')} zł</span>
                                            ` : `
                                                <span class="font-black text-white">${basePrice.toFixed(2).replace('.', ',')} zł</span>
                                            `}
                                        </div>

                                        <a href="/produkt/${item.id}" class="block w-full rounded-lg border border-brand-500/30 bg-brand-900/40 py-1.5 text-center text-[10px] font-bold text-brand-300 transition duration-200 hover:border-brand-500 hover:bg-brand-600 hover:text-white">
                                            Zobacz produkt
                                        </a>
                                    </div>
                                </div>
                            `;

                            recContainer.insertAdjacentHTML('beforeend', cardHtml);
                        });
                    }

                    if (modal) {
                        modal.style.setProperty('display', 'flex', 'important');
                    }
                })
                .catch((error) => console.error('Błąd:', error));
        });
    });
});


</script>
@endsection
