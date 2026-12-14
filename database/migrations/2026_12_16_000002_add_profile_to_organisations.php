<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * White label, stage 2 (ROADMAP-V5 B2, DECISIONS 122): what each organisation says about itself. Its email sender
 * name and reply-to, its footer, its partners' logos and its privacy contact. Empty means the install's own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->json('profile')->nullable()->after('brand');
        });
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn('profile');
        });
    }
};
