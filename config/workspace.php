<?php

/*
| Team workspace settings. Mentors can only send these fixed nudges: there is no free-text channel
| between adults and teens.
*/

return [
    'card_max' => 140,
    'cards_per_team' => 200,
    'votes_per_member' => 3,
    'lock_seconds' => 10, // "T-0042 is typing" lasts this long unless renewed
    'nudge_seconds' => 120, // how long a nudge shows on the team's screens

    'nudges' => [
        'hint' => 'Look at the hint for this step.',
        'timer' => 'Check the timer.',
        'everyone' => 'Make sure everyone has added a card.',
        'vote' => 'Time to vote on your best ideas.',
        'shorter' => 'Try saying it in fewer words.',
        'great' => 'Great work, keep going!',
    ],

    // The word filter flags (never blocks) these for the organiser. Keep the list short and obvious.
    'flag_words' => ['idiot', 'stupid', 'shit', 'fuck', 'bitch', 'damn', 'kill', 'hate', 'sex', 'whatsapp', 'instagram', 'tiktok', 'snapchat', 'facebook'],
];
