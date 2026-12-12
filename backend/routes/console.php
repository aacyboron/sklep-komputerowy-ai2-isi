<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('orders:update-statuses')->everyFiveMinutes();

Artisan::command('reviews:analyze-existing {--missing : Analizuj tylko opinie bez wyniku}', function (\App\Services\CommentModeration $moderation) {
    $query = \Illuminate\Support\Facades\DB::table('reviews')
        ->whereNotNull('comment')->where('comment', '!=', '');
    if ($this->option('missing')) {
        $query->whereNull('moderation_result');
    }
    $counts = ['analyzed' => 0, 'unavailable' => 0, 'changed' => 0];
    $query->orderBy('id')->chunkById(100, function ($reviews) use ($moderation, &$counts) {
        foreach ($reviews as $review) {
            if (trim($review->comment) === '') continue;
            $result = $moderation->analyze($review->comment);
            if ($result === null) {
                $counts['unavailable']++;
                $this->warn('Usługa moderacji niedostępna; przerwano analizę.');
                return false;
            }
            // Nie nadpisuj równoczesnej edycji ani decyzji moderatora.
            $updated = \Illuminate\Support\Facades\DB::table('reviews')->where('id', $review->id)
                ->where('comment', $review->comment)
                ->where('penalty_revision', $review->penalty_revision)
                ->where('moderation_source', $review->moderation_source)
                ->where('moderation_status', $review->moderation_status)
                ->when($review->moderation_result === null,
                    fn ($q) => $q->whereNull('moderation_result'),
                    fn ($q) => $q->where('moderation_result', $review->moderation_result))
                ->update(['moderation_result' => $result]);
            $counts[$updated ? 'analyzed' : 'changed']++;
        }
        $this->line("Przeanalizowano: {$counts['analyzed']}; niedostępne: {$counts['unavailable']}; zmienione w trakcie: {$counts['changed']}.");
    });
    if ($counts['unavailable'] || $counts['changed']) {
        $this->warn('Część opinii pominięto; uruchom polecenie ponownie.');
        return 1;
    }
    return 0;
})->purpose('Zapisz analizę istniejących opinii bez zmiany decyzji i naliczania kar.');

Artisan::command('reviews:approve-safe', function () {
    $count = 0;
    \Illuminate\Support\Facades\DB::table('reviews')->where('moderation_status', 'pending')
        ->where('moderation_source', '!=', 'admin')->whereNotNull('moderation_result')
        ->orderBy('id')->chunkById(100, function ($reviews) use (&$count) {
            foreach ($reviews as $review) {
                $analysis = json_decode($review->moderation_result, true);
                if (!is_array($analysis) || \App\Services\CommentModeration::statusFor($analysis) !== 'approved') continue;
                $count += \Illuminate\Support\Facades\DB::table('reviews')->where('id', $review->id)
                    ->where('moderation_status', 'pending')->where('moderation_source', $review->moderation_source)
                    ->where('moderation_result', $review->moderation_result)
                    ->update(['moderation_status' => 'approved']);
            }
        });
    $this->info("Opublikowano bezpieczne opinie: {$count}.");
})->purpose('Publikuje oczekujące opinie z niskim wynikiem, bez zmiany decyzji administratora.');
