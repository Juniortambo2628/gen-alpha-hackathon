<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Phase H: the State Department's response to each team's idea, shown on /ideas. */
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->text('ideas_response')->nullable();
            $table->timestamp('ideas_response_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('teams', fn (Blueprint $t) => $t->dropColumn(['ideas_response', 'ideas_response_at']));
    }
};
