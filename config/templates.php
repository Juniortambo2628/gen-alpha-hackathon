<?php

/*
| Event templates beyond GenAlpha (ROADMAP-V5 B3 stage 5, DECISIONS 130). Each is a set of settings on top of
| config/event.php, in the same shape organisers' overrides take: tracks, the deck steps (deliverables), the run of show,
| the judging criteria and panels, how teams are made, and consent. GenAlpha's own content (the Online Safety Bill
| clauses, its personas and practice deck, its ticket) is switched off, so a new event starts clean.
| The basics (name, date, venue, audience, capacity, contact) come from the new-event form.
*/

$team = fn (array $names) => [
    'key' => 'team',
    'slide' => 'title',
    'title' => 'Our team',
    'prompt' => 'Pick a team name from the list, or make up your own. No real people\'s names.',
    'hint' => 'Pick a name the whole team likes. You can change it until the pitches start.',
    'minutes' => 3,
    'fields' => [
        ['key' => 'name', 'label' => 'Team name', 'kind' => 'choice', 'custom' => true, 'custom_chars' => 30, 'options' => $names],
    ],
];

// What every template leaves out of GenAlpha's pack.
$clean = [
    'ticket_note' => '',
    'ticket_url' => null,
    'clauses' => [],
    'personas' => [],
    'calibration' => false,
    'challenge_brief' => [],
    'lightning_prompts' => [
        'word' => 'One word for how your idea feels.',
        'emoji' => 'Describe your idea in three emojis.',
        'doubter' => 'Someone says your idea will never work. Answer them in one sentence.',
        'first' => 'Who is the very first person who would use it?',
    ],
];

return [
    'school_day' => [
        'label' => 'School innovation day',
        'description' => 'One school day for 11 to 17 year olds: spot a problem at school or at home, design a fix, build a tap-through prototype and pitch it. School consent for the class, mentors at every table.',
        'settings' => [
            ...$clean,
            'audience' => 'school',
            'consent' => ['school' => true, 'self' => false, 'age_of_majority' => 18],
            'ages' => ['min' => 11, 'max' => null, 'family_min' => null],
            'team_size' => ['min' => 3, 'max' => 6],
            'adults_per_team' => 1,
            'tracks' => [
                ['key' => 'school', 'label' => 'Fix it at school', 'question' => 'What would make school better for the students who find it hardest?', 'deck' => 'shape'],
            ],
            'deliverables' => ['decks' => ['shape' => [
                $team(['The Fixers', 'Bright Sparks', 'Idea Makers', 'Team Tomorrow', 'The Builders', 'Future Makers', 'The Listeners', 'Code Changers']),
                [
                    'key' => 'problem', 'slide' => 'pair', 'title' => 'The problem', 'minutes' => 15,
                    'prompt' => 'Which problem will your team fix? Who has it, and when does it happen?',
                    'hint' => 'Think of a real moment at school: the canteen queue, a lesson, the walk home. Use roles like "a new student", never names.',
                    'bonus' => 'Ask someone outside your team whether they have this problem too.',
                    'fields' => [['key' => 'who', 'label' => 'Who has the problem', 'words' => 25], ['key' => 'when', 'label' => 'When it happens', 'words' => 25]],
                ],
                [
                    'key' => 'idea', 'slide' => 'statement', 'title' => 'Our idea', 'minutes' => 15,
                    'prompt' => 'In one or two sentences: what is your fix?',
                    'hint' => 'Start with "We will…". Keep it to something a school could really try.',
                    'example' => 'We will run a buddy app that pairs every new student with an older one for their first month.',
                    'fields' => [['key' => 'idea', 'label' => 'Our idea', 'words' => 40]],
                ],
                [
                    'key' => 'build', 'slide' => 'prototype', 'title' => 'Our prototype', 'minutes' => 35,
                    'prompt' => 'Build the app that shows your idea working. Name it, pick its look, then make two or three screens.',
                    'hint' => 'Screen 1: the moment the problem happens. Screen 2: your idea steps in. Screen 3: what happens next. Let a teammate tap through it without help.',
                    'fields' => [
                        ['key' => 'app', 'label' => 'Our app', 'kind' => 'app'],
                        ['key' => 'screen1', 'label' => 'Screen 1', 'kind' => 'screen'],
                        ['key' => 'screen2', 'label' => 'Screen 2', 'kind' => 'screen'],
                        ['key' => 'screen3', 'label' => 'Screen 3', 'kind' => 'screen', 'optional' => true],
                    ],
                ],
                [
                    'key' => 'impact', 'slide' => 'impact', 'title' => 'What changes', 'minutes' => 10,
                    'prompt' => 'What gets better, what could go wrong, and how would you fix that?',
                    'hint' => 'Be honest about the risk: judges like teams who have thought it through.',
                    'fields' => [
                        ['key' => 'impact', 'label' => 'What gets better', 'words' => 25],
                        ['key' => 'risk', 'label' => 'One risk', 'words' => 20],
                        ['key' => 'fix', 'label' => 'How we would fix it', 'words' => 20],
                    ],
                ],
                [
                    'key' => 'ask', 'slide' => 'statement', 'title' => 'What we need', 'minutes' => 5,
                    'prompt' => 'What would you need from the school to try it next term?',
                    'hint' => 'One clear ask: a room, a teacher, an hour a week.',
                    'fields' => [['key' => 'ask', 'label' => 'We need…', 'words' => 30]],
                ],
            ]]],
            'run_of_show' => [
                ['key' => 'welcome', 'title' => 'Welcome and teams', 'minutes' => 15, 'unlocks' => ['team'], 'bonus' => false],
                ['key' => 'problem', 'title' => 'Find the problem', 'minutes' => 20, 'unlocks' => ['problem'], 'bonus' => true],
                ['key' => 'idea', 'title' => 'Our idea', 'minutes' => 20, 'unlocks' => ['idea'], 'bonus' => true],
                ['key' => 'build', 'title' => 'Build the prototype', 'minutes' => 40, 'unlocks' => ['build'], 'bonus' => true],
                ['key' => 'impact', 'title' => 'What changes, and what we need', 'minutes' => 15, 'unlocks' => ['impact', 'ask'], 'bonus' => false],
                ['key' => 'shortlist', 'title' => 'Judges pick the finalists · teams practise', 'minutes' => 15, 'unlocks' => [], 'bonus' => false],
                ['key' => 'pitches', 'title' => 'Finalists pitch', 'minutes' => 25, 'unlocks' => [], 'bonus' => false],
                ['key' => 'close', 'title' => 'People\'s Choice, winners and close', 'minutes' => 15, 'unlocks' => [], 'bonus' => false],
            ],
            'panels' => [],
            'criteria' => [
                ['key' => 'problem', 'label' => 'The problem', 'weight' => 1, 'lens' => 'all', 'hint' => 'A real problem, for real people, explained clearly'],
                ['key' => 'creativity', 'label' => 'Creativity', 'weight' => 1, 'lens' => 'all', 'hint' => 'A fresh idea, not the obvious one'],
                ['key' => 'build', 'label' => 'The prototype', 'weight' => 1, 'lens' => 'all', 'hint' => 'Tap through it: does it show the idea working?'],
                ['key' => 'feasibility', 'label' => 'Could it work?', 'weight' => 1, 'lens' => 'all', 'hint' => 'Could the school really try it?'],
                ['key' => 'impact', 'label' => 'Impact', 'weight' => 1, 'lens' => 'all', 'hint' => 'How many students it helps, and how much'],
            ],
            'pitch_criteria' => [
                ['key' => 'clarity', 'label' => 'Clarity', 'weight' => 1, 'hint' => 'Easy to follow in three minutes'],
                ['key' => 'teamwork', 'label' => 'Every voice heard', 'weight' => 1, 'hint' => 'The whole team takes part'],
            ],
            'shortlist' => 4,
        ],
    ],

    'university_24h' => [
        'label' => 'University 24-hour hackathon',
        'description' => 'Twenty-four hours for university students, from kick-off to demos: teams of 2 to 5 build a working product and hand in a link to their demo. Students consent for themselves.',
        'settings' => [
            ...$clean,
            'audience' => 'university',
            'consent' => ['school' => false, 'self' => true, 'age_of_majority' => 18],
            'team_size' => ['min' => 2, 'max' => 5],
            'adults_per_team' => 0,
            'mentors_per_team' => 1,
            'team_way' => 'empty',
            'peoples_choice' => true,
            'tracks' => [
                ['key' => 'open', 'label' => 'Open track', 'question' => 'Build something that solves a real problem for people around you.', 'deck' => 'shape'],
            ],
            'deliverables' => ['prototype' => false, 'decks' => ['shape' => [
                $team(['Night Shift', 'Ship It', 'Merge Conflict', 'Hello World', 'Stack Overflowers', 'Null Pointers', 'The Deployers', 'Hot Fix']),
                [
                    'key' => 'problem', 'slide' => 'pair', 'title' => 'The problem', 'minutes' => 30,
                    'prompt' => 'Who has the problem, and how do they deal with it today?',
                    'hint' => 'Talk to two people who have it before you write this.',
                    'fields' => [['key' => 'who', 'label' => 'Who has it', 'words' => 30], ['key' => 'today', 'label' => 'What they do today', 'words' => 30]],
                ],
                [
                    'key' => 'solution', 'slide' => 'statement', 'title' => 'Our solution', 'minutes' => 30,
                    'prompt' => 'What did you build, in two sentences?',
                    'hint' => 'Say what it does for the user, not how it is built.',
                    'fields' => [['key' => 'solution', 'label' => 'Our solution', 'words' => 40]],
                ],
                [
                    'key' => 'demo', 'slide' => 'pair', 'title' => 'The demo', 'minutes' => 30,
                    'prompt' => 'Share a link to the working demo, and one to the code.',
                    'hint' => 'A short video works if the demo needs a login. Check the links open in a private window.',
                    'fields' => [['key' => 'demo', 'label' => 'Link to the demo', 'kind' => 'link'], ['key' => 'code', 'label' => 'Link to the code', 'kind' => 'link', 'optional' => true]],
                ],
                [
                    'key' => 'next', 'slide' => 'steps', 'title' => 'What happens next', 'minutes' => 20,
                    'prompt' => 'Three steps from this demo to people using it.',
                    'hint' => 'Be specific: who would you talk to first?',
                    'fields' => [['key' => 'step1', 'label' => 'Next week', 'words' => 15], ['key' => 'step2', 'label' => 'Next month', 'words' => 15], ['key' => 'step3', 'label' => 'Next year', 'words' => 15]],
                ],
                [
                    'key' => 'impact', 'slide' => 'impact', 'title' => 'Why it matters', 'minutes' => 20,
                    'prompt' => 'What gets better, what is the biggest risk, and how would you handle it?',
                    'hint' => 'Numbers help: how many people, how much time saved.',
                    'fields' => [
                        ['key' => 'impact', 'label' => 'What gets better', 'words' => 25],
                        ['key' => 'risk', 'label' => 'The biggest risk', 'words' => 20],
                        ['key' => 'fix', 'label' => 'How we would handle it', 'words' => 20],
                    ],
                ],
            ]]],
            'run_of_show' => [
                ['key' => 'kickoff', 'title' => 'Kick-off, the challenge and teams', 'minutes' => 60, 'unlocks' => ['team'], 'bonus' => false],
                ['key' => 'problem', 'title' => 'Find the problem', 'minutes' => 90, 'unlocks' => ['problem'], 'bonus' => true],
                ['key' => 'sprint1', 'title' => 'Build: first sprint', 'minutes' => 180, 'unlocks' => ['solution'], 'bonus' => true],
                ['key' => 'checkin', 'title' => 'Mentor check-in and dinner', 'minutes' => 60, 'unlocks' => [], 'bonus' => false],
                ['key' => 'sprint2', 'title' => 'Build: night sprint', 'minutes' => 180, 'unlocks' => [], 'bonus' => true],
                ['key' => 'sprint3', 'title' => 'Build: early hours', 'minutes' => 180, 'unlocks' => [], 'bonus' => false],
                ['key' => 'sprint4', 'title' => 'Build: last sprint', 'minutes' => 180, 'unlocks' => ['demo'], 'bonus' => true],
                ['key' => 'submit', 'title' => 'Breakfast, then hand in', 'minutes' => 90, 'unlocks' => ['next', 'impact'], 'bonus' => false],
                ['key' => 'judging', 'title' => 'Judges review the demos', 'minutes' => 90, 'unlocks' => [], 'bonus' => false],
                ['key' => 'pitches', 'title' => 'Finalists demo on stage', 'minutes' => 90, 'unlocks' => [], 'bonus' => false],
                ['key' => 'close', 'title' => 'Awards and close', 'minutes' => 30, 'unlocks' => [], 'bonus' => false],
            ],
            'panels' => [['key' => 'tech', 'label' => 'Technical'], ['key' => 'industry', 'label' => 'Industry']],
            'criteria' => [
                ['key' => 'problem', 'label' => 'Problem', 'weight' => 1, 'lens' => 'all', 'hint' => 'A real problem, and they understand who has it'],
                ['key' => 'execution', 'label' => 'Technical execution', 'weight' => 2, 'lens' => 'tech', 'hint' => 'Open the demo: how much works, and how well?'],
                ['key' => 'design', 'label' => 'Design and usability', 'weight' => 1, 'lens' => 'tech', 'hint' => 'Could a first-time user get through it?'],
                ['key' => 'viability', 'label' => 'Viability', 'weight' => 1, 'lens' => 'industry', 'hint' => 'Could it become a product people use and pay for?'],
                ['key' => 'innovation', 'label' => 'Innovation', 'weight' => 1, 'lens' => 'all', 'hint' => 'A fresh approach, not a copy of something that exists'],
            ],
            'pitch_criteria' => [
                ['key' => 'demo', 'label' => 'The live demo', 'weight' => 2, 'hint' => 'It works, live, in front of the judges'],
                ['key' => 'answers', 'label' => 'Answers to questions', 'weight' => 1, 'hint' => 'Knows the product and its limits'],
            ],
            'shortlist' => 6,
            'pitch_share' => 0.4,
        ],
    ],

    'online_global' => [
        'label' => 'Online global challenge',
        'description' => 'An online challenge for teams anywhere: a live kick-off, a build window, and a short video and write-up handed in by link, judged online.',
        'settings' => [
            ...$clean,
            'audience' => 'open',
            'online' => true,
            'consent' => ['school' => true, 'self' => true, 'age_of_majority' => 18],
            'ages' => ['min' => 13, 'max' => null, 'family_min' => null],
            'team_size' => ['min' => 1, 'max' => 5],
            'adults_per_team' => 0,
            'team_way' => 'empty',
            'peoples_choice' => false,
            'tracks' => [
                ['key' => 'global', 'label' => 'The global challenge', 'question' => 'How could technology help your community adapt to a changing climate?', 'deck' => 'shape'],
            ],
            'deliverables' => ['prototype' => false, 'decks' => ['shape' => [
                $team(['Planet Fixers', 'Green Code', 'Climate Coders', 'Team Earth', 'The Adapters', 'Future Proof', 'Rain Makers', 'Sun Seekers']),
                [
                    'key' => 'problem', 'slide' => 'quote', 'title' => 'The problem', 'minutes' => 20,
                    'prompt' => 'Which problem in your community will you tackle? Tell a real moment when it happens.',
                    'hint' => 'Small and local beats big and vague.',
                    'fields' => [['key' => 'where', 'label' => 'Where', 'kind' => 'choice', 'custom' => true, 'custom_chars' => 30, 'options' => ['In a city', 'In a village', 'At school', 'At home', 'At work']], ['key' => 'story', 'label' => 'A real moment, and who it affects', 'words' => 40]],
                ],
                [
                    'key' => 'idea', 'slide' => 'statement', 'title' => 'Our idea', 'minutes' => 20,
                    'prompt' => 'What is your idea, in two sentences?',
                    'hint' => 'Say what changes for the people in your story.',
                    'fields' => [['key' => 'idea', 'label' => 'Our idea', 'words' => 40]],
                ],
                [
                    'key' => 'video', 'slide' => 'pair', 'title' => 'Our video', 'minutes' => 20,
                    'prompt' => 'Share a video of up to three minutes showing your idea, and a link to anything you built.',
                    'hint' => 'Set the video to "anyone with the link". No faces of children without their parents\' OK.',
                    'fields' => [['key' => 'video', 'label' => 'Link to the video', 'kind' => 'link'], ['key' => 'more', 'label' => 'Link to what we built', 'kind' => 'link', 'optional' => true]],
                ],
                [
                    'key' => 'impact', 'slide' => 'impact', 'title' => 'What changes', 'minutes' => 15,
                    'prompt' => 'What gets better, what could go wrong, and how would you fix it?',
                    'hint' => 'Think about who might be left out.',
                    'fields' => [
                        ['key' => 'impact', 'label' => 'What gets better', 'words' => 25],
                        ['key' => 'risk', 'label' => 'One risk', 'words' => 20],
                        ['key' => 'fix', 'label' => 'How we would fix it', 'words' => 20],
                    ],
                ],
            ]]],
            'run_of_show' => [
                ['key' => 'kickoff', 'title' => 'Live kick-off and teams', 'minutes' => 45, 'unlocks' => ['team'], 'bonus' => false],
                ['key' => 'problem', 'title' => 'The problem and the idea', 'minutes' => 120, 'unlocks' => ['problem', 'idea'], 'bonus' => true],
                ['key' => 'build', 'title' => 'Build and film', 'minutes' => 180, 'unlocks' => ['video'], 'bonus' => true],
                ['key' => 'submit', 'title' => 'Hand in', 'minutes' => 60, 'unlocks' => ['impact'], 'bonus' => false],
                ['key' => 'judging', 'title' => 'Judges watch the videos', 'minutes' => 120, 'unlocks' => [], 'bonus' => false],
                ['key' => 'pitches', 'title' => 'Finalists pitch live online', 'minutes' => 60, 'unlocks' => [], 'bonus' => false],
                ['key' => 'close', 'title' => 'Winners and close', 'minutes' => 30, 'unlocks' => [], 'bonus' => false],
            ],
            'panels' => [],
            'criteria' => [
                ['key' => 'problem', 'label' => 'The problem', 'weight' => 1, 'lens' => 'all', 'hint' => 'Real, local and clearly explained'],
                ['key' => 'idea', 'label' => 'The idea', 'weight' => 1, 'lens' => 'all', 'hint' => 'Fresh, and fits the people it is for'],
                ['key' => 'video', 'label' => 'The video', 'weight' => 1, 'lens' => 'all', 'hint' => 'Shows the idea clearly in three minutes'],
                ['key' => 'feasibility', 'label' => 'Could it work?', 'weight' => 1, 'lens' => 'all', 'hint' => 'Could the team or a partner really try it?'],
                ['key' => 'impact', 'label' => 'Impact', 'weight' => 1, 'lens' => 'all', 'hint' => 'How many people it helps, and how much'],
            ],
            'pitch_criteria' => [
                ['key' => 'clarity', 'label' => 'Clarity', 'weight' => 1, 'hint' => 'Easy to follow'],
                ['key' => 'answers', 'label' => 'Answers to questions', 'weight' => 1, 'hint' => 'Handles the judges\' questions'],
            ],
            'shortlist' => 5,
        ],
    ],
];
