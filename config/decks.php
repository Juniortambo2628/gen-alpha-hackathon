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

// Building blocks for the prototype screen (the 'prototype' slide draws each with its own icon).
$parts = [
    'Checks your age without keeping your ID', 'Warns you before you share', 'Hides your location',
    'Lets you choose a trusted adult to alert', 'Explains what is happening in plain words', 'Is private unless you choose',
    'Asks before using your data', 'Shows who can see your post', 'Checks if a picture is fake', 'Reminds you to take a break',
    'Lets you block and mute', 'Sends the report to a real person',
];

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

    /*
    | The one challenge every team takes (owner's request, 12 Dec): online safety and the law, broader than the
    | Online Safety Bill alone. Each team writes the rule it thinks the law needs (the Protect half), plans how
    | children help shape it (the Participate half), and builds a phone-screen prototype that shows the rule
    | working. Legal judges score the rule, tech judges score the build (config/event.php → criteria).
    */
    'shape' => [
        'label' => 'Shape the law: keeping children safe online',
        'question' => 'How should the law keep children safe online, and how can children help shape it?',
        'steps' => [
            $team,
            [
                'key' => 'problem',
                'slide' => 'quote',
                'title' => 'The problem we picked',
                'prompt' => 'Which online harm will your team tackle? Tell a real moment when it happens, and who it hurts.',
                'hint' => 'Think of something that happens to people your age: at school, at home, in a game or a group. Use roles like "a student" or "a younger brother", never real names.',
                'example' => 'A student shares a photo in a class group, and someone edits it into a fake that spreads overnight.',
                'minutes' => 10,
                'bonus' => 'Explain the problem to a 9-year-old in one sentence.',
                'fields' => [
                    ['key' => 'harm', 'label' => 'The online harm', 'kind' => 'choice', 'options' => [
                        'Bullying and mean messages', 'Strangers who want to meet or chat', 'Scams and fake offers',
                        'Harmful or scary content', 'Our photos and data shared without asking', 'Fake pictures and AI tricks',
                        'Apps that keep us hooked', 'Something else',
                    ]],
                    ['key' => 'story', 'label' => 'A real moment, and who it hurts', 'words' => 35],
                ],
            ],
            [
                'key' => 'rule',
                'slide' => 'quote',
                'title' => 'Our rule for the law',
                'prompt' => 'Write the rule you think the law should have. Who must do what? 40 words or fewer.',
                'hint' => 'A good rule names who must act (an app, a school, the government) and what they must do. Look at the rules you rated this morning: keep what works and fix what does not.',
                'example' => 'Apps must let children report a fake picture of them in two taps, and remove it within one day.',
                'minutes' => 20,
                'bonus' => 'Write your rule as a slogan for a poster.',
                'fields' => [
                    ['key' => 'who', 'label' => 'Who must follow it', 'kind' => 'choice', 'options' => [
                        'Apps and tech companies', 'Schools', 'Parents and carers', 'The government', 'Everyone online',
                    ]],
                    ['key' => 'rule', 'label' => 'The law should say…', 'words' => 40],
                ],
            ],
            [
                'key' => 'build',
                'slide' => 'prototype',
                'title' => 'Our prototype',
                'prompt' => 'Build the phone screen that shows your rule working. Pick the app, name your safety feature, and choose what it does.',
                'hint' => 'Imagine a child using the app at the exact moment of your problem. What do they see? What can they tap? Your mentor can help you test it: read the screen aloud to someone younger.',
                'example' => 'Feature: "Fake Photo Alarm". Screen: "This picture of you may be edited. Do you want it taken down?" Button: "Take it down".',
                'minutes' => 35,
                'bonus' => 'Test it: read your screen to someone younger. What did they not understand? Fix it.',
                'fields' => [
                    ['key' => 'app', 'label' => 'The app', 'kind' => 'choice', 'options' => [
                        'A social app', 'A game', 'A video app', 'A chat app', 'A school app', 'An AI chatbot', 'A shopping app',
                    ]],
                    ['key' => 'feature', 'label' => 'Name of our safety feature', 'words' => 6],
                    ['key' => 'screen', 'label' => 'What the screen says to the child', 'words' => 30],
                    ['key' => 'part1', 'label' => 'It also…', 'kind' => 'choice', 'options' => $parts],
                    ['key' => 'part2', 'label' => 'And…', 'kind' => 'choice', 'options' => $parts],
                    ['key' => 'button', 'label' => 'The main button says', 'kind' => 'choice', 'options' => [
                        'Report it', 'Block them', 'Take it down', 'Ask a trusted adult', 'Not now', 'Explain this to me',
                        'Keep it private', 'Take a break',
                    ]],
                ],
            ],
            [
                'key' => 'voice',
                'slide' => 'steps',
                'title' => 'How children help shape it',
                'prompt' => 'Lawmakers should hear from children. How would children have a say on your rule? Three steps.',
                'hint' => 'Think about younger children, children without a phone, and children who cannot see or hear well. Say who does what: "the class rep", "the lawmaker", "every student".',
                'example' => '1. Schools hold a class vote on the draft rule. 2. Children test the app feature for a month. 3. A children\'s panel checks it every year.',
                'minutes' => 10,
                'bonus' => 'Who would be left out of your plan? Fix it.',
                'fields' => [
                    ['key' => 'step1', 'label' => 'Before the law is made', 'words' => 15],
                    ['key' => 'step2', 'label' => 'While it is tested', 'words' => 15],
                    ['key' => 'step3', 'label' => 'After it starts', 'words' => 15],
                ],
            ],
            [
                'key' => 'impact',
                'slide' => 'impact',
                'title' => 'What changes',
                'prompt' => 'What would be better because of your rule and your prototype? What could go wrong, and how would you fix it?',
                'hint' => 'Every good idea has a risk. Judges like teams that spot their own risk and fix it.',
                'example' => 'Fake pictures come down fast. Risk: people report real photos to bully someone. Fix: a trained person checks each report.',
                'minutes' => 5,
                'bonus' => 'What would a phone company say? Answer them.',
                'fields' => [
                    ['key' => 'impact', 'label' => 'What gets better', 'words' => 25],
                    ['key' => 'risk', 'label' => 'One risk', 'words' => 20],
                    ['key' => 'fix', 'label' => 'How we would fix it', 'words' => 20],
                ],
            ],
            $line,
        ],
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
    | Calibration (Phase E): one made-up deck every judge scores first, so the panel can compare and align.
    | It is never a real team and never counts. "@clause" means the event's first clause.
    | One answer (the first step of children's say) is deliberately over its word limit, so judges see how limits show up.
    */
    'calibration' => [
        'stream' => 'shape',
        'label' => 'Practice deck',
        'answers' => [
            'team' => ['name' => 'Practice deck', '_icon' => 'users'],
            'problem' => ['harm' => 'Strangers who want to meet or chat', 'story' => 'A student gets friendly messages in a game from someone who says they are 14, and is asked to move to a private chat.', '_icon' => 'message-circle'],
            'rule' => ['who' => 'Apps and tech companies', 'rule' => 'Games must stop adults they cannot verify from sending private messages to children, and must show children a clear warning before any private chat starts.'],
            'build' => ['app' => 'A game', 'feature' => 'Stranger Check', 'screen' => 'This player is not on your friends list and their age is not checked. Do you want to chat?', 'part1' => 'Lets you choose a trusted adult to alert', 'part2' => 'Lets you block and mute', 'button' => 'Ask a trusted adult'],
            'voice' => ['step1' => 'Every school sends two student reps to a hearing on the draft rule, which takes far too long.', 'step2' => 'Children test the warning in three popular games.', 'step3' => 'A children\'s panel reviews reports every year.'],
            'impact' => ['impact' => 'Fewer children move to private chats with strangers.', 'risk' => 'Children ignore the warning.', 'fix' => 'Children write the warning words themselves.'],
            'line' => ['line' => 'We ask that games check who is talking to us before they can message us.'],
        ],
    ],
];
