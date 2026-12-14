<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * White label, stage 1 (ROADMAP-V5 B2, DECISIONS 121): each organisation's own colours, logos and favicon. Empty means
 * the install's own brand, so GenAlpha looks the same until an organiser changes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->json('brand')->nullable()->after('slug');
        });
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn('brand');
        });
    }
};
