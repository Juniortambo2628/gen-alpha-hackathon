<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plans (ROADMAP-V5 Part C, DECISIONS 131). Each organisation is on a plan from config/hatua.php: `plan` names it,
 * `plan_period` is monthly or yearly for a paid plan, and `plan_paid_until` is when the paid time runs out (null: no
 * end, as for the free plan or one agreed by invoice). An organisation that signs up starts on Starter.
 * Organisations made before plans existed (GenAlpha's) are on Enterprise, so nothing they do changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('plan', 24)->default('starter');
            $table->string('plan_period', 8)->nullable();
            $table->timestamp('plan_paid_until')->nullable();
            $table->string('billing_email', 150)->nullable();
        });
        DB::table('organisations')->update(['plan' => 'enterprise']);
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn(['plan', 'plan_period', 'plan_paid_until', 'billing_email']);
        });
    }
};
