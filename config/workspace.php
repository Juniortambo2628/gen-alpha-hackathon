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

    // Fun points: a separate award from judging. Given when a mentor or organiser ticks a bonus.
    'bonus_points' => ['step' => 10, 'lightning' => 5],
    'bonus_max' => 200, // characters

    // Lightning bonuses the organiser can fire from Run of show. Fixed prompts only: no free text to teens.
    'lightning_seconds' => 60,
    'lightning_prompts' => [
        'feel' => 'One word for how your rule feels.',
        'emoji' => 'Describe your idea in three emojis.',
        'parent' => 'A parent says your rule is too strict. Answer them in one sentence.',
        'company' => 'A phone company says your rule costs too much. Answer them in one sentence.',
        'younger' => 'How would you explain your idea to a 9-year-old?',
        'title' => 'Give your idea a newspaper headline.',
        'forgot' => 'Who might your rule forget? Name them (not a real person).',
        'future' => 'One sentence to the policymakers of 2030.',
    ],

    // Badges come from data, never from a person choosing (except the bonus ticks behind Bonus Hunter).
    'badges' => [
        'on_the_clock' => ['label' => 'On the Clock', 'description' => 'Every deck step done inside its time'],
        'everyones_voice' => ['label' => "Everyone's Voice", 'description' => 'Every team member added at least one idea card'],
        'plain_words' => ['label' => 'Plain Words', 'description' => 'Every answer within its word limit'],
        'bonus_hunter' => ['label' => 'Bonus Hunter', 'description' => 'Every bonus challenge done'],
        'remix' => ['label' => 'Remix', 'description' => "Built on another team's idea"],
    ],

    // Anonymous feedback at the end (Phase H): fixed questions on one 1-5 scale, plus one optional
    // comment an organiser approves before it reaches Results or the hand-over. Opens from this phase on.
    'feedback' => [
        'from' => 'close',
        'questions' => [
            'enjoy' => 'How much did you enjoy today?',
            'heard' => 'Did you feel your ideas were listened to?',
            'learned' => 'How much did you learn about how rules on AI are made?',
            'easy' => 'How easy were the app and the instructions to follow?',
            'again' => 'Would you take part in something like this again?',
        ],
        'scale' => ['Not at all', 'A little', 'Somewhat', 'Quite a lot', 'Very much'],
        'comment_max' => 280,
    ],

    // The word filter flags (never blocks) these for the organiser. Keep the list short and obvious.
    'flag_words' => ['idiot', 'stupid', 'shit', 'fuck', 'bitch', 'damn', 'kill', 'hate', 'sex', 'whatsapp', 'instagram', 'tiktok', 'snapchat', 'facebook'],
];
