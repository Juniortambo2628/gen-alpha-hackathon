<?php

/*
| What the public pages say for any organisation's event but the festival's own (DECISIONS 143). site.php is the
| festival's copy: its law, its partners, its programme. These lines replace the ones that are only true there, by page
| and field. An empty list takes that part off the page. The same fields are in general.sw.php and general.fr.php.
*/

return [
    'common' => [
        'nav' => [
            ['href' => '/how-it-works', 'label' => 'How it works'],
            ['href' => '/parents', 'label' => 'For parents'],
        ],
        'footer_about' => 'Run by {organisation}.',
        'footer_place' => '{venue}',
        'footer_cta.title' => 'Bring your idea.',
        'state_department_alt' => '',
    ],

    'home' => [
        'title' => 'Got an idea? *Build it.*',
        'intro' => '{name} is a challenge run by {organisation}. Join a team, pick a problem that matters to you, build something that shows your idea working, and pitch it to the judges.',
        'stats' => [
            ['big' => '{date_short}', 'small' => '{start_time} to {end_time}'],
            ['big' => '{hall}', 'small' => 'Where it happens'],
            ['big' => '{team_max}', 'small' => 'People in a team, at most'],
            ['big' => '1 pitch', 'small' => 'To show the judges your idea'],
        ],
        'colours' => [],
        'streams_title' => 'From a problem to a pitch',
        'streams' => [
            ['tag' => 'Decide', 'title' => 'Pick a problem', 'image' => 'img02', 'alt' => 'Hands placing coloured sticky notes on printed pages', 'text' => 'Agree on a problem you have really seen, who has it, and what would make it better.'],
            ['tag' => 'Build', 'title' => 'Show your idea working', 'image' => 'img03', 'alt' => 'Students around a laptop talking', 'text' => 'Build a prototype with your team and a mentor, then get ready to explain it.'],
        ],
        'morning_eyebrow' => 'On the day',
        'morning_title' => 'From check-in to the pitches',
        'morning' => [
            ['title' => '{check_in_time} · Check in', 'text' => 'You get your code (like T-0042) and a pass card with a QR code.'],
            ['title' => '{start_time} · Meet your team', 'text' => 'You join your team and your mentors, and hear the challenge.'],
            ['title' => 'Pick a problem', 'text' => 'Decide together what you want to fix, and for whom.'],
            ['title' => 'Build it', 'text' => 'Make a prototype that shows your idea working. Mentors help.'],
            ['title' => 'Pitch', 'text' => 'Teams present to the judges. Done by {end_time}.'],
        ],
        'ideas' => [],
        'parents_points' => [
            'Nobody under 18 takes part until a parent, a guardian or their school says yes',
            'No group chats between adults and children',
            'Adults are briefed, and only the Safeguarding Lead can see names',
        ],
    ],

    'how' => [
        'title' => 'One team. One idea. Your say.',
        'intro' => 'Bring what you know and what you want to change. Mentors help with the rest.',
        'hero_alt' => 'A bright hall full of teams at round tables with laptops, mentors moving between them',
        'steps_title' => 'The day in six steps',
        'steps' => [
            ['title' => 'Check in', 'text' => 'From {check_in_time}. You get your code (like T-0042) and a pass card.'],
            ['title' => 'Meet your team', 'text' => 'At {start_time} you join your team and your mentors. Then you hear the challenge.'],
            ['title' => 'Pick a problem', 'text' => 'Choose a problem you have really seen. Who has it, and when?'],
            ['title' => 'Build a prototype', 'text' => 'Make something that shows your idea working. It does not need to be finished.'],
            ['title' => 'Get ready', 'text' => 'Put your idea into a short deck and practise telling it.'],
            ['title' => 'Pitch', 'text' => 'Present to the judges and answer their questions. Done by {end_time}.'],
        ],
        'protect_title' => '',
        'protect_intro' => '',
        'clauses' => [],
        'participate_title' => 'Build something people can try',
        'participate_alt' => 'Students in a meeting, one noting ideas on a tablet',
        'participate_text' => [
            'Your prototype shows your idea working: what it does, who it is for, and what changes for them.',
            'Try it on someone outside your team. What they do not understand is what to fix next.',
        ],
        'team_text' => "Teams of up to {team_max} decide together. Mentors guide the questions; the ideas and the choices are the team's.",
        'team_chips' => ['Up to {team_max} people', 'Mentors'],
        'judges' => [],
        'after_text' => "Your work is credited to your team name, never to a child's name. {organisation} keeps the teams' ideas and results without any names in them.",
        'after_alt' => 'A team on stage, everyone smiling',
    ],

    'parents' => [
        'title' => 'Safe and supervised, and you say yes first',
        'intro' => 'On {date_short}, {organisation} runs {name}. Here is what you need to know before you say yes.',
        'hero_alt' => 'A friendly volunteer with a lanyard welcoming a parent and child',
        'safe' => [
            ['icon' => 'shield', 'title' => 'You say yes first', 'text' => '{organisation} asks for consent when your child signs up. Staff check it before your child takes part.'],
            ['icon' => 'eye-off', 'title' => 'Codes, not names', 'text' => 'Your child appears as a code on every shared screen. Only the Safeguarding Lead can see names.'],
            ['icon' => 'users', 'title' => 'Briefed adults only', 'text' => 'Mentors agree to a safeguarding briefing and a code of conduct. Adults never message children.'],
            ['icon' => 'phone', 'title' => 'Someone to ask', 'text' => 'Any worry goes to the Safeguarding Lead. You can reach the organisers with the contacts on this page.'],
        ],
        'data_deletion' => "All personal details are deleted on {deletion_date}, in line with the Data Protection Commissioner's guidance on children's data.",
        'day' => [
            ['when' => '{check_in_time}', 'what' => 'Check in: your child gets a code and a pass card'],
            ['when' => '{start_time}–{end_time}', 'what' => 'The hackathon ({hall})'],
        ],
        'day_note' => '',
        'faq' => [
            ['q' => 'Does my child need to know how to code?', 'a' => 'No. Mentors help, and there is a place for every kind of skill in a team.'],
            ['q' => 'Who will my child be working with?', 'a' => 'A team of up to {team_max} and one or more mentors. Mentors guide the questions; the team decides.'],
            ['q' => 'How does my child sign up?', 'a' => 'Through {organisation}, which also asks for consent.'],
        ],
    ],

    'register' => [
        'eyebrow' => '{date_day}',
        'data_note' => 'We only collect what the day needs, and delete it on {deletion_date}.',
        'safe' => ['A parent or guardian says yes first.', 'No group chats with children.', 'Only the Safeguarding Lead sees names.'],
        'side_alt' => 'Students in a classroom joining on a big screen',
    ],

    'privacy' => [
        'sections.0.text.0' => '{name} is run by {organisation}.',
        'sections.5.items.2' => '{organisation} and its partners receive a summary with no names: counts, the teams’ ideas and decks, vote totals and feedback averages.',
        'sections.6.text.0' => 'All personal details are deleted on {deletion_date}, in line with the Data Protection Commissioner’s guidance on children’s data. The encrypted backups that hold them are deleted at the same time, or within 14 days on a site that several organisations share.',
    ],
];
