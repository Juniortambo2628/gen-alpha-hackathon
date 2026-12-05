<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Values organisers change on the Event settings page. They survive the content sync on deploy. */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->json('overrides')->nullable()->after('settings');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('overrides');
        });
    }
};
