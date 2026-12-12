<?php

use App\Models\Event;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's request, 12 Dec (DECISIONS 90): one challenge for every team, five teams shortlisted to pitch,
 * and judges who score through a lens (law or tech).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scores', function (Blueprint $table) {
            // 'deck' (every team, before the shortlist) or 'pitch' (the shortlisted teams, live).
            $table->string('round', 10)->default('deck')->after('user_id');
            $table->unique(['team_id', 'user_id', 'round']);
        });
        Schema::table('scores', function (Blueprint $table) {
            $table->dropUnique(['team_id', 'user_id']);
        });
        Schema::table('teams', function (Blueprint $table) {
            $table->timestamp('shortlisted_at')->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            // Judges only: 'law' or 'tech'; null scores every criterion.
            $table->string('judge_lens', 10)->nullable();
            $table->timestamp('onboarded_at')->nullable();
        });

        // Every team takes the one challenge. Answers to boxes the new deck no longer has are dropped.
        $tpl = config('decks.shape');
        $keep = [];
        foreach ($tpl['steps'] as $step) {
            foreach ($step['fields'] as $f) {
                $keep[] = $step['key'].'.'.$f['key'];
            }
            $keep[] = $step['key'].'._icon';
        }
        $teams = DB::table('teams')->where('stream', '!=', 'shape')->pluck('id');
        if ($teams->isNotEmpty()) {
            DB::table('deck_answers')->whereIn('team_id', $teams)->get(['id', 'step', 'field'])
                ->reject(fn ($a) => in_array($a->step.'.'.$a->field, $keep, true))
                ->each(fn ($a) => DB::table('deck_answers')->where('id', $a->id)->delete());
            DB::table('teams')->whereIn('id', $teams)->update(['stream' => 'shape']);
        }

        // Organisers' saved changes to the old criteria, run of show and pitch count would hide the new ones.
        foreach (Event::query()->get() as $event) {
            $overrides = $event->overrides ?? [];
            unset($overrides['criteria'], $overrides['run_of_show'], $overrides['pitch_count']);
            $event->applyOverrides($overrides);
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['judge_lens', 'onboarded_at']));
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn('shortlisted_at'));
        Schema::table('scores', function (Blueprint $table) {
            $table->unique(['team_id', 'user_id']);
        });
        Schema::table('scores', function (Blueprint $table) {
            $table->dropUnique(['team_id', 'user_id', 'round']);
            $table->dropColumn('round');
        });
    }
};
