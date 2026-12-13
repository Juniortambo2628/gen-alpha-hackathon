<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Toto Tech Festival family form (DECISIONS 103): one paper form per household, typed in by an
 * organiser at the desk. Names, phones and ID numbers are encrypted at rest; each child is a teen
 * registration with a T- code, linked here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('households', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16)->unique(); // F-0001
            $table->string('source', 8)->default('desk'); // desk (typed in by an organiser) | online (the public page)
            // Section 1: parent or legal guardian
            $table->text('parent_first_name');
            $table->text('parent_last_name');
            $table->text('parent_phone');
            $table->text('parent_email')->nullable();
            $table->string('relationship', 24); // mother | father | legal_guardian | other
            $table->string('relationship_other', 60)->nullable();
            $table->string('residence', 80);
            $table->string('mobilising_partner', 120)->nullable();
            $table->text('emergency_name');
            $table->text('emergency_phone');
            // Section 3: accompaniment
            $table->boolean('parent_accompanies');
            $table->text('companion_name')->nullable();
            $table->text('companion_phone')->nullable();
            $table->string('companion_relationship', 60)->nullable();
            $table->text('companion_id_number')->nullable();
            // Section 4: media consent (opt_in | opt_out)
            $table->string('media_consent', 8);
            // Section 6: declaration
            $table->boolean('participation_ack');
            $table->boolean('safeguarding_ack');
            $table->boolean('privacy_ack');
            $table->text('signed_name');
            $table->date('signed_on');
            $table->boolean('teen_assent')->default(false);
            // Official use
            $table->string('mobilised_by', 120)->nullable();
            $table->boolean('media_marker_issued')->default(false);
            $table->string('checkin_initials', 20)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('registrations', function (Blueprint $table) {
            $table->foreignId('household_id')->nullable()->after('team_id')->constrained()->nullOnDelete();
            $table->string('age_track', 8)->nullable()->after('age'); // 5-8 | 9-12 | 13-17
            $table->text('child_name')->nullable()->after('first_name'); // full name, encrypted at rest
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('household_id');
            $table->dropColumn(['age_track', 'child_name']);
        });
        Schema::dropIfExists('households');
    }
};
