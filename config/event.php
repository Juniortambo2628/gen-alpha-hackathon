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
    'name' => 'GenAlpha Hackathon',
    'festival' => 'Toto Tech Festival',
    'festival_long' => 'Toto Tech Festival, Day 1 of the Africa Law Tech Festival 2026',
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
    'team_size' => ['min' => 6, 'max' => 8],
    'adults_per_team' => 4,

    'counties' => ['Nairobi', 'Kisumu', 'Mombasa', 'Nakuru', 'Other county'],
    'county_sites' => ['Kisumu', 'Mombasa', 'Nakuru', 'Eldoret'], // TODO confirm county sites

    // Protect stream clauses (plain-language labels used for ratings and the wall).
    'clauses' => [
        'c10' => 'Clause 10 · yearly risk check',
        'c12' => 'Clause 12 · age checks and parent consent',
        'c13_16' => 'Clauses 13 to 16 · reporting and complaints',
        'c18' => 'Clause 18 · fines',
    ],

    // Judging criteria, 1 to 5 each. TODO: official weights not supplied yet; equal weights until then.
    'criteria' => [
        'alignment' => ['label' => 'Alignment', 'weight' => 1],
        'impact' => ['label' => 'Potential for impact', 'weight' => 1],
        'feasibility' => ['label' => 'Feasibility', 'weight' => 1],
        'innovation' => ['label' => 'Innovative approach', 'weight' => 1],
        'child_centred' => ['label' => 'Child-centred design', 'weight' => 1],
        'clarity' => ['label' => 'Clarity', 'weight' => 1],
    ],
    'pitch_count' => 6,
    'pitch_minutes' => 3,
];
