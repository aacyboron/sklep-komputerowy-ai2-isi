<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('moderation_penalty_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->decimal('low', 10, 2)->default(0);
            $table->decimal('medium', 10, 2)->default(50);
            $table->decimal('high', 10, 2)->default(100);
        });
        DB::table('moderation_penalty_settings')->insert(['id' => 1, 'low' => 0, 'medium' => 50, 'high' => 100]);
    }
    public function down(): void { Schema::dropIfExists('moderation_penalty_settings'); }
};
