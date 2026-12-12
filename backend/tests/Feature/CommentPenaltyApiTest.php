<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class CommentPenaltyApiTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)), 'jwt.secret' => str_repeat('b', 64)]);
        DB::purge();
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('email'); $t->string('password_hash'); $t->boolean('is_Admin')->default(false); $t->timestamp('totp_enabled_at')->nullable(); });
        Schema::create('bans', function (Blueprint $t) { $t->id(); $t->integer('id_users'); $t->timestamp('end_time')->nullable(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->boolean('isarchival')->default(false); });
        Schema::create('reviews', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->integer('user_id'); $t->integer('rating'); $t->text('comment')->nullable(); $t->string('moderation_status'); $t->string('moderation_source'); $t->text('moderation_result')->nullable(); $t->unsignedInteger('penalty_revision')->default(1); $t->timestamp('created_at'); });
        Schema::create('moderation_penalty_settings', function (Blueprint $t) { $t->integer('id')->primary(); $t->decimal('low', 10, 2); $t->decimal('medium', 10, 2); $t->decimal('high', 10, 2); });
        DB::table('moderation_penalty_settings')->insert(['id' => 1, 'low' => 0, 'medium' => 50, 'high' => 100]);
        Schema::create('comment_penalties', function (Blueprint $t) { $t->id(); $t->integer('review_id'); $t->integer('user_id'); $t->integer('revision'); $t->decimal('toxicity_score', 5, 4); $t->boolean('targeted_insult'); $t->decimal('amount', 10, 2); $t->timestamp('created_at'); $t->unique(['review_id', 'revision']); });
        Schema::create('moderation_audits', function (Blueprint $t) { $t->id(); $t->integer('review_id'); $t->integer('admin_id'); $t->string('action'); $t->text('comment_snapshot')->nullable(); $t->timestamp('created_at'); });
        DB::table('products')->insert(['id' => 1, 'isarchival' => false]);
    }

    private function headersFor(bool $admin, string $email): array
    {
        User::create(['email' => $email, 'password_hash' => Hash::make('Password123'), 'is_Admin' => $admin]);
        $token = $this->postJson('/api/login', ['email' => $email, 'password' => 'Password123'])->assertOk()->json('access_token');
        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_penalty_is_assessed_once_per_version_and_survives_deletion(): void
    {
        Http::fake(['*' => Http::response(['score' => 0.85, 'words' => [['word' => 'x']]], 200)]);
        $owner = $this->headersFor(false, 'owner@example.com');
        $admin = $this->headersFor(true, 'admin@example.com');
        $other = $this->headersFor(false, 'other@example.com');
        $id = $this->postJson('/api/products/1/comments', ['rating' => 1, 'comment' => 'Test'], $owner)->assertCreated()->assertJsonPath('penalty', 100)->json('data.id');
        $this->postJson("/api/moderation/reviews/$id/decision", ['decision' => 'reanalyze'], $admin)->assertOk();
        $this->patchJson("/api/products/1/comments/$id", ['rating' => 2], $owner)->assertOk();
        $this->assertSame(1, DB::table('comment_penalties')->count());
        $this->patchJson("/api/products/1/comments/$id", ['comment' => 'Druga wersja'], $owner)->assertOk();
        $this->assertSame(2, DB::table('comment_penalties')->count());
        $this->getJson('/api/me/penalties', $other)->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson("/api/products/1/comments/$id", [], $owner)->assertNoContent();
        $this->getJson('/api/me/penalties', $owner)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('total', 200);
    }

    public function test_moderation_shows_estimate_without_assessing_a_penalty(): void
    {
        $admin = $this->headersFor(true, 'admin-estimate@example.com');
        $owner = DB::table('users')->insertGetId(['email' => 'owner-estimate@example.com', 'password_hash' => Hash::make('Password123')]);
        DB::table('reviews')->insert(['product_id' => 1, 'user_id' => $owner, 'rating' => 1, 'comment' => 'Tekst',
            'moderation_status' => 'rejected', 'moderation_source' => 'legacy', 'created_at' => now(),
            'moderation_result' => json_encode(['score' => 0.795, 'words' => [['word' => 'test']]])]);
        $this->getJson('/api/moderation/reviews?status=rejected', $admin)->assertOk()
            ->assertJsonPath('data.0.penalty_amount', null)
            ->assertJsonPath('data.0.estimated_penalty_amount', 100);
        $this->assertSame(0, DB::table('comment_penalties')->count());
    }

    public function test_only_admin_can_change_penalty_settings(): void
    {
        $admin = $this->headersFor(true, 'settings-admin@example.com');
        $customer = $this->headersFor(false, 'settings-user@example.com');
        $rates = ['low' => 2, 'medium' => 30, 'high' => 125];
        $this->putJson('/api/moderation/penalty-settings', $rates, $customer)->assertForbidden();
        $this->putJson('/api/moderation/penalty-settings', $rates, $admin)->assertOk();
        $this->getJson('/api/moderation/penalty-settings', $admin)->assertOk()->assertJsonPath('data.high', 125);
        $this->putJson('/api/moderation/penalty-settings', ['low' => -1, 'medium' => 0, 'high' => 0], $admin)->assertUnprocessable();
    }

    public function test_failed_analysis_does_not_create_penalty(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $owner = $this->headersFor(false, 'owner@example.com');
        $this->postJson('/api/products/1/comments', ['rating' => 2, 'comment' => 'Tekst'], $owner)->assertCreated()->assertJsonPath('penalty', null)->assertJsonPath('data.moderation_status', 'pending');
        $this->assertSame(0, DB::table('comment_penalties')->count());
    }
}
