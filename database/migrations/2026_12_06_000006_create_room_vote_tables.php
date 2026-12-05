<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Phase F: the room-wide declaration vote, People's Choice and Remix. */
    public function up(): void
    {
        Schema::table('declaration_lines', function (Blueprint $table) {
            $table->string('source', 10)->default('mentor'); // mentor | deck (the deck's last step)
        });
        Schema::table('live_states', function (Blueprint $table) {
            $table->string('declaration_vote', 8)->default('off'); // off | open | closed
            $table->string('peoples_choice', 8)->default('off');
        });
        Schema::create('declaration_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('declaration_line_id')->constrained()->cascadeOnDelete();
            $table->string('voter', 24); // "r:<registration id>", "x:<id>" after the purge
            $table->timestamps();
            $table->unique(['declaration_line_id', 'voter']);
            $table->index('voter');
        });
        Schema::create('peoples_choice_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('voter', 24);
            $table->timestamps();
            $table->unique(['event_id', 'voter']);
        });
        Schema::create('remixes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete(); // the team building on it
            $table->foreignId('source_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('declaration_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('keep', 200);
            $table->string('add', 200);
            $table->json('flags')->nullable();
            $table->foreignId('registration_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'source_team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remixes');
        Schema::dropIfExists('peoples_choice_votes');
        Schema::dropIfExists('declaration_votes');
        Schema::table('live_states', fn (Blueprint $t) => $t->dropColumn(['declaration_vote', 'peoples_choice']));
        Schema::table('declaration_lines', fn (Blueprint $t) => $t->dropColumn('source'));
    }
};
