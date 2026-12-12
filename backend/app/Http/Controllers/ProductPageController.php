<?php

namespace App\Http\Controllers;

use App\Models\Attribute;
use App\Models\Product;
use App\Support\ReviewComment;
use App\Services\CommentModeration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductPageController extends Controller
{
    public function show(Request $request, ?int $id = null): View
    {
        $product = null;
        $specs = collect();
        $reviews = collect();
        $editingReview = null;
        $topSpecs = [];
        $rating = 0.0;
        $ratingColorSegments = array_fill(0, 5, 0);
        $reviewFilters = $request->validate([
            'review_search' => ['nullable', 'string', 'max:100'],
            'review_rating' => ['nullable', 'integer', 'between:1,5'],
            'review_sort' => ['nullable', 'in:newest,oldest,rating_high,rating_low'],
        ]);

        if ($id !== null) {
            $product = Product::query()
                ->with(['brand', 'category'])
                ->find($id);
        }

        if ($product) {
            $attributeTable = (new Attribute())->getTable();
            $attributeColumn = Product::attributeCategoryPivotColumn();

            $specs = DB::table('product_attributes as pa')
                ->join($attributeTable . ' as ac', 'ac.id', '=', 'pa.' . $attributeColumn)
                ->leftJoin('attribute_values as av', 'av.id', '=', 'pa.attribute_value_id')
                ->where('pa.product_id', $product->id)
                ->orderBy('ac.name')
                ->get([
                    'ac.name as key',
                    'av.value as value',
                ])
                ->filter(fn ($spec) => filled($spec->value))
                ->map(function ($spec) {
                    $attribute = new Attribute();
                    $attribute->name = $spec->key;

                    return [
                        'label' => $attribute->display_name,
                        'value' => $attribute->formatValue($spec->value),
                    ];
                })
                ->values();

            $reviewQuery = DB::table('reviews as r')
                ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
                ->where('r.product_id', $product->id);
            if ($request->user()) {
                $reviewQuery->where(function ($query) use ($request) {
                    $query->where('r.moderation_status', 'approved')
                        ->orWhere(function ($own) use ($request) {
                            $own->where('r.user_id', $request->user()->id)
                                ->where('r.moderation_status', 'pending');
                        });
                });
            } else {
                $reviewQuery->where('r.moderation_status', 'approved');
            }
            $reviewSearch = trim($reviewFilters['review_search'] ?? '');
            if ($reviewSearch !== '') {
                $reviewQuery->whereRaw('LOWER(r.comment) LIKE ?', ['%' . mb_strtolower($reviewSearch) . '%']);
            }
            if (!empty($reviewFilters['review_rating'])) {
                $reviewQuery->where('r.rating', $reviewFilters['review_rating']);
            }
            match ($reviewFilters['review_sort'] ?? 'newest') {
                'oldest' => $reviewQuery->orderBy('r.created_at')->orderBy('r.id'),
                'rating_high' => $reviewQuery->orderByDesc('r.rating')->orderByDesc('r.id'),
                'rating_low' => $reviewQuery->orderBy('r.rating')->orderByDesc('r.id'),
                default => $reviewQuery->orderByDesc('r.created_at')->orderByDesc('r.id'),
            };
            $reviews = $reviewQuery->paginate(8, ['r.id', 'r.user_id', 'r.moderation_status', 'r.rating as stars',
                    'r.comment as content', 'u.first_name', 'u.last_name'], 'opinie')
                ->withQueryString()->fragment('opinie')
                ->through(function ($review) use ($request) {
                    $author = trim(collect([$review->first_name, $review->last_name])->filter()->implode(' '));
                    return [
                        'id' => (int) $review->id,
                        'author' => $author !== '' ? $author : 'Użytkownik',
                        'content' => $review->content ?? '',
                        'stars' => (int) $review->stars,
                        'status' => $review->moderation_status,
                        'own' => $request->user() && (int) $request->user()->id === (int) $review->user_id,
                    ];
                });

            $rating = round((float) DB::table('reviews')->where('product_id', $product->id)
                ->where('moderation_status', 'approved')->avg('rating'), 2);
            $ratingColorSegments = $this->buildRatingSegments($rating);

            $topSpecs = array_values(array_filter([
                ['label' => 'Marka', 'value' => $product->brand->name ?? null],
                ['label' => 'Kategoria', 'value' => $product->category->name ?? null],
                [
                    'label' => 'Stan magazynowy',
                    'value' => isset($product->stock_quantity)
                        ? ((int) $product->stock_quantity === 0 ? 'Brak produktów w magazynie' : $product->stock_quantity)
                        : null,
                ],
                [
                    'label' => 'Pobór mocy',
                    'value' => filled($product->power_draw_w) && (int) $product->power_draw_w !== 0
                        ? $product->power_draw_w . ' W'
                        : null,
                ],
            ], fn ($spec) => filled($spec['value'])));

            if (empty($topSpecs) && $specs->isNotEmpty()) {
                $topSpecs = $specs->take(4)->all();
            }

            $editId = $request->integer('edit_review');
            if ($request->user() && $editId > 0) {
                $editingReview = DB::table('reviews')
                    ->where('product_id', $product->id)
                    ->where('user_id', $request->user()->id)
                    ->whereIn('moderation_status', ['approved', 'pending'])
                    ->where('id', $editId)
                    ->first(['id', 'rating', 'comment']);
            }

        }

        $currentPrice = $product && $product->promo_price !== null && (float) $product->promo_price < (float) $product->base_price
            ? (float) $product->promo_price
            : ($product ? (float) $product->base_price : null);

        $originalPrice = $product ? (float) $product->base_price : null;
        $hasPromotion = $product && $product->promo_price !== null && (float) $product->promo_price < (float) $product->base_price;
        $discountPercent = $hasPromotion && $originalPrice > 0
            ? (int) round((($originalPrice - $currentPrice) / $originalPrice) * 100)
            : 0;
        $imagePath = $product && filled($product->image_url)
            ? asset('images/' . ltrim($product->image_url, '/'))
            : null;

        return view('produkt', [
            'product' => $product,
            'specs' => $specs,
            'reviews' => $reviews,
            'reviewFilters' => $reviewFilters,
            'editingReview' => $editingReview,
            'topSpecs' => $topSpecs,
            'rating' => $rating,
            'ratingColorSegments' => $ratingColorSegments,
            'currentPrice' => $currentPrice,
            'originalPrice' => $originalPrice,
            'hasPromotion' => $hasPromotion,
            'discountPercent' => $discountPercent,
            'imagePath' => $imagePath,
            'description' => null,
        ]);
    }

    public function storeReview(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);
        $data = $this->validatedReview($request);
        $comment = ReviewComment::normalize($data['comment'] ?? null);
        $moderation = app(CommentModeration::class);
        $result = $moderation->evaluate($comment);
        DB::table('reviews')->insert(array_merge([
            'product_id' => $product->id,
            'user_id' => $request->user()->id,
            'rating' => $data['rating'],
            'comment' => $comment,
            'created_at' => now(),
        ], $result));
        $flash = $result['moderation_status'] === 'rejected' ? 'error' : 'success';
        return redirect()->route('products.show', $product->id)->with($flash, $moderation->message($result['moderation_status']));
    }

    public function updateReview(Request $request, int $id, int $review): RedirectResponse
    {
        $product = Product::findOrFail($id);
        $query = DB::table('reviews')->where('id', $review)->where('product_id', $product->id);
        $item = (clone $query)->first();
        abort_unless($item, 404);
        abort_unless((int) $item->user_id === (int) $request->user()->id, 403);
        $data = $this->validatedReview($request);
        $comment = ReviewComment::normalize($data['comment'] ?? null);
        $moderation = app(CommentModeration::class);
        $result = $moderation->evaluate($comment);
        $query->update(array_merge(['rating' => $data['rating'], 'comment' => $comment], $result));
        $flash = $result['moderation_status'] === 'rejected' ? 'error' : 'success';
        return redirect()->route('products.show', $product->id)->with($flash, $moderation->message($result['moderation_status']));
    }

    public function deleteReview(Request $request, int $id, int $review): RedirectResponse
    {
        $product = Product::findOrFail($id);
        $query = DB::table('reviews')->where('id', $review)->where('product_id', $product->id);
        $item = (clone $query)->first();
        abort_unless($item, 404);
        abort_unless((int) $item->user_id === (int) $request->user()->id, 403);
        $query->delete();
        return redirect()->route('products.show', $product->id)->with('success', 'Opinia została usunięta.');
    }

    public function rejectedReviews(Request $request): View
    {
        $reviews = DB::table('reviews as r')->leftJoin('products as p', 'p.id', '=', 'r.product_id')
            ->where('r.user_id', $request->user()->id)->where('r.moderation_status', 'rejected')
            ->orderByDesc('r.id')->select('r.id', 'r.comment', 'r.rating', 'r.created_at', 'p.name as product_name')
            ->paginate(15);
        return view('profile.rejected-reviews', compact('reviews'));
    }

    public function deleteRejectedReview(Request $request, int $review): RedirectResponse
    {
        DB::transaction(function () use ($request, $review) {
            $query = DB::table('reviews')->where('id', $review)
                ->where('user_id', $request->user()->id)->where('moderation_status', 'rejected');
            abort_unless((clone $query)->lockForUpdate()->exists(), 404);
            DB::table('moderation_audits')->where('review_id', $review)->update(['comment_snapshot' => null]);
            $query->delete();
        });

        return redirect()->route('profile.rejected-reviews')->with('success', 'Komentarz został trwale usunięty.');
    }

    private function validatedReview(Request $request): array
    {
        return $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:' . ReviewComment::MAX_LENGTH],
        ], [
            'rating.required' => 'Wybierz ocenę.',
            'rating.between' => 'Ocena musi być w zakresie od 1 do 5.',
            'comment.max' => 'Opinia może mieć maksymalnie ' . ReviewComment::MAX_LENGTH . ' znaków.',
        ]);
    }

    private function buildRatingSegments(float $rating): array
    {
        $segments = [];

        for ($segment = 0; $segment < 5; $segment++) {
            $segmentFill = max(0, min(1, $rating - $segment));
            $segments[] = $segmentFill >= 1
                ? 1
                : ($segmentFill <= 0 ? 0 : round(floor($segmentFill * 10) / 10, 1));
        }

        return $segments;
    }

}
