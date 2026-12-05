<?php

/*
| Pitch deck templates, one per stream. A new challenge needs only a new template here, no code.
| DRAFT wording: to be reviewed with Lawyers Hub (see TODO.md).
|
| Each step is one slide:
|   key      also the run-of-show unlock key (config/event.php → run_of_show → unlocks)
|   slide    the layout the renderer uses: title | quote | pair | statement | steps | impact | line
|   title    the slide's heading
|   prompt   the challenge question on the wizard screen
|   hint     shown in a dialog behind "Need a hint?"
|   example  shown after the hint (optional)
|   minutes  this step's share of its run-of-show phase (a guide, shown to the team)
|   bonus    an optional bonus challenge, shown once the step is saved (Phase D)
|   fields   what the team fills in: key, label, words (soft limit, shown to judges), kind:
|            text (default) | choice (options) | clause (one of the event's clauses)
|
| Every slide also has an optional icon from `icons` below. Teens never choose fonts, colours or images.
*/

$team = [
    'key' => 'team',
    'slide' => 'title',
    'title' => 'Our team',
    'prompt' => 'Pick a team name. No real names: choose one from the list.',
    'hint' => 'Pick a name the whole team likes. You can change it until the pitches start.',
    'minutes' => 3,
    'bonus' => 'Write your idea as a newspaper headline, in 8 words or fewer.',
    'fields' => [
        ['key' => 'name', 'label' => 'Team name', 'kind' => 'choice', 'options' => [
            'The Rule Rewriters', 'Clause Crushers', 'Fair Play Squad', 'Digital Defenders', 'The Plain Speakers',
            'Future Makers', 'Safe Space Crew', 'The Fixers', 'Voices Online', 'Code Changers', 'The Bridge Builders',
            'Bright Sparks', 'The Watchdogs', 'Next Gen Lawmakers', 'Team Tomorrow', 'The Listeners',
        ]],
    ],
];

$line = [
    'key' => 'line',
    'slide' => 'line',
    'title' => 'Our line for the declaration',
    'prompt' => 'Finish the sentence for the children\'s declaration on AI: "We ask that…"',
    'hint' => 'One sentence. Start with "We ask that". Ask for something a grown-up could actually do.',
    'example' => 'We ask that every app explains in plain words what it does with our data.',
    'minutes' => 5,
    'bonus' => 'Say your line in 10 words or fewer.',
    'fields' => [
        ['key' => 'line', 'label' => 'We ask that…', 'words' => 30],
    ],
];

return [
    // About 40 icons from lucide (already bundled). The renderer maps these names to the icons.
    'icons' => [
        'shield', 'shield-check', 'lock', 'eye', 'eye-off', 'scale', 'gavel', 'book-open', 'message-circle', 'megaphone',
        'users', 'user-check', 'baby', 'school', 'graduation-cap', 'smartphone', 'laptop', 'wifi', 'wifi-off', 'bot',
        'brain', 'lightbulb', 'sparkles', 'heart', 'hand-heart', 'handshake', 'flag', 'target', 'compass', 'map',
        'clock', 'calendar', 'bell', 'search', 'thumbs-up', 'thumbs-down', 'alert-triangle', 'check-circle', 'star', 'rocket',
        'accessibility', 'ear', 'globe',
    ],

    'protect' => [
        'label' => 'Protect: the Online Safety Bill in plain words',
        'steps' => [
            $team,
            [
                'key' => 'rule',
                'slide' => 'quote',
                'title' => 'The rule we picked',
                'prompt' => 'Which clause did your team mark worst? Say what it means in your own plain words.',
                'hint' => 'Look at your ratings: start with a red one. Explain it as if to a friend who has never read the Bill.',
                'example' => 'Clause 12 says apps must check your age and ask a parent before you join.',
                'minutes' => 7,
                'bonus' => 'Explain the rule to a 10-year-old in one sentence.',
                'fields' => [
                    ['key' => 'clause', 'label' => 'The clause', 'kind' => 'clause'],
                    ['key' => 'plain', 'label' => 'What it says, in plain words', 'words' => 30],
                ],
            ],
            [
                'key' => 'problem',
                'slide' => 'pair',
                'title' => 'Why it doesn\'t work for us',
                'prompt' => 'Who does this rule hurt, and when does it happen?',
                'hint' => 'Think of a real moment: at school, at home, on a shared phone. Think of someone different from you.',
                'example' => 'It hurts students who share a phone with their family, when they need help after school.',
                'minutes' => 15,
                'bonus' => 'Name someone this rule forgets, and fix it.',
                'fields' => [
                    ['key' => 'who', 'label' => 'Who it hurts', 'words' => 25],
                    ['key' => 'when', 'label' => 'When it happens', 'words' => 25],
                ],
            ],
            [
                'key' => 'rewrite',
                'slide' => 'statement',
                'title' => 'Our better rule',
                'prompt' => 'Rewrite the rule so it works for you. 40 words or fewer.',
                'hint' => 'Keep what was good about the old rule. Change the part that hurts. Short and clear beats long and clever.',
                'example' => 'Apps check age without keeping a copy of your ID, and a teacher or children officer can approve instead of a parent.',
                'minutes' => 13,
                'bonus' => 'Write your rule as a slogan for a poster.',
                'fields' => [
                    ['key' => 'rule', 'label' => 'Our better rule', 'words' => 40],
                ],
            ],
            [
                'key' => 'how',
                'slide' => 'steps',
                'title' => 'How it would work',
                'prompt' => 'Explain your rule in three steps. Who does what?',
                'hint' => 'Step 1 is what happens first. Use names of roles, like "the app", "the school" or "the child". Not real names.',
                'example' => '1. The app asks your age. 2. It checks with a one-time code. 3. It forgets the code straight away.',
                'minutes' => 12,
                'bonus' => 'What would a phone company say? Answer them.',
                'fields' => [
                    ['key' => 'step1', 'label' => 'Step 1', 'words' => 15],
                    ['key' => 'step2', 'label' => 'Step 2', 'words' => 15],
                    ['key' => 'step3', 'label' => 'Step 3', 'words' => 15],
                ],
            ],
            [
                'key' => 'impact',
                'slide' => 'impact',
                'title' => 'What changes',
                'prompt' => 'What would be better because of your rule? And what could go wrong, and how would you fix it?',
                'hint' => 'Every good idea has a risk. Judges like teams that spot their own risk and fix it.',
                'example' => 'More teens report problems. Risk: fake reports. Fix: a quick check by a trained adult.',
                'minutes' => 10,
                'bonus' => 'Swap seats: what would a younger student change?',
                'fields' => [
                    ['key' => 'impact', 'label' => 'What gets better', 'words' => 25],
                    ['key' => 'risk', 'label' => 'One risk', 'words' => 20],
                    ['key' => 'fix', 'label' => 'How we would fix it', 'words' => 20],
                ],
            ],
            $line,
        ],
    ],

    'participate' => [
        'label' => 'Participate: who gets asked, and when?',
        'steps' => [
            $team,
            [
                'key' => 'rule',
                'slide' => 'quote',
                'title' => 'The decision',
                'prompt' => 'Your school wants an AI homework helper. Which moment matters most for asking students?',
                'hint' => 'Before the school chooses, during a trial, or after it starts? Pick the one where students are most often left out.',
                'minutes' => 7,
                'bonus' => 'Explain the decision to a 10-year-old in one sentence.',
                'fields' => [
                    ['key' => 'moment', 'label' => 'The moment', 'kind' => 'choice', 'options' => [
                        'Before the school chooses', 'During a trial', 'After it starts',
                    ]],
                    ['key' => 'plain', 'label' => 'Who decides today, in plain words', 'words' => 30],
                ],
            ],
            [
                'key' => 'problem',
                'slide' => 'pair',
                'title' => 'Who gets left out',
                'prompt' => 'Which students don\'t get heard, and why?',
                'hint' => 'Think about younger students, students with disabilities and students without their own device.',
                'example' => 'Students without a phone miss online surveys, because the school only asks online.',
                'minutes' => 15,
                'bonus' => 'Name someone this plan forgets, and fix it.',
                'fields' => [
                    ['key' => 'who', 'label' => 'Who is left out', 'words' => 25],
                    ['key' => 'when', 'label' => 'Why they miss out', 'words' => 25],
                ],
            ],
            [
                'key' => 'rewrite',
                'slide' => 'statement',
                'title' => 'Our way to ask students',
                'prompt' => 'Describe your way to make sure every student is heard. 40 words or fewer.',
                'hint' => 'It should work without a phone, for a younger student, and for a student who can\'t see or hear well.',
                'minutes' => 13,
                'bonus' => 'Write your idea as a slogan for a poster.',
                'fields' => [
                    ['key' => 'rule', 'label' => 'Our idea', 'words' => 40],
                ],
            ],
            [
                'key' => 'how',
                'slide' => 'steps',
                'title' => 'How it would work',
                'prompt' => 'Three steps: before the school chooses, during the trial, and after it starts.',
                'hint' => 'Say who does what at each step: "the class rep", "the head teacher", "every student".',
                'minutes' => 12,
                'bonus' => 'What would a busy head teacher say? Answer them.',
                'fields' => [
                    ['key' => 'step1', 'label' => 'Before', 'words' => 15],
                    ['key' => 'step2', 'label' => 'During the trial', 'words' => 15],
                    ['key' => 'step3', 'label' => 'After', 'words' => 15],
                ],
            ],
            [
                'key' => 'impact',
                'slide' => 'impact',
                'title' => 'What changes',
                'prompt' => 'What would be better because of your idea? What could go wrong, and how would you fix it?',
                'hint' => 'Every good idea has a risk. Judges like teams that spot their own risk and fix it.',
                'minutes' => 10,
                'bonus' => 'Swap seats: what would a younger student change?',
                'fields' => [
                    ['key' => 'impact', 'label' => 'What gets better', 'words' => 25],
                    ['key' => 'risk', 'label' => 'One risk', 'words' => 20],
                    ['key' => 'fix', 'label' => 'How we would fix it', 'words' => 20],
                ],
            ],
            $line,
        ],
    ],
    /*
    | Calibration (Phase E): one made-up Protect deck every judge scores before the pitches, so the panel can
    | compare and align. It is never a real team and never counts. "@clause" means the event's first clause.
    | One answer is deliberately over its word limit, so judges see how limits show up.
    */
    'calibration' => [
        'stream' => 'protect',
        'label' => 'Practice deck',
        'answers' => [
            'team' => ['name' => 'Practice deck', '_icon' => 'users'],
            'rule' => ['clause' => '@clause', 'plain' => 'Apps must check how risky they are for children every year.', '_icon' => 'shield'],
            'problem' => ['who' => 'Students in schools with no counsellor to report to.', 'when' => 'When something goes wrong at night and nobody at school is there.'],
            'rewrite' => ['rule' => 'Every single year, every app that children use must check the risks for children, and the company must also ask children themselves what feels risky to them, in schools and online, and then publish everything they found in words that a twelve-year-old understands.'],
            'how' => ['step1' => 'Each school picks two student reps to answer the survey.', 'step2' => 'The app company meets the reps once a term.', 'step3' => 'The results go up on the school notice board.'],
            'impact' => ['impact' => 'Companies hear about risks from children before harm happens.', 'risk' => 'Only confident students answer.', 'fix' => 'Reps collect answers anonymously from their whole class.'],
            'line' => ['line' => 'We ask to be asked about the risks we face.'],
        ],
    ],
];
