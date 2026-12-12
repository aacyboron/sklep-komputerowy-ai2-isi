<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class ExistingReviewAnalysisTest extends TestCase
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
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge();
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->text('comment')->nullable();
            $table->string('moderation_status');
            $table->string('moderation_source');
            $table->text('moderation_result')->nullable();
            $table->unsignedInteger('penalty_revision')->default(1);
        });
        Schema::create('comment_penalties', function (Blueprint $table) { $table->id(); });
    }

    public function test_results_are_saved_without_changing_decisions_or_creating_penalties(): void
    {
        Http::fake(['*' => Http::response(['score' => 0.9, 'words' => [['word' => 'test']]], 200)]);
        DB::table('reviews')->insert([
            ['comment' => 'Pierwszy tekst', 'moderation_status' => 'approved', 'moderation_source' => 'legacy'],
            ['comment' => 'Drugi tekst', 'moderation_status' => 'approved', 'moderation_source' => 'admin'],
            ['comment' => null, 'moderation_status' => 'approved', 'moderation_source' => 'legacy'],
        ]);
        $this->artisan('reviews:analyze-existing')->assertExitCode(0);
        $rows = DB::table('reviews')->orderBy('id')->get();
        $this->assertSame('approved', $rows[0]->moderation_status);
        $this->assertSame('admin', $rows[1]->moderation_source);
        $this->assertSame(0.9, json_decode($rows[0]->moderation_result, true)['score']);
        $this->assertSame(0.9, json_decode($rows[1]->moderation_result, true)['score']);
        $this->assertNull($rows[2]->moderation_result);
        $this->assertSame(0, DB::table('comment_penalties')->count());
        $this->artisan('reviews:analyze-existing', ['--missing' => true])->assertExitCode(0);
        Http::assertSentCount(2);
    }

    public function test_unavailable_service_preserves_existing_result_and_fails(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        DB::table('reviews')->insert(['comment' => 'Tekst', 'moderation_status' => 'approved',
            'moderation_source' => 'admin', 'moderation_result' => '{"score":0.1}']);
        $this->artisan('reviews:analyze-existing')->assertExitCode(1);
        $this->assertSame('{"score":0.1}', DB::table('reviews')->value('moderation_result'));
        $this->assertSame('approved', DB::table('reviews')->value('moderation_status'));
    }
}
