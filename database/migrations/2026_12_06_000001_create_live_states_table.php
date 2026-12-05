<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The shared run-of-show clock: one row per event.
        Schema::create('live_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained()->cascadeOnDelete();
            $table->integer('phase_index')->nullable(); // null = not started; count(phases) = finished
            $table->timestamp('started_at')->nullable(); // shifted forward by pauses
            $table->timestamp('paused_at')->nullable();
            $table->integer('extra_seconds')->default(0);
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_states');
    }
};
