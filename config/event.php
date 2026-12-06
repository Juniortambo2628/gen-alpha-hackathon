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
    // Results flags a team when two judges are this many points apart on one criterion (Phase E).
    // Phase G: the Kiswahili switch on public pages. Keep it off until a fluent reviewer has checked
    // database/content/site.sw.php; organisers turn it on from Event settings.
    'kiswahili' => false,
    'spread_alert' => 2,
    // Phase F: how many top-voted lines make the declaration, and the phase from which teams can remix.
    'declaration_top' => 10,
    'remix_from' => 'pitches',
    'pitch_count' => 10,
    'pitch_minutes' => 3,

    /*
    | Run of show: the session's phases, in order. The organiser steps through them on /admin/live and every
    | screen shows the same countdown. `unlocks` lists what opens when the phase starts (it stays open after):
    | `rate` is the clause rating, the rest are pitch deck steps (config/decks.php). `bonus` opens the bonus
    | challenges. Organisers can change titles, lengths and order on Event settings.
    */
    'run_of_show' => [
        ['key' => 'welcome', 'title' => 'Welcome and team draw', 'minutes' => 15, 'unlocks' => [], 'bonus' => false],
        ['key' => 'rate', 'title' => 'Read and rate the rules', 'minutes' => 25, 'unlocks' => ['rate'], 'bonus' => false],
        ['key' => 'ideas', 'title' => 'Ideas sprint: pick your rule', 'minutes' => 15, 'unlocks' => ['team', 'rule'], 'bonus' => true],
        ['key' => 'problem', 'title' => 'Why it does not work for us', 'minutes' => 15, 'unlocks' => ['problem'], 'bonus' => true],
        ['key' => 'build', 'title' => 'Build our better rule', 'minutes' => 25, 'unlocks' => ['rewrite', 'how'], 'bonus' => true],
        ['key' => 'impact', 'title' => 'Impact and our declaration line', 'minutes' => 15, 'unlocks' => ['impact', 'line'], 'bonus' => true],
        ['key' => 'rehearse', 'title' => 'Practise the pitch', 'minutes' => 10, 'unlocks' => [], 'bonus' => false],
        ['key' => 'pitches', 'title' => 'Pitches', 'minutes' => 30, 'unlocks' => [], 'bonus' => false],
        ['key' => 'close', 'title' => 'Declaration vote and close', 'minutes' => 15, 'unlocks' => [], 'bonus' => false],
    ],
    'warning_seconds' => 120, // the "2 minutes left" banner
];
