<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('join_code', 8)->nullable()->unique(); // for the team's main screen
        });

        // A browser joined to a team: the team's main screen (no registration) or a teen's phone (their pass).
        Schema::create('team_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registration_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        // Sticky notes: team output, no personal data. The author link is removed by the purge.
        Schema::create('idea_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('step', 32)->nullable(); // the deck step it answers
            $table->string('text', 140);
            $table->json('flags')->nullable(); // word filter: shown to organisers, never blocks
            $table->timestamps();
        });

        Schema::create('card_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('idea_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('voter', 32); // "r:<registration id>" or "d:<device id>" for the main screen
            $table->timestamps();
            $table->unique(['idea_card_id', 'voter']);
        });

        Schema::create('team_nudges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('nudge', 32); // a fixed choice from config/workspace.php: never free text
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('ratings', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('registration_id')->nullable()->constrained()->nullOnDelete(); // which teen saved it
            $table->timestamp('confirmed_at')->nullable(); // a team adult reviewed it
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ratings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropConstrainedForeignId('registration_id');
            $table->dropColumn(['version', 'confirmed_at']);
        });
        Schema::dropIfExists('team_nudges');
        Schema::dropIfExists('card_votes');
        Schema::dropIfExists('idea_cards');
        Schema::dropIfExists('team_devices');
        Schema::table('teams', function (Blueprint $table) {
            $table->dropUnique(['join_code']);
            $table->dropColumn('join_code');
        });
    }
};
