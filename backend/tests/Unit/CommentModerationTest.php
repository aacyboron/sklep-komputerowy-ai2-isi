<?php

namespace Tests\Unit;

use App\Services\CommentModeration;
use PHPUnit\Framework\TestCase;

class CommentModerationTest extends TestCase
{
    public function test_low_uncertain_and_high_scores(): void
    {
        $words = [['word' => 'test']];
        $this->assertSame('approved', CommentModeration::statusFor(['score' => 0.2, 'words' => $words]));
        $this->assertSame('rejected', CommentModeration::statusFor(['score' => 0.2, 'words' => $words, 'profanity_detected' => true]));
        $this->assertSame('rejected', CommentModeration::statusFor(['score' => null, 'words' => [], 'reason' => 'no_features', 'profanity_detected' => true]));
        $this->assertSame('approved', CommentModeration::statusFor(['score' => 0.35, 'words' => $words]));
        $this->assertSame('pending', CommentModeration::statusFor(['score' => 0.36, 'words' => $words]));
        $this->assertSame('pending', CommentModeration::statusFor(['score' => 0.69, 'words' => $words]));
        $this->assertSame('rejected', CommentModeration::statusFor(['score' => 0.7, 'words' => $words]));
        $this->assertSame('rejected', CommentModeration::statusFor(['score' => 0.9, 'words' => $words]));
        $this->assertSame('rejected', CommentModeration::statusFor(['score' => 0.4, 'words' => $words, 'targeted_insult' => true]));
        $this->assertSame('pending', CommentModeration::statusFor(['score' => 0.4, 'words' => $words, 'targeted_insult' => false]));
    }

    public function test_missing_invalid_and_unknown_analysis_waits_for_admin(): void
    {
        $this->assertSame('pending', CommentModeration::statusFor(null));
        $this->assertSame('pending', CommentModeration::statusFor(['score' => null, 'words' => [], 'reason' => 'no_features']));
        $this->assertSame('pending', CommentModeration::statusFor(['score' => 0.1, 'words' => []]));
        $this->assertSame('pending', CommentModeration::statusFor(['score' => 1.2, 'words' => [['word' => 'test']]]));
    }
}
