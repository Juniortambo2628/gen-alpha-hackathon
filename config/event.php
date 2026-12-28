<?php

/*
| Defaults for the single event (the "workspace"). These are copied into the
| `events` table by a migration; the live values are read from the database
| through App\Models\Event::current()->setting('key').
|
| Anything marked TODO is not confirmed by Lawyers Hub yet.
*/

return [
    'slug' => 'genalpha-2026',
    'name' => 'Toto Tech Fest Hackathon',
    'festival' => 'Toto Tech Fest',
    'festival_long' => 'Toto Tech Fest, Day 1 of the Africa Law Tech Festival 2026',
    'date' => '2026-12-13',
    'date_label' => 'Sunday 13 December 2026',
    'venue' => 'Cherengani Hall, Sarit Expo Centre, Nairobi',
    'hall' => 'Cherengani Hall',
    'start_time' => '09:30',
    'end_time' => '12:30',
    'check_in_time' => '09:15',
    'doors_open_time' => '08:00',
    'toto_tank_time' => '16:45', // programme says 16:45: keep configurable
    'grand_finale_time' => '18:00', // TODO confirm: the parents mockup says 18:00
    'day0_briefing_date' => '2026-12-09',
    'day0_briefing_label' => '9 December, online',
    'feedback_date' => '2027-02-09',
    'data_deletion_date' => '2027-02-09',
    // The last day the public sign-up forms are open (Y-m-d). Empty: the event's date.
    'registration_closes' => env('REGISTRATION_CLOSES'),

    // TODO unconfirmed whether hackathon teens need this ticket. One value, change it here or in the events table.
    'ticket_note' => 'Festival entry is a Toto Tech Fest (Kids Edition) ticket, USD 10, booked at africalawtech.com.',
    'ticket_url' => 'https://www.africalawtech.com/2026',

    'contact_email' => 'info@lawyershubafrica.com',
    'contact_phone' => '+254 784 840 228',

    'capacity' => [
        'teens' => 80,
        'adults' => 40,
        'teams' => 10,
        'mentor' => 20,
        'child_officer_lawyer' => 20,
        'judge' => 5,
    ],
    'team_size' => ['min' => 1, 'max' => 8], // a team can be one teen (owner, 13 Dec, DECISIONS 107)
    'adults_per_team' => 4,
    // Who takes part (DECISIONS 144): the ages on teams, up to the year before adulthood when max is empty. Adults
    // consent for themselves. family_min: younger children a family or school may still register (the festival's
    // own sessions, not teams); empty means nobody younger than min.
    'ages' => ['min' => 13, 'max' => null, 'family_min' => 5],

    'counties' => ['Nairobi', 'Kisumu', 'Mombasa', 'Nakuru', 'Other county'],
    'county_sites' => ['Kisumu', 'Mombasa', 'Nakuru', 'Eldoret'], // TODO confirm county sites

    // The Online Safety Bill clauses every team rates in the warm-up (plain-language labels for ratings and the wall).
    'clauses' => [
        'c10' => 'Clause 10 · yearly risk check',
        'c12' => 'Clause 12 · age checks and parent consent',
        'c13_16' => 'Clauses 13 to 16 · reporting and complaints',
        'c18' => 'Clause 18 · fines',
    ],

    // The one challenge every team takes (config/decks.php). Owner's request, 12 Dec: no separate streams.
    'challenge' => 'shape',

    /*
    | Judging criteria, 1 to 5 each (Lawyers Hub's six, plus one for the rule and one for the prototype).
    | `lens` says which judges score it: law (legal judges), tech (tech judges) or all. A judge's lens is set on
    | Staff accounts; a judge with no lens scores everything. Each judge's total is out of 100 over the
    | criteria they scored, so legal and tech judges' totals average fairly.
    */
    'criteria' => [
        'alignment' => ['label' => 'Alignment', 'weight' => 1, 'lens' => 'all', 'hint' => 'Does it answer the challenge question?'],
        'rule' => ['label' => 'The rule', 'weight' => 1, 'lens' => 'law', 'hint' => 'Clear about who must do what, fair to children, and workable as law'],
        'build' => ['label' => 'The prototype', 'weight' => 1, 'lens' => 'tech', 'hint' => 'Tap through it: the screens show the rule working, for the team\'s own user and their design challenge'],
        'feasibility' => ['label' => 'Feasibility', 'weight' => 1, 'lens' => 'tech', 'hint' => 'Could it really be built and run?'],
        'impact' => ['label' => 'Potential for impact', 'weight' => 1, 'lens' => 'all', 'hint' => 'How many children it helps, and how much'],
        'innovation' => ['label' => 'Innovative approach', 'weight' => 1, 'lens' => 'all', 'hint' => 'A fresh idea, not the obvious one'],
        'child_centred' => ['label' => 'Child-centred design', 'weight' => 1, 'lens' => 'all', 'hint' => 'Children have a real say, and the app works for the team\'s user (see "Built for")'],
    ],
    // The live pitch round, for the shortlisted teams only. Every judge scores these.
    'pitch_criteria' => [
        'clarity' => ['label' => 'Clarity', 'weight' => 1, 'hint' => 'Easy to follow in three minutes'],
        'answers' => ['label' => 'Answers to questions', 'weight' => 1, 'hint' => 'Handles the judges\' questions'],
        'voices' => ['label' => 'Every voice heard', 'weight' => 1, 'hint' => 'The whole team takes part, not one speaker'],
    ],
    // Not every team pitches: the top teams on the deck scores are shortlisted (organisers can swap before announcing).
    'shortlist' => 5,
    // A finalist's final score: deck score and pitch score, this share for the pitch.
    'pitch_share' => 0.5,
    // Results flags a team when two judges are this many points apart on one criterion (Phase E).
    // Phase G: the Kiswahili switch on public pages. Keep it off until a fluent reviewer has checked
    // database/content/site.sw.php; organisers turn it on from Event settings.
    // Who may consent for a participant (DECISIONS 109). A parent's link and signed paper forms are always on.
    // school: a school representative consents for a list of their students (/school, and on Pre-registered).
    // self: participants at or over the age of majority consent for themselves (/join).
    'consent' => ['school' => true, 'self' => true, 'age_of_majority' => 18],
    'kiswahili' => false,
    // French (owner's request, 12 Dec): the same switch, for database/content/site.fr.php (DECISIONS 102).
    'french' => false,
    'spread_alert' => 2,
    // Phase F: how many top-voted lines make the declaration, and the phase from which teams can remix.
    'declaration_top' => 10,
    'remix_from' => 'pitches',
    'pitch_count' => 5,
    'pitch_minutes' => 3,

    /*
    | Run of show: the session's phases, in order. The organiser steps through them on /admin/live and every
    | screen shows the same countdown. `unlocks` lists what opens when the phase starts (it stays open after):
    | `rate` is the clause rating, the rest are pitch deck steps (config/decks.php). `bonus` opens the bonus
    | challenges. Organisers can change titles, lengths and order on Event settings.
    */
    'run_of_show' => [
        ['key' => 'welcome', 'title' => 'Welcome, the question and teams', 'minutes' => 15, 'unlocks' => [], 'bonus' => false],
        ['key' => 'rate', 'title' => 'Warm-up: read and rate today\'s rules', 'minutes' => 15, 'unlocks' => ['rate'], 'bonus' => false],
        ['key' => 'problem', 'title' => 'Pick the problem', 'minutes' => 15, 'unlocks' => ['team', 'problem'], 'bonus' => true],
        ['key' => 'rule', 'title' => 'Write our rule for the law', 'minutes' => 20, 'unlocks' => ['rule'], 'bonus' => true],
        ['key' => 'build', 'title' => 'Build the prototype', 'minutes' => 35, 'unlocks' => ['build'], 'bonus' => true],
        ['key' => 'voice', 'title' => 'Children\'s say and what changes', 'minutes' => 15, 'unlocks' => ['voice', 'impact'], 'bonus' => true],
        ['key' => 'line', 'title' => 'Our declaration line', 'minutes' => 10, 'unlocks' => ['line'], 'bonus' => false],
        ['key' => 'shortlist', 'title' => 'Judges pick the top 5 · teams practise', 'minutes' => 10, 'unlocks' => [], 'bonus' => false],
        ['key' => 'pitches', 'title' => 'Top 5 pitch', 'minutes' => 25, 'unlocks' => [], 'bonus' => false],
        ['key' => 'close', 'title' => 'Declaration vote, winners and close', 'minutes' => 15, 'unlocks' => [], 'bonus' => false],
    ],
    'warning_seconds' => 120, // the "2 minutes left" banner
];
