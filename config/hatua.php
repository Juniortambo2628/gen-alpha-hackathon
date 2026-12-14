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
            'logo' => '/brand/hatua-logo.svg',
            'logo_dark' => '/brand/hatua-logo-white.svg',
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
];
