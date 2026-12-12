<?php

namespace Tests\Unit;

use App\Services\CommentPenalty;
use PHPUnit\Framework\TestCase;

class CommentPenaltyTest extends TestCase
{
    public function test_configured_thresholds(): void
    {
        $rates = ['low' => 2, 'medium' => 25, 'high' => 90];
        foreach (['0' => 2.0, '0.35' => 2.0, '0.36' => 25.0, '0.699' => 25.0, '0.70' => 90.0, '1' => 90.0] as $score => $amount) {
            $this->assertSame($amount, CommentPenalty::amount(['score' => $score, 'words' => [['word' => 'x']]], $rates));
        }
        $this->assertSame(2.0, CommentPenalty::amount(['score' => 0.1, 'words' => [['word' => 'x']], 'targeted_insult' => true], $rates));
    }

    public function test_unavailable_or_invalid_result_is_not_assessed(): void
    {
        $this->assertNull(CommentPenalty::amount(null));
        $this->assertNull(CommentPenalty::amount(['score' => 0.9, 'words' => []]));
        $this->assertNull(CommentPenalty::amount(['score' => 1.1, 'words' => [['word' => 'x']]]));
    }
}
