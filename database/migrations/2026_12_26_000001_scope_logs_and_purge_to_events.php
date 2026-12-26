<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which event a message and an audit entry belong to, and when an event's personal data was deleted (DECISIONS 133).
 * What is already stored gets its event from the registration it is about, else from the staff member's only
 * organisation, else the install's own event, which was the only one until organisations could sign up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $t) => $t->timestamp('purged_at')->nullable());
        Schema::table('outbound_messages', fn (Blueprint $t) => $t->foreignId('event_id')->nullable()->after('id')->constrained()->cascadeOnDelete());
        Schema::table('audit_logs', fn (Blueprint $t) => $t->foreignId('event_id')->nullable()->after('id')->constrained()->nullOnDelete());

        $own = DB::table('events')->where('slug', config('event.slug'))->value('id') ?? DB::table('events')->min('id');
        if ($own === null) {
            return;
        }

        foreach (DB::table('events')->pluck('id') as $event) {
            DB::table('outbound_messages')
                ->whereIn('registration_id', DB::table('registrations')->select('id')->where('event_id', $event))
                ->update(['event_id' => $event]);
        }
        // Newest event per organisation: enough to say whose entry it is.
        $newest = DB::table('events')->selectRaw('organisation_id, max(id) as id')->groupBy('organisation_id')->pluck('id', 'organisation_id');
        $ownOrganisation = DB::table('events')->where('id', $own)->value('organisation_id');
        foreach (DB::table('staff_roles')->get(['user_id', 'organisation_id'])->groupBy('user_id') as $user => $roles) {
            $organisations = $roles->pluck('organisation_id')->unique();
            if ($organisations->count() === 1 && $organisations->first() != $ownOrganisation && isset($newest[$organisations->first()])) {
                DB::table('audit_logs')->where('user_id', $user)->update(['event_id' => $newest[$organisations->first()]]);
            }
        }
        DB::table('outbound_messages')->whereNull('event_id')->update(['event_id' => $own]);
        DB::table('audit_logs')->whereNull('event_id')->update(['event_id' => $own]);
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $t) => $t->dropConstrainedForeignId('event_id'));
        Schema::table('outbound_messages', fn (Blueprint $t) => $t->dropConstrainedForeignId('event_id'));
        Schema::table('events', fn (Blueprint $t) => $t->dropColumn('purged_at'));
    }
};
