<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenancy, stage 4 (ROADMAP-V5 B1, DECISIONS 120): a staff role belongs to an organisation or to one of its events,
 * not to the login. Organisers and the Safeguarding Lead hold theirs across the organisation; judges and mentors
 * hold theirs for one event. The role each login had moves across, so nothing changes for the people using the site.
 */
return new class extends Migration
{
    private const ORGANISATION_WIDE = ['organiser', 'safeguarding_lead'];

    public function up(): void
    {
        Schema::create('staff_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->cascadeOnDelete(); // null: every event of the organisation
            $table->string('role', 32);
            $table->timestamps();
            $table->unique(['user_id', 'organisation_id', 'event_id']);
            $table->index(['organisation_id', 'event_id', 'role']);
        });

        $events = DB::table('events')->whereNotNull('organisation_id')->get(['id', 'organisation_id']);
        $organisations = $events->pluck('organisation_id')->unique();
        $now = now();
        foreach (DB::table('users')->whereNotNull('role')->get(['id', 'role']) as $user) {
            $rows = in_array($user->role, self::ORGANISATION_WIDE, true)
                ? $organisations->map(fn ($org) => ['organisation_id' => $org, 'event_id' => null])
                : $events->map(fn ($e) => ['organisation_id' => $e->organisation_id, 'event_id' => $e->id]);
            foreach ($rows as $row) {
                DB::table('staff_roles')->insert($row + ['user_id' => $user->id, 'role' => $user->role, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default('organiser')->index()->after('password');
        });
        // Back to one role per login: the organisation-wide one if there is one, else any event's.
        $seen = [];
        foreach (DB::table('staff_roles')->orderByRaw('event_id is not null')->orderBy('id')->get() as $row) {
            if (! isset($seen[$row->user_id])) {
                $seen[$row->user_id] = true;
                DB::table('users')->where('id', $row->user_id)->update(['role' => $row->role]);
            }
        }
        Schema::dropIfExists('staff_roles');
    }
};
