<?php

namespace App\Http\Controllers;

use App\Services\CommentModeration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ModerationController extends Controller
{
    public function index(Request $request)
    {
        $status = in_array($request->query('status'), ['pending', 'approved', 'rejected'], true) ? $request->query('status') : 'pending';
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:newest,oldest,comment'],
        ]);
        $search = trim($filters['search'] ?? '');
        $sort = $filters['sort'] ?? 'newest';
        $query = DB::table('reviews as r')
            ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->leftJoin('products as p', 'p.id', '=', 'r.product_id')
            ->where('r.moderation_status', $status);
        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($query) use ($pattern) {
                $query->whereRaw('LOWER(r.comment) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(p.name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(u.email) LIKE ?', [$pattern]);
            });
        }
        match ($sort) {
            'oldest' => $query->orderBy('r.created_at')->orderBy('r.id'),
            'comment' => $query->orderBy('r.comment')->orderByDesc('r.id'),
            default => $query->orderByDesc('r.created_at')->orderByDesc('r.id'),
        };
        $reviews = $query->select('r.*', 'u.email', 'p.name as product_name')
            ->paginate(15)->withQueryString();
        $audits = DB::table('moderation_audits as a')
            ->leftJoin('users as admin', 'admin.id', '=', 'a.admin_id')
            ->leftJoin('reviews as r', 'r.id', '=', 'a.review_id')
            ->leftJoin('users as author', 'author.id', '=', 'r.user_id')
            ->leftJoin('products as p', 'p.id', '=', 'r.product_id')
            ->orderByDesc('a.id')->limit(30)
            ->get(['a.*', 'admin.email as admin_email', 'author.email as author_email',
                'p.name as product_name', 'r.id as current_review_id']);
        return view('admin.moderation', compact('reviews', 'audits', 'status', 'search', 'sort'));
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
