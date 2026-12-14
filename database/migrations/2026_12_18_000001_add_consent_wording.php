<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The event builder's consent step (ROADMAP-V5 B3 stage 5, DECISIONS 130): organisers can add their own words to each
 * consent page. The words in force when someone consented are kept with that consent, so a later change of wording
 * never changes what they agreed to. Empty where the organisers wrote none.
 */
return new class extends Migration
{
    private const TABLES = ['guardians', 'consent_grants', 'registrations'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->text('consent_wording')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('consent_wording');
            });
        }
    }
};
