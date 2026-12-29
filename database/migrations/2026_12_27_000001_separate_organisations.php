<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** A wall link for each event, staff invitations, and paid time that waits its turn (DECISIONS 134). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('wall_token', 64)->nullable()->unique();
        });
        // The install's own event keeps the link it has (WALL_TOKEN); every other event gets one of its own.
        $own = DB::table('events')->where('slug', config('event.slug'))->value('id') ?? DB::table('events')->min('id');
        foreach (DB::table('events')->pluck('id') as $id) {
            $token = $id === $own ? (string) config('genalpha.wall_token') : '';
            DB::table('events')->where('id', $id)->update(['wall_token' => $token !== '' ? mb_substr($token, 0, 64) : Str::random(32)]);
        }

        Schema::create('staff_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role', 32);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });

        Schema::create('plan_queue', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->integer('position');
            $table->string('plan', 24);
            $table->string('period', 8)->nullable();
            $table->unsignedBigInteger('seconds');
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('seconds')->nullable(); // how much plan time it bought
            $table->timestamp('refunded_at')->nullable();
        });
        // What past payments bought: a month or a year back from the day they run to.
        foreach (DB::table('payments')->where('status', 'paid')->whereNotNull('covers_until')->get() as $p) {
            $until = Carbon::parse($p->covers_until);
            $from = $p->period === 'yearly' ? $until->copy()->subYearNoOverflow() : $until->copy()->subMonthNoOverflow();
            DB::table('payments')->where('id', $p->id)->update(['seconds' => (int) $from->diffInSeconds($until)]);
        }
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['seconds', 'refunded_at']));
        Schema::dropIfExists('plan_queue');
        Schema::dropIfExists('staff_invitations');
        Schema::table('events', function (Blueprint $table) {
            $table->dropUnique(['wall_token']);
            $table->dropColumn('wall_token');
        });
    }
};
