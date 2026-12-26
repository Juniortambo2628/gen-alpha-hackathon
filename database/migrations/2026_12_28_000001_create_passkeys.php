<?php

use App\Support\OldPasskeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The table laravel/passkeys uses (DECISIONS 138), with the passkeys people already have copied into it.
// The old table stays, so the version before this one can still be put back.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('credential_id', 510)->unique();
            $table->json('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        OldPasskeys::copy();
    }

    public function down(): void
    {
        Schema::dropIfExists('passkeys');
    }
};
