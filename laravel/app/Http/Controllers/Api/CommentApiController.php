<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\ReviewComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommentApiController extends Controller
{
    private function comments(Product $product)
    {
        return DB::table('reviews')->where('product_id', $product->id);
    }

    private function format(object $review): array
    {
        return [
            'id' => (int) $review->id,
            'product_id' => (int) $review->product_id,
            'user_id' => (int) $review->user_id,
            'rating' => (int) $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at,
        ];
    }

    public function index(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $reviews = $this->comments($product)->orderByDesc('id')->paginate($data['per_page'] ?? 12)->withQueryString();
        return response()->json($reviews->through(fn ($review) => $this->format($review)));
    }

    public function show(Product $product, int $comment): JsonResponse
    {
        $review = $this->comments($product)->where('id', $comment)->first();
        if (!$review) return response()->json(['message' => 'Nie znaleziono komentarza.'], 404);
        return response()->json(['data' => $this->format($review)]);
    }

    public function store(Request $request, Product $product): JsonResponse
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Zaloguj się.'], 401);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:' . ReviewComment::MAX_LENGTH],
        ]);
        if ($this->comments($product)->where('user_id', $user->id)->exists()) {
            return response()->json(['message' => 'Masz już opinię o tym produkcie. Możesz ją edytować.'], 409);
        }
        $id = DB::table('reviews')->insertGetId([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'rating' => $data['rating'],
            'comment' => ReviewComment::normalize($data['comment'] ?? null),
            'created_at' => now(),
        ]);
        return response()->json(['data' => $this->format($this->comments($product)->where('id', $id)->first())], 201);
    }

    public function update(Request $request, Product $product, int $comment): JsonResponse
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Zaloguj się.'], 401);
        $review = $this->comments($product)->where('id', $comment)->first();
        if (!$review) return response()->json(['message' => 'Nie znaleziono komentarza.'], 404);
        if ((int) $review->user_id !== (int) $user->id) return response()->json(['message' => 'Możesz edytować tylko własną opinię.'], 403);
        $data = $request->validate([
            'rating' => ['sometimes', 'required', 'integer', 'between:1,5'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:' . ReviewComment::MAX_LENGTH],
        ]);
        if (!$data) return response()->json(['message' => 'Podaj ocenę lub treść komentarza.'], 422);
        if (array_key_exists('comment', $data)) $data['comment'] = ReviewComment::normalize($data['comment']);
        $this->comments($product)->where('id', $comment)->update($data);
        return response()->json(['data' => $this->format($this->comments($product)->where('id', $comment)->first())]);
    }

    public function destroy(Request $request, Product $product, int $comment): JsonResponse
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Zaloguj się.'], 401);
        $review = $this->comments($product)->where('id', $comment)->first();
        if (!$review) return response()->json(['message' => 'Nie znaleziono komentarza.'], 404);
        if ((int) $review->user_id !== (int) $user->id && !(bool) $user->is_Admin) {
            return response()->json(['message' => 'Nie masz prawa usunąć tej opinii.'], 403);
        }
        $this->comments($product)->where('id', $comment)->delete();
        return response()->json(null, 204);
    }
}
