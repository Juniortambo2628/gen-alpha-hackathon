<?php

namespace App\Services;

use App\Models\Event;
use App\Models\LiveState;
use App\Models\Team;

/**
 * What the live wall shows right now (ROADMAP-V5 A6, DECISIONS 114): a scene the organiser picks from the
 * run-of-show controls, or "auto", which rotates through the scenes that have something to show. Spotlight and
 * Pitch show one team; Pitch has its own timer, counted by the server like the run-of-show clock.
 */
class WallStage
{
    public const SCENES = [
        'auto' => 'Auto (rotates)',
        'clock' => 'Clock',
        'progress' => 'Progress',
        'leaderboard' => 'Fun points',
        'lines' => 'Declaration lines',
        'ratings' => 'Rule ratings',
        'votes' => 'Room votes',
        'spotlight' => 'Team spotlight',
        'pitch' => 'Pitch',
        'awards' => 'Awards',
    ];

    /** Scenes that show one team. */
    public const TEAM_SCENES = ['spotlight', 'pitch'];

    public static function state(Event $event): array
    {
        $live = LiveState::for($event);
        $team = self::team($event, $live);
        $seconds = (int) $event->setting('pitch_minutes', 3) * 60;

        return [
            'scene' => array_key_exists((string) $live->wall_scene, self::SCENES) ? $live->wall_scene : 'auto',
            'team' => $team ? ['id' => $team->id, 'number' => $team->number, 'label' => $team->label()] : null,
            'pitch' => [
                'seconds' => $seconds,
                // Seconds left, from the server's clock; null before the timer starts.
                'remaining' => $live->pitch_started_at ? $seconds - (now()->getTimestamp() - $live->pitch_started_at->getTimestamp()) : null,
            ],
        ];
    }

    public static function team(Event $event, ?LiveState $live = null): ?Team
    {
        $live ??= LiveState::for($event);

        return $live->wall_team_id ? $event->teams()->find($live->wall_team_id) : null;
    }

    /**
     * Changes the scene, the team, or the pitch timer. A new team stops the pitch timer.
     *
     * @param  array{scene?: string, team_id?: ?int, pitch?: ?string}  $change
     */
    public static function set(Event $event, array $change): void
    {
        $live = LiveState::for($event);
        if (isset($change['scene'])) {
            $live->wall_scene = $change['scene'];
        }
        if (array_key_exists('team_id', $change) && $change['team_id'] !== $live->wall_team_id) {
            $live->wall_team_id = $change['team_id'];
            $live->pitch_started_at = null;
        }
        if (($change['pitch'] ?? null) === 'start') {
            $live->pitch_started_at = now();
            $live->wall_scene = 'pitch';
        } elseif (($change['pitch'] ?? null) === 'reset') {
            $live->pitch_started_at = null;
        }
        $live->save();
    }

    /** Organisers' controls: the scenes, the teams to pick from and where things stand. */
    public static function controls(Event $event): array
    {
        return [
            ...self::state($event),
            'scenes' => collect(self::SCENES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'teams' => $event->teams()->orderBy('number')->get()->map(fn (Team $t) => ['id' => $t->id, 'label' => $t->label()])->all(),
        ];
    }
}
