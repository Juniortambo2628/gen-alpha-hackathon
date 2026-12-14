<?php

/*
| Hatua: the platform around the events (ROADMAP-V5 Part B). While one install serves one organisation, this names
| it. Every event belongs to an organisation; the GenAlpha event belongs to this one (DECISIONS 117).
|
| HATUA_INSTALL says which site this is (DECISIONS 123). The same code runs both:
|   genalpha (the default): genalpha.okjtech.co.ke, Lawyers Hub's, with Toto Tech Fest's look, partners and wording.
|   hatua: hatua.okjtech.co.ke, the product's own site, in Hatua's look with none of the festival's.
*/

$hatua = env('HATUA_INSTALL', 'genalpha') === 'hatua';

return [
    'install' => $hatua ? 'hatua' : 'genalpha',

    // Each organisation also opens at {its slug}.{this}, e.g. stmarys.hatua.okjtech.co.ke (DECISIONS 124). It needs a
    // wildcard DNS record and certificate for *.{this}. Empty: no such addresses, as on the GenAlpha site.
    'base_domain' => strtolower(trim((string) env('HATUA_BASE_DOMAIN', ''), '. ')) ?: null,

    'organisation' => [
        'name' => env('HATUA_ORGANISATION_NAME', $hatua ? 'Hatua' : 'Lawyers Hub'),
        'slug' => env('HATUA_ORGANISATION_SLUG', $hatua ? 'hatua' : 'lawyers-hub'),
    ],

    // Each site's own brand: what an organisation that set nothing shows (App\Support\Brand::defaults()).
    'brands' => [
        'hatua' => [
            'ink' => '#14171F',
            'accent' => '#0F766E',
            'logo' => '/brand/hatua-logo.png',
            'logo_dark' => '/brand/hatua-logo-white.png',
            'favicon' => '/brand/hatua-favicon.png',
            'alt' => 'Hatua',
        ],
        'genalpha' => [
            'ink' => '#0A2B5C',
            'accent' => '#0563C0',
            'logo' => '/brand/toto-tech-fest-blue.png',
            'logo_dark' => '/brand/toto-tech-fest.png',
            'favicon' => '/brand/favicon.png',
            'alt' => 'Toto Tech Fest',
        ],
    ],

    // The Hatua site's product page (ROADMAP-V5 D1): who to write to about a hackathon. Empty: okjtech.co.ke's contact page.
    'sales_email' => env('HATUA_SALES_EMAIL') ?: null,

    /*
    | The plans on the product page (ROADMAP-V5 Part C). Draft prices, to test with three or four schools before
    | billing is built; change them here. A null price is "Talk to us"; 0 is free. Prices are in KES.
    */
    'plans' => [
        [
            'id' => 'starter', 'name' => 'Starter', 'monthly' => 0, 'yearly' => null,
            'tagline' => 'One school, its first hackathon',
            'lines' => ['1 live event at a time', 'Up to 60 participants', 'Every step: registration, consent, teams, judging', 'Hatua branding, templates to start from', 'Email consent and two-step sign-in'],
        ],
        [
            'id' => 'school', 'name' => 'School', 'monthly' => 4000, 'yearly' => 40000, 'highlight' => true,
            'tagline' => 'A school or club running several a year',
            'lines' => ['Up to 5 events a year', 'Up to 250 participants an event', 'Your own logo and colours', 'Walk-in kiosks and the live wall', 'Certificates and the handover report'],
        ],
        [
            'id' => 'network', 'name' => 'Network', 'monthly' => 15000, 'yearly' => null,
            'tagline' => 'Programmes that run hackathons for many schools',
            'lines' => ['Unlimited events', 'Up to 1,000 participants an event', 'Several organisations under one account', 'Your own web address, without "Powered by Hatua"', 'Exports and reports'],
        ],
        [
            'id' => 'enterprise', 'name' => 'Enterprise', 'monthly' => null, 'yearly' => null,
            'tagline' => 'Festivals, NGOs, companies and global challenges',
            'lines' => ['A database of your own', 'Single sign-on and a data processing agreement', 'An agreed service level', 'Onboarding, and an operator on the day'],
        ],
    ],

    // Discounts and extras under the plans.
    'plans_note' => 'Discounts for public schools and NGOs. Extras: SMS bundles, more participants, and a support day on site. Pay by M-Pesa or card, or by invoice for schools.',
];
