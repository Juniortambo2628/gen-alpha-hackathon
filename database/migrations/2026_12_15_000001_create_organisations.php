<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenancy, stage 1 (ROADMAP-V5 B1, DECISIONS 117): organisations, and every event belongs to one. An install that
 * already has events gets one organisation (config/hatua.php) and its events are moved into it, so nothing changes
 * for the people using the site.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 60)->unique();
            $table->timestamps();
        });

        Schema::table('events', function (Blueprint $table) {
            // Restrict, not cascade: removing an organisation must never take its events' records with it unasked.
            $table->foreignId('organisation_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        if (DB::table('events')->exists()) {
            $id = DB::table('organisations')->insertGetId([
                'name' => config('hatua.organisation.name'),
                'slug' => config('hatua.organisation.slug'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('events')->whereNull('organisation_id')->update(['organisation_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organisation_id');
        });
        Schema::dropIfExists('organisations');
    }
};
