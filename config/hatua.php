<?php

/*
| Hatua: the platform around the events (ROADMAP-V5 Part B). While one install serves one organisation, this names
| it. Every event belongs to an organisation; the GenAlpha event belongs to this one (DECISIONS 117).
*/

return [
    'organisation' => [
        'name' => env('HATUA_ORGANISATION_NAME', 'Lawyers Hub'),
        'slug' => env('HATUA_ORGANISATION_SLUG', 'lawyers-hub'),
    ],
];
