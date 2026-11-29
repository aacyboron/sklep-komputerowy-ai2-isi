<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CommentModeration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ModerationApiController extends Controller
{
    public function index(Request $request)
    {
        abort_unless((bool) $request->user()->is_Admin, 403);
        $data = $request->validate([
            'status' => ['nullable', 'in:pending,approved,rejected'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:newest,oldest,comment'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $query = DB::table('reviews as r')
            ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->leftJoin('products as p', 'p.id', '=', 'r.product_id')
            ->where('r.moderation_status', $data['status'] ?? 'pending');
        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($query) use ($pattern) {
                $query->whereRaw('LOWER(r.comment) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(p.name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(u.email) LIKE ?', [$pattern]);
            });
        }
        match ($data['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('r.created_at')->orderBy('r.id'),
            'comment' => $query->orderBy('r.comment')->orderByDesc('r.id'),
            default => $query->orderByDesc('r.created_at')->orderByDesc('r.id'),
        };
        $reviews = $query->select('r.*')->paginate($data['per_page'] ?? 15)->withQueryString();
        return response()->json($reviews->through(function ($review) {
            $review->moderation_result = json_decode($review->moderation_result ?? '', true);
            return $review;
        }));
    }

    public function audits(Request $request)
    {
        abort_unless((bool) $request->user()->is_Admin, 403);
        return response()->json(DB::table('moderation_audits')->orderByDesc('id')->paginate(15));
    }

    public function decide(Request $request, int $review)
    {
        abort_unless((bool) $request->user()->is_Admin, 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,delete,reanalyze']]);
        $item = DB::table('reviews')->where('id', $review)->first();
        abort_unless($item, 404);
        if ($data['decision'] === 'reanalyze') {
            $result = app(CommentModeration::class)->analyze($item->comment ?? '');
            if ($result === null) return response()->json(['message' => 'Analiza jest niedostępna.'], 503);
            DB::table('reviews')->where('id', $review)->update(['moderation_result' => $result]);
            return response()->json(['data' => json_decode($result, true)]);
        }
        DB::transaction(function () use ($data, $item, $request, $review) {
            DB::table('moderation_audits')->insert([
                'review_id' => $review, 'admin_id' => $request->user()->id,
                'action' => $data['decision'], 'comment_snapshot' => $item->comment, 'created_at' => now(),
            ]);
            if ($data['decision'] === 'approve') {
                DB::table('reviews')->where('id', $review)->update(['moderation_status' => 'approved', 'moderation_source' => 'admin']);
            } else {
                DB::table('reviews')->where('id', $review)->update(['moderation_status' => 'rejected', 'moderation_source' => 'admin']);
            }
        });
        return response()->json(['message' => 'Decyzja zapisana.']);
    }
}
