<?php

use App\Models\Organisation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tenancy, stage 2 (DECISIONS 118): every event has an organisation, now enforced by the database. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('events')->whereNull('organisation_id')->exists()) {
            DB::table('events')->whereNull('organisation_id')->update(['organisation_id' => Organisation::default()->id]);
        }
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('organisation_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('organisation_id')->nullable()->change();
        });
    }
};
