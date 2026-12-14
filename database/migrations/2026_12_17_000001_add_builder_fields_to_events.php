<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The event builder, stage 1 (ROADMAP-V5 B3, DECISIONS 125). `status`: a new event is a draft only its organisation's
 * staff can open, until it is published. `base`: what Event settings changes are made on top of: the template or
 * event it was made from, with its basics. Empty for the GenAlpha event, whose base stays config/event.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('status', 16)->default('published');
            $table->json('base')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['status', 'base']);
        });
    }
};
