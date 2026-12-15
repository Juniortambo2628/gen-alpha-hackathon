<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Plan payments through Paystack (ROADMAP-V5 C2, DECISIONS 132). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 64)->unique();
            $table->string('plan', 24);
            $table->string('period', 8);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->string('email', 150);
            $table->string('status', 12)->default('pending')->index();
            $table->string('channel', 24)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('covers_until')->nullable();
            $table->string('receipt_number', 20)->nullable()->unique();
            $table->timestamps();
        });

        Schema::table('organisations', function (Blueprint $table) {
            $table->timestamp('plan_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn('plan_reminded_at');
        });
        Schema::dropIfExists('payments');
    }
};
