<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Timed lightning bonuses the organiser fires from Run of show (fixed prompts only).
        Schema::create('lightning_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('prompt', 32); // key into config/workspace.php → lightning_prompts
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamps();
        });

        // A team's answer to a step bonus or a lightning round. Fun points come from an adult's tick.
        Schema::create('bonus_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('step', 32)->nullable();
            $table->foreignId('lightning_round_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('text', 200);
            $table->json('flags')->nullable();
            $table->foreignId('registration_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('points')->default(0); // set when ticked
            $table->timestamp('ticked_at')->nullable();
            $table->foreignId('ticked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'step']);
            $table->unique(['team_id', 'lightning_round_id']);
        });

        // When each run-of-show phase actually started and ended (for the "On the Clock" badge).
        Schema::create('phase_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('phase_key', 32);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::table('deck_answers', function (Blueprint $table) {
            $table->timestamp('first_filled_at')->nullable(); // when the box first got an answer
        });
    }

    public function down(): void
    {
        Schema::table('deck_answers', fn (Blueprint $table) => $table->dropColumn('first_filled_at'));
        Schema::dropIfExists('phase_logs');
        Schema::dropIfExists('bonus_entries');
        Schema::dropIfExists('lightning_rounds');
    }
};
