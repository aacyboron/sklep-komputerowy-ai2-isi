<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class CommentModeration
{
    public function analyze(string $comment): ?string
    {
        if (trim($comment) === '') {
            return null;
        }
        try {
            $response = Http::timeout(3)->acceptJson()->post(
                rtrim(config('services.moderation.url'), '/') . '/analyze',
                ['text' => $comment]
            );
            $result = $response->json();
            if (!$response->successful() || !is_array($result) || !isset($result['words']) || !is_array($result['words'])) {
                return null;
            }
            $score = $result['score'] ?? null;
            $unknown = array_key_exists('score', $result) && $score === null
                && ($result['reason'] ?? null) === 'no_features' && $result['words'] === [];
            $validScore = is_numeric($score) && (float) $score >= 0 && (float) $score <= 1;
            if (!$unknown && !$validScore) {
                return null;
            }
            return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            report($exception);
            return null;
        }
    }

    public function evaluate(string $comment): array
    {
        if (trim($comment) === '') {
            return ['moderation_status' => 'approved', 'moderation_source' => 'automatic', 'moderation_result' => null];
        }
        $result = $this->analyze($comment);
        if ($result === null) {
            return ['moderation_status' => 'pending', 'moderation_source' => 'unavailable', 'moderation_result' => null];
        }
        $analysis = json_decode($result, true);
        return ['moderation_status' => self::statusFor($analysis), 'moderation_source' => 'ai', 'moderation_result' => $result];
    }

    public static function statusFor(?array $analysis): string
    {
        if (($analysis['profanity_detected'] ?? false) === true) {
            return 'rejected';
        }
        if (!$analysis || empty($analysis['words']) || !isset($analysis['score']) || !is_numeric($analysis['score'])) {
            return 'pending';
        }
        $score = (float) $analysis['score'];
        return match (true) {
            $score < 0 || $score > 1 => 'pending',
            ($analysis['targeted_insult'] ?? false) === true => 'rejected',
            $score <= 0.35 => 'approved',
            $score >= 0.70 => 'rejected',
            default => 'pending',
        };
    }

    public function message(string $status): string
    {
        return match ($status) {
            'approved' => 'Opinia została opublikowana.',
            'rejected' => 'Opinia nie została opublikowana, ponieważ system uznał ją za toksyczną. Znajdziesz ją w profilu w usuniętych komentarzach.',
            default => 'Opinia oczekuje na sprawdzenie przez administratora.',
        };
    }
}
