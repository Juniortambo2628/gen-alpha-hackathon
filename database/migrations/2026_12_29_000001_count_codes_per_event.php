<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Codes are counted in each event, not across the site (DECISIONS 141). Codes already given stay as they are. */
return new class extends Migration
{
    private const TABLES = ['registrations', 'households', 'consent_grants', 'expected_children'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unique(['event_id', 'code']);
                $table->dropUnique(['code']);
            });
        }
    }

    /** Only possible while no two events share a code. */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unique('code');
                $table->index('event_id'); // the link to events needs an index of its own again
                $table->dropUnique(['event_id', 'code']);
            });
        }
    }
};
