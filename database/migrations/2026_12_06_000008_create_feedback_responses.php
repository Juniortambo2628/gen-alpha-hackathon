<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Phase H: anonymous end-of-session feedback. One per pass or device, deduplicated by a one-way hash. */
    public function up(): void
    {
        Schema::create('feedback_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('voter_hash', 64)->nullable(); // HMAC of the pass or device; cleared at the purge
            $table->json('answers');
            $table->string('comment', 300)->nullable();
            $table->string('comment_status', 10)->default('none'); // none | pending | approved | hidden
            $table->json('flags')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'voter_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_responses');
    }
};
