<?php

namespace App\Http\Controllers;

use App\Services\CommentModeration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class ModerationController extends Controller
{
    public function index(Request $request)
    {
        $status = in_array($request->query('status'), ['pending', 'approved', 'rejected'], true) ? $request->query('status') : 'pending';
        $reviews = DB::table('reviews as r')
            ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->leftJoin('products as p', 'p.id', '=', 'r.product_id')
            ->where('r.moderation_status', $status)
            ->orderByDesc('r.created_at')
            ->select('r.*', 'u.email', 'p.name as product_name')->paginate(15)->withQueryString();
        $audits = DB::table('moderation_audits')->orderByDesc('id')->limit(30)->get();
        $fairness = null;
        $metrics = null;
        try {
            $response = Http::timeout(3)->get(rtrim(config('services.moderation.url'), '/') . '/fairness');
            $fairness = $response->successful() ? $response->json() : null;
            $response = Http::timeout(3)->get(rtrim(config('services.moderation.url'), '/') . '/metrics');
            $metrics = $response->successful() ? $response->json() : null;
        } catch (Throwable $exception) {
            // Kolejka musi działać również bez usługi analizy.
        }
        return view('admin.moderation', compact('reviews', 'audits', 'status', 'fairness', 'metrics'));
    }

    public function decide(Request $request, int $id)
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,delete,reanalyze']]);
        $review = DB::table('reviews')->where('id', $id)->first();
        abort_unless($review, 404);
        if ($data['decision'] === 'reanalyze') {
            $result = app(CommentModeration::class)->analyze($review->comment ?? '');
            if ($result === null) {
                return back()->with('error', 'Nie udało się przeanalizować komentarza. Sprawdź, czy usługa Python działa.');
            }
            DB::table('reviews')->where('id', $id)->update(['moderation_result' => $result]);
            return back()->with('status', 'Ponownie przeanalizowano komentarz.');
        }
        DB::transaction(function () use ($request, $review, $data, $id) {
            DB::table('moderation_audits')->insert([
                'review_id' => $id, 'admin_id' => $request->user()->id,
                'action' => $data['decision'], 'comment_snapshot' => $review->comment,
                'created_at' => now(),
            ]);
            if ($data['decision'] === 'approve') {
                DB::table('reviews')->where('id', $id)->update(['moderation_status' => 'approved', 'moderation_source' => 'admin']);
            } else {
                DB::table('reviews')->where('id', $id)->update(['moderation_status' => 'rejected', 'moderation_source' => 'admin']);
            }
        });
        return back()->with('status', 'Decyzja została zapisana.');
    }
}
