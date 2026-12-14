<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** White label, stage 4 (DECISIONS 124): an organisation's own web address, used once its DNS proves it is theirs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('domain')->nullable()->unique();
            $table->string('domain_token', 64)->nullable();
            $table->timestamp('domain_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropUnique(['domain']);
            $table->dropColumn(['domain', 'domain_token', 'domain_verified_at']);
        });
    }
};
