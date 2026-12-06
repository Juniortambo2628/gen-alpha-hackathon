<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Email is the main channel for parents while SMS is switched off (DECISIONS 83). Encrypted at rest. */
    public function up(): void
    {
        Schema::table('guardians', function (Blueprint $table) {
            $table->text('email')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('guardians', function (Blueprint $table) {
            $table->dropColumn('email');
        });
    }
};
