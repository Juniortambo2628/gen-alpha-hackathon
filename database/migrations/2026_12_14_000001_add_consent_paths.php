<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Three ways to consent (ROADMAP-V5 A1, DECISIONS 109). Every participant records how they were consented:
 * guardian (the parent's link), paper (a signed family or paper form), school (a school representative, for a list
 * of students, in a consent grant), self (an adult at or over the age of majority) or partner (a desk student whose
 * consent a partner such as Lawyers Hub holds). Grants hold the representative's details, encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16)->unique(); // S-0001
            $table->string('source', 16); // desk | online
            $table->text('school');
            $table->text('rep_name');
            $table->string('rep_role', 60);
            $table->text('rep_phone');
            $table->text('rep_email')->nullable();
            $table->string('media_consent', 16); // opt_in | opt_out
            $table->text('signed_name');
            $table->date('signed_on');
            $table->string('form_ref', 40)->nullable(); // the signed school form's reference, when there is one
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('registrations', function (Blueprint $table) {
            $table->string('consent_basis', 16)->nullable()->after('status');
            $table->foreignId('consent_grant_id')->nullable()->after('consent_basis')->constrained()->nullOnDelete();
            $table->string('consent_ref', 40)->nullable()->after('consent_grant_id');
            // No photos, for consent with no guardian record (school or self). A guardian's choice stays on guardians.
            $table->boolean('no_photos')->default(false)->after('consent_ref');
        });

        // How everyone already registered was consented.
        DB::table('registrations')->where('role', '!=', 'teen')->update(['consent_basis' => 'self']);
        DB::table('registrations')->where('role', 'teen')->whereNotNull('household_id')->update(['consent_basis' => 'paper']);
        DB::table('registrations')->where('role', 'teen')->whereNull('household_id')
            ->whereIn('id', DB::table('guardians')->select('registration_id'))->update(['consent_basis' => 'guardian']);
        DB::table('registrations')->where('role', 'teen')->whereNull('consent_basis')->update(['consent_basis' => 'partner']);
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consent_grant_id');
            $table->dropColumn(['consent_basis', 'consent_ref', 'no_photos']);
        });
        Schema::dropIfExists('consent_grants');
    }
};
