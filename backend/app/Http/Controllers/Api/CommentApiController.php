<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\ReviewComment;
use App\Services\CommentModeration;
use App\Services\CommentPenalty;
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
            'moderation_status' => $review->moderation_status,
            'created_at' => $review->created_at,
        ];
    }

    public function mine(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:pending,approved,rejected'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $query = DB::table('reviews')->where('user_id', $request->user()->id);
        if (!empty($data['status'])) $query->where('moderation_status', $data['status']);
        $reviews = $query->orderByDesc('id')->paginate($data['per_page'] ?? 12)->withQueryString();
        return response()->json($reviews->through(fn ($review) => $this->format($review)));
    }

    public function penalties(Request $request): JsonResponse
    {
        $query = DB::table('comment_penalties')->where('user_id', $request->user()->id);
        return response()->json(['data' => (clone $query)->orderByDesc('id')->get(), 'total' => (float) $query->sum('amount'), 'rates' => CommentPenalty::rates()]);
    }

    public function deleteMine(Request $request, int $comment): JsonResponse
    {
        DB::transaction(function () use ($request, $comment) {
            $review = DB::table('reviews')->where('id', $comment)->where('user_id', $request->user()->id)->lockForUpdate()->first();
            abort_unless($review, 404);
            DB::table('moderation_audits')->where('review_id', $comment)->update(['comment_snapshot' => null]);
            DB::table('reviews')->where('id', $comment)->delete();
        });
        return response()->json(null, 204);
    }

    public function index(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'sort' => ['nullable', 'in:newest,oldest,rating_high,rating_low'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $query = $this->comments($product)->where('moderation_status', 'approved');
        $search = trim($data['search'] ?? '');
        if ($search !== '') $query->whereRaw('LOWER(comment) LIKE ?', ['%' . mb_strtolower($search) . '%']);
        if (!empty($data['rating'])) $query->where('rating', $data['rating']);
        match ($data['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'rating_high' => $query->orderByDesc('rating')->orderByDesc('id'),
            'rating_low' => $query->orderBy('rating')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };
        $reviews = $query->paginate($data['per_page'] ?? 12)->withQueryString();
        return response()->json($reviews->through(fn ($review) => $this->format($review)));
    }

    public function show(Product $product, int $comment): JsonResponse
    {
        $review = $this->comments($product)->where('moderation_status', 'approved')->where('id', $comment)->first();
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
        $comment = ReviewComment::normalize($data['comment'] ?? null);
        $moderation = app(CommentModeration::class)->evaluate($comment);
        $id = DB::transaction(function () use ($product, $user, $data, $comment, $moderation) {
            $id = DB::table('reviews')->insertGetId(array_merge([
                'product_id' => $product->id, 'user_id' => $user->id,
                'rating' => $data['rating'], 'comment' => $comment, 'created_at' => now(),
            ], $moderation));
            app(CommentPenalty::class)->assess($this->comments($product)->where('id', $id)->first(), $moderation['moderation_result']);
            return $id;
        });
        $review = $this->comments($product)->where('id', $id)->first();
        return response()->json(['data' => $this->format($review), 'penalty' => DB::table('comment_penalties')->where('review_id', $id)->where('revision', $review->penalty_revision)->value('amount')], 201);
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
        DB::transaction(function () use ($product, $comment, $data, $user) {
            $locked = $this->comments($product)->where('id', $comment)->lockForUpdate()->first();
            if (!$locked) abort(404);
            if ((int) $locked->user_id !== (int) $user->id) abort(403);
            $changed = array_key_exists('comment', $data) && $data['comment'] !== ($locked->comment ?? '');
            $moderation = $changed ? app(CommentModeration::class)->evaluate($data['comment']) : [];
            $update = array_merge($data, $moderation);
            if ($changed) $update['penalty_revision'] = $locked->penalty_revision + 1;
            $this->comments($product)->where('id', $comment)->update($update);
            if ($changed) app(CommentPenalty::class)->assess($this->comments($product)->where('id', $comment)->first(), $moderation['moderation_result']);
        });
        $review = $this->comments($product)->where('id', $comment)->first();
        return response()->json(['data' => $this->format($review), 'penalty' => DB::table('comment_penalties')->where('review_id', $comment)->where('revision', $review->penalty_revision)->value('amount')]);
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
        DB::transaction(function () use ($user, $review, $product, $comment) {
            if ((bool) $user->is_Admin) {
                DB::table('moderation_audits')->insert([
                    'review_id' => $comment,
                    'admin_id' => $user->id,
                    'action' => 'delete',
                    'comment_snapshot' => $review->comment,
                    'created_at' => now(),
                ]);
            }
            if ((bool) $user->is_Admin) {
                $this->comments($product)->where('id', $comment)->update([
                    'moderation_status' => 'rejected', 'moderation_source' => 'admin',
                ]);
            } else {
                DB::table('moderation_audits')->where('review_id', $comment)->update(['comment_snapshot' => null]);
                $this->comments($product)->where('id', $comment)->delete();
            }
        });
        return response()->json(null, 204);
    }
}
