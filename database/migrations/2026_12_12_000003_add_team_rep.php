<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DECISIONS 97: the group rep a mentor picks, who answers for teammates without a device. No foreign key: registrations
 * already point at teams, and a key back would make a cycle that backups cannot restore in order. The code checks the
 * rep is still a teen on the team (Team::canAnswerForOthers).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->unsignedBigInteger('rep_registration_id')->nullable()->after('join_code')->index();
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropIndex(['rep_registration_id']);
            $table->dropColumn('rep_registration_id');
        });
    }
};
