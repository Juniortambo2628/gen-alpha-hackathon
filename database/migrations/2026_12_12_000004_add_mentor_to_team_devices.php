<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DECISIONS 99: a mentor's own screen in the team workspace. The device belongs to that mentor's login and stops
 * working when they sign out or are switched off (EnsureTeamDevice).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_devices', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('registration_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('team_devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
