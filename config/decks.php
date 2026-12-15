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
|            text (default) | choice (options) | clause (one of the event's clauses) | link (one web address)
|            app (the prototype's name, feature, kind, theme and logo) | screen (one prototype screen of blocks)
|            optional: true lets the step count as done without it
|
| Every slide also has an optional icon from `icons` below. Teens never choose fonts, colours or images.
*/

$team = [
    'key' => 'team',
    'slide' => 'title',
    'title' => 'Our team',
    'prompt' => 'Pick a team name from the list, or make up your own. No real people\'s names.',
    'hint' => 'Pick a name the whole team likes. You can change it until the pitches start.',
    'minutes' => 3,
    'bonus' => 'Write your idea as a newspaper headline, in 8 words or fewer.',
    'fields' => [
        // custom: the team may type its own name instead (DECISIONS 107), up to custom_chars characters.
        ['key' => 'name', 'label' => 'Team name', 'kind' => 'choice', 'custom' => true, 'custom_chars' => 30, 'options' => [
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
    /*
    | The prototype builder (the 'build' step). Teams name their app and safety feature, pick its kind, a colour
    | theme and a logo, then compose up to three screens from these blocks. Buttons can link to another screen,
    | so the prototype can be tapped through. Pictures are icons from the list below: no uploads.
    */
    'prototype' => [
        'types' => ['A social app', 'A game', 'A video app', 'A chat app', 'A school app', 'An AI chatbot', 'A shopping app', 'A phone setting'],
        'themes' => [
            'ocean' => ['label' => 'Ocean', 'color' => '#006D99'],
            'forest' => ['label' => 'Forest', 'color' => '#187A4F'],
            'sunset' => ['label' => 'Sunset', 'color' => '#C2410C'],
            'berry' => ['label' => 'Berry', 'color' => '#9D174D'],
            'violet' => ['label' => 'Violet', 'color' => '#6D28D9'],
            'night' => ['label' => 'Night', 'color' => '#002C3E'],
        ],
        'blocks' => [
            'heading' => 'Heading',
            'text' => 'Text',
            'alert' => 'Warning',
            'message' => 'Message bubble',
            'toggle' => 'Switch',
            'choice' => 'Question',
            'checklist' => 'Checklist',
            'picture' => 'Picture',
            'timer' => 'Break timer',
            'button' => 'Button',
        ],
        'max_blocks' => 7,
        'screens' => 3,

        /*
        | Starter screens a team can begin from (DECISIONS 94). Each fills an empty screen with blocks the team
        | then rewrites: words in brackets are prompts to replace. `screen` is the screen it suits best (1 the
        | moment it happens, 2 the feature steps in, 3 what happens next). A button's `to` is 'next' or 'first',
        | turned into a screen number when the starter is used, so it works on any screen.
        */
        'starters' => [
            ['key' => 'message', 'screen' => 1, 'label' => 'A message arrives', 'title' => 'New message', 'blocks' => [
                ['type' => 'message', 'from' => '(Who is it from?)', 'text' => '(What does the message say?)'],
                ['type' => 'button', 'text' => 'Open it', 'to' => 'next'],
                ['type' => 'button', 'text' => 'Ignore', 'style' => 'plain'],
            ]],
            ['key' => 'posted', 'screen' => 1, 'label' => 'Something about me is posted', 'title' => 'Your feed', 'blocks' => [
                ['type' => 'alert', 'text' => '(What was posted about your user?)'],
                ['type' => 'picture', 'icon' => 'eye', 'text' => '(Who can see it?)'],
                ['type' => 'button', 'text' => 'What can I do?', 'to' => 'next'],
            ]],
            ['key' => 'scrolling', 'screen' => 1, 'label' => 'Too long online', 'title' => 'Still watching?', 'blocks' => [
                ['type' => 'heading', 'text' => '(What has your user been doing?)'],
                ['type' => 'text', 'text' => '(How long, and what happens if they keep going?)'],
                ['type' => 'button', 'text' => 'Keep going', 'style' => 'plain', 'to' => 'next'],
            ]],
            ['key' => 'warning', 'screen' => 2, 'label' => 'Warning with choices', 'title' => '(Your feature\'s name)', 'blocks' => [
                ['type' => 'alert', 'text' => '(The warning, in words your user understands)'],
                ['type' => 'choice', 'text' => 'What do you want to do?', 'options' => ['(Choice 1)', '(Choice 2)', '(Choice 3)']],
                ['type' => 'button', 'text' => 'Done', 'to' => 'next'],
            ]],
            ['key' => 'adult', 'screen' => 2, 'label' => 'Ask a trusted adult', 'title' => '(Your feature\'s name)', 'blocks' => [
                ['type' => 'heading', 'text' => 'You do not have to deal with this alone'],
                ['type' => 'text', 'text' => '(What does the trusted adult see, and what stays private?)'],
                ['type' => 'toggle', 'text' => 'Tell my trusted adult', 'on' => true],
                ['type' => 'button', 'text' => 'Send', 'to' => 'next'],
            ]],
            ['key' => 'privacy', 'screen' => 2, 'label' => 'Privacy check', 'title' => '(Your feature\'s name)', 'blocks' => [
                ['type' => 'heading', 'text' => 'Before you share'],
                ['type' => 'checklist', 'items' => ['(Who can see it?)', '(Does it show where you are?)', '(Would you be OK if it spread?)']],
                ['type' => 'button', 'text' => 'Share', 'to' => 'next'],
                ['type' => 'button', 'text' => 'Change who sees it', 'style' => 'plain'],
            ]],
            ['key' => 'break', 'screen' => 2, 'label' => 'Take a break', 'title' => '(Your feature\'s name)', 'blocks' => [
                ['type' => 'picture', 'icon' => 'clock', 'text' => '(Why a break helps your user)'],
                ['type' => 'timer', 'text' => 'Break', 'minutes' => 10],
                ['type' => 'button', 'text' => 'Start my break', 'to' => 'next'],
            ]],
            ['key' => 'done', 'screen' => 3, 'label' => 'All sorted', 'title' => 'Done', 'blocks' => [
                ['type' => 'picture', 'icon' => 'check-circle', 'text' => '(What just happened?)'],
                ['type' => 'text', 'text' => '(What happens next, and who checks it?)'],
                ['type' => 'button', 'text' => 'Back to the start', 'to' => 'first'],
            ]],
            ['key' => 'help', 'screen' => 3, 'label' => 'Get help', 'title' => 'Help is here', 'blocks' => [
                ['type' => 'heading', 'text' => '(Who can help?)'],
                ['type' => 'checklist', 'items' => ['(Help option 1)', '(Help option 2)', '(Help option 3)']],
                ['type' => 'toggle', 'text' => 'Let me know what happens', 'on' => false],
                ['type' => 'button', 'text' => 'Back to the start', 'style' => 'plain', 'to' => 'first'],
            ]],
        ],
    ],

    /*
    | Each team designs for its own made-up user (by team number), so no two teams build the same app.
    | Invented, never a real child. `twist` is the design challenge judges look for.
    */
    'personas' => [
        ['who' => 'A 9-year-old who borrows a parent\'s phone to play games', 'twist' => 'Cannot read long sentences yet: use pictures and five words or fewer.'],
        ['who' => 'A 14-year-old who shares one family tablet with three siblings', 'twist' => 'Everyone uses the same device: keep their things private from the others.'],
        ['who' => 'A 12-year-old who reads Kiswahili better than English', 'twist' => 'Your screens must work in Kiswahili and English.'],
        ['who' => 'A 10-year-old who is blind and uses a screen reader', 'twist' => 'Every block must make sense read aloud, in order, with no pictures needed.'],
        ['who' => 'A 16-year-old who streams games live to strangers', 'twist' => 'They want an audience: keep them safe without stopping the stream.'],
        ['who' => 'A 13-year-old who has just moved to a new country', 'twist' => 'They do not know who to ask for help here yet.'],
        ['who' => 'An 11-year-old who uses an AI chatbot for homework', 'twist' => 'The chatbot feels like a friend: show what it should and should not do.'],
        ['who' => 'A 15-year-old who sells crafts on social media', 'twist' => 'They need strangers to contact them to sell: protect them without losing customers.'],
        ['who' => 'A 12-year-old in a rural area with internet only at school', 'twist' => 'Works offline most of the time: what happens when the signal comes back?'],
        ['who' => 'An 8-year-old who watches cartoons on a video app', 'twist' => 'They tap whatever comes next: design for a child who cannot read yet.'],
        ['who' => 'A 15-year-old who is deaf and chats by text and video', 'twist' => 'No sounds: every warning must be seen or felt.'],
        ['who' => 'A 17-year-old with a part-time online job', 'twist' => 'They are nearly an adult: what should change, and what should not, on their 18th birthday?'],
    ],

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
                'prompt' => 'Build the app that shows your rule working, for your team\'s user. Name it, pick its look, then make two or three screens from blocks. Link buttons to screens so judges can tap through it.',
                'hint' => 'Screen 1: the moment your problem happens to your user. Screen 2: your safety feature steps in. Screen 3: what happens next. Remember your user\'s design challenge. Tap "Try it" and let a teammate use it without help: where did they get stuck?',
                'example' => 'App "PlaySafe", feature "Stranger Check". Screen 1: a message bubble from an unknown player and a button "Open chat" that goes to screen 2. Screen 2: a warning "We could not check this player\'s age", a switch "Tell my trusted adult", and buttons "Block them" and "Chat anyway".',
                'minutes' => 35,
                'bonus' => 'Test it: read your screen to someone younger. What did they not understand? Fix it.',
                'fields' => [
                    ['key' => 'app', 'label' => 'Our app', 'kind' => 'app'],
                    ['key' => 'screen1', 'label' => 'Screen 1', 'kind' => 'screen'],
                    ['key' => 'screen2', 'label' => 'Screen 2', 'kind' => 'screen'],
                    ['key' => 'screen3', 'label' => 'Screen 3', 'kind' => 'screen', 'optional' => true],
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
            'build' => [
                'app' => ['name' => 'PlaySafe', 'feature' => 'Stranger Check', 'type' => 'A game', 'theme' => 'ocean', 'logo' => 'shield-check'],
                'screen1' => ['title' => 'Game chat', 'blocks' => [
                    ['type' => 'message', 'from' => 'Player 7781', 'text' => 'hey ur good at this! add me on private chat?'],
                    ['type' => 'button', 'text' => 'Open chat', 'to' => 2],
                    ['type' => 'button', 'text' => 'Ignore', 'style' => 'plain'],
                ]],
                'screen2' => ['title' => 'Stranger Check', 'blocks' => [
                    ['type' => 'alert', 'text' => 'We could not check this player\'s age. They are not on your friends list.'],
                    ['type' => 'toggle', 'text' => 'Tell my trusted adult', 'on' => true],
                    ['type' => 'button', 'text' => 'Block them', 'to' => 3],
                    ['type' => 'button', 'text' => 'Chat anyway', 'style' => 'plain'],
                ]],
                'screen3' => ['title' => 'Blocked', 'blocks' => [
                    ['type' => 'picture', 'icon' => 'check-circle', 'text' => 'Blocked. You did the right thing.'],
                    ['type' => 'text', 'text' => 'Your trusted adult gets a message. They cannot read your chats.'],
                    ['type' => 'button', 'text' => 'Back to the game', 'to' => 1],
                ]],
            ],
            'voice' => ['step1' => 'Every school sends two student reps to a hearing on the draft rule, which takes far too long.', 'step2' => 'Children test the warning in three popular games.', 'step3' => 'A children\'s panel reviews reports every year.'],
            'impact' => ['impact' => 'Fewer children move to private chats with strangers.', 'risk' => 'Children ignore the warning.', 'fix' => 'Children write the warning words themselves.'],
            'line' => ['line' => 'We ask that games check who is talking to us before they can message us.'],
        ],
    ],
];
