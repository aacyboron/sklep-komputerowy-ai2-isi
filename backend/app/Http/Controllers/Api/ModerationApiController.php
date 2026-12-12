<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CommentModeration;
use App\Services\CommentPenalty;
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
            $review->penalty_amount = DB::table('comment_penalties')->where('review_id', $review->id)->where('revision', $review->penalty_revision)->value('amount');
            // Szacunek dla starych i testowych opinii nie tworzy zapisu kary.
            $review->estimated_penalty_amount = $review->penalty_amount === null && is_array($review->moderation_result)
                ? CommentPenalty::amount($review->moderation_result) : null;
            return $review;
        }));
    }

    public function penaltySettings(Request $request)
    {
        abort_unless((bool) $request->user()->is_Admin, 403);
        return response()->json(['data' => CommentPenalty::rates()]);
    }

    public function updatePenaltySettings(Request $request)
    {
        abort_unless((bool) $request->user()->is_Admin, 403);
        $data = $request->validate([
            'low' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'medium' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'high' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
        ]);
        DB::table('moderation_penalty_settings')->updateOrInsert(['id' => 1], $data);
        return response()->json(['data' => CommentPenalty::rates(), 'message' => 'Zapisano kwoty kar.']);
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
            DB::transaction(function () use ($review, $result, $item) {
                $locked = DB::table('reviews')->where('id', $review)->lockForUpdate()->first();
                if (!$locked || $locked->penalty_revision !== $item->penalty_revision) abort(409, 'Komentarz zmienił się podczas analizy.');
                DB::table('reviews')->where('id', $review)->update(['moderation_result' => $result]);
                app(CommentPenalty::class)->assess($locked, $result);
            });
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
