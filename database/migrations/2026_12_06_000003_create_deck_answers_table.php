<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per answer box in a team's pitch deck (config/decks.php). Team output: kept for the hand-over.
        Schema::create('deck_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('step', 32);
            $table->string('field', 32); // "_icon" is the slide's icon
            $table->text('value')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('registration_id')->nullable()->constrained()->nullOnDelete(); // which teen saved it (purged)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // or which adult
            $table->json('flags')->nullable();
            $table->timestamps();
            $table->unique(['team_id', 'step', 'field']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deck_answers');
    }
};
