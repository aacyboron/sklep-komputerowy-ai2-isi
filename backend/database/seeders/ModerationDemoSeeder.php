<?php

namespace Database\Seeders;

use App\Services\CommentModeration;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ModerationDemoSeeder extends Seeder
{
    public function run(): void
    {
        $productIds = DB::table('products')->orderBy('id')->limit(8)->pluck('id');
        if ($productIds->count() < 8) {
            $this->command?->warn('Brak produktów do przykładowych opinii moderacyjnych.');
            return;
        }
        $email = 'moderacja-test@example.invalid';
        $user = DB::table('users')->where('email', $email)->first();
        $userId = $user?->id ?? DB::table('users')->insertGetId([
            'email' => $email,
            'password_hash' => Hash::make(Str::random(48)),
            'first_name' => 'Konto',
            'last_name' => 'testowe moderacji',
            'is_Admin' => false,
        ]);
        $examples = [
            [5, 'Sprzęt działa szybko i bez problemów, polecam.'],
            [2, 'Produkt przestał działać po tygodniu, jestem rozczarowany zakupem.'],
            [3, 'Klawiatura jest wygodna, ale mogłaby być cichsza.'],
            [1, 'Nie polecam, dostawa była spóźniona, a sprzęt uszkodzony.'],
            [1, 'Sprzedawca to idiota i kretyn.'],
            [1, 'Kurwa, ta mysz przestała działać po tygodniu.'],
            [1, 'Ty debilu, nie znasz się na sprzęcie.'],
            [2, 'Gówniany produkt, nie działa tak jak w opisie.'],
        ];
        $moderation = app(CommentModeration::class);
        foreach ($examples as $index => [$rating, $comment]) {
            $productId = $productIds[$index];
            $existing = DB::table('reviews')->where('user_id', $userId)->where('product_id', $productId)->where('comment', $comment)->first();
            if ($existing) {
                // Przy pierwszym starcie usługa mogła jeszcze nie działać.
                if ($existing->moderation_source === 'unavailable') {
                    $result = $moderation->evaluate($comment);
                    if ($result['moderation_source'] === 'ai') {
                        DB::table('reviews')->where('id', $existing->id)
                            ->where('comment', $comment)->where('moderation_source', 'unavailable')
                            ->update($result);
                    }
                }
                continue;
            }
            DB::table('reviews')->insert(array_merge([
                'product_id' => $productId,
                'user_id' => $userId,
                'rating' => $rating,
                'comment' => $comment,
                'created_at' => now(),
            ], $moderation->evaluate($comment)));
        }
    }
}
