<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-registered children (DECISIONS 105): names from school lists and partial paper forms, pasted in by an
 * organiser. They are only expected: no pass and no consent until a parent completes the family form at the desk,
 * which links the entry to the child's registration. Names are encrypted at rest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expected_children', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16)->unique(); // E-0001
            $table->text('child_name');
            $table->text('contact_name')->nullable(); // the parent or teacher on the list
            $table->text('note')->nullable(); // the school or list it came from
            $table->foreignId('registration_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expected_children');
    }
};
