<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The live wall's scene, the team in the spotlight or pitching, and the pitch timer (ROADMAP-V5 A6). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_states', function (Blueprint $table) {
            $table->string('wall_scene', 20)->default('auto');
            $table->unsignedBigInteger('wall_team_id')->nullable();
            $table->timestamp('pitch_started_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('live_states', function (Blueprint $table) {
            $table->dropColumn(['wall_scene', 'wall_team_id', 'pitch_started_at']);
        });
    }
};
