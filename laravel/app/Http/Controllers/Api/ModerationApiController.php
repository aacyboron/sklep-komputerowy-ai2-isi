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
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $reviews = DB::table('reviews')->where('moderation_status', $data['status'] ?? 'pending')
            ->orderByDesc('id')->paginate($data['per_page'] ?? 15)->withQueryString();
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
