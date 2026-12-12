<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class CommentPenalty
{
    public static function rates(): array
    {
        $row = DB::table('moderation_penalty_settings')->where('id', 1)->first();
        return $row ? ['low' => (float) $row->low, 'medium' => (float) $row->medium, 'high' => (float) $row->high]
            : ['low' => 0.0, 'medium' => 50.0, 'high' => 100.0];
    }

    public static function amount(?array $analysis, ?array $rates = null): ?float
    {
        if (!$analysis || empty($analysis['words']) || !isset($analysis['score']) || !is_numeric($analysis['score'])) return null;
        $score = (float) $analysis['score'];
        if ($score < 0 || $score > 1) return null;
        $rates ??= self::rates();
        return (float) ($score <= 0.35 ? $rates['low'] : ($score < 0.70 ? $rates['medium'] : $rates['high']));
    }

    // Called inside the same transaction that writes or locks the review.
    public function assess(object $review, ?string $result): void
    {
        $analysis = $result ? json_decode($result, true) : null;
        $amount = self::amount(is_array($analysis) ? $analysis : null);
        if ($amount === null) return;
        DB::table('comment_penalties')->insertOrIgnore([
            'review_id' => $review->id,
            'user_id' => $review->user_id,
            'revision' => $review->penalty_revision,
            'toxicity_score' => $analysis['score'],
            'targeted_insult' => ($analysis['targeted_insult'] ?? false) === true,
            'amount' => $amount,
            'created_at' => now(),
        ]);
    }
}
