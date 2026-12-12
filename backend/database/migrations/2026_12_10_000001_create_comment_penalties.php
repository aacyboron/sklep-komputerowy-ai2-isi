<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->unsignedInteger('penalty_revision')->default(1);
        });
        Schema::create('comment_penalties', function (Blueprint $table) {
            $table->id();
            // Deliberately no foreign keys: the assessment survives deletion of a review.
            $table->unsignedBigInteger('review_id');
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedInteger('revision');
            $table->decimal('toxicity_score', 5, 4);
            $table->boolean('targeted_insult')->default(false);
            $table->decimal('amount', 10, 2);
            $table->timestamp('created_at');
            $table->unique(['review_id', 'revision']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('comment_penalties');
        Schema::table('reviews', fn (Blueprint $table) => $table->dropColumn('penalty_revision'));
    }
};
