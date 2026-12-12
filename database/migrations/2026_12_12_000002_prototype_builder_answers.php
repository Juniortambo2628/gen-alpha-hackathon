<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DECISIONS 93: the build step is now an app and up to three screens, stored as JSON. Answers in the earlier
 * one-screen format (feature, screen, part1, part2, button, and an `app` that is a plain choice) can't be drawn
 * by the new builder, so they are removed. Nothing else in a deck changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('deck_answers')->where('step', 'build')->whereIn('field', ['feature', 'screen', 'part1', 'part2', 'button'])->delete();
        DB::table('deck_answers')->where('step', 'build')->where('field', 'app')->get(['id', 'value'])
            ->reject(fn ($a) => is_array(json_decode((string) $a->value, true)))
            ->each(fn ($a) => DB::table('deck_answers')->where('id', $a->id)->delete());
    }

    public function down(): void
    {
        // The old answers are gone; nothing to put back.
    }
};
