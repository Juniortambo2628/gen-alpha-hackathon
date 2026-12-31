<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Okjt\Kit\Http\Controllers\ClientErrorController as KitClientErrorController;

/**
 * Errors in a visitor's browser (DECISIONS 155), kept 7 days by the kit without names, emails or link details. Only from
 * the pages named here, so a new page for families or teams is left out until somebody decides otherwise.
 */
class ClientErrorController extends KitClientErrorController
{
    /** The first part of a page's address; '' is the front page. The same list as resources/js/errorReports.js. */
    public const PAGES = ['', 'hatua', 'how-it-works', 'parents', 'privacy', 'ideas', 'login', 'my-day', 'account', 'admin', 'judge', 'mentor', 'present'];

    /** Addresses that are a secret themselves; a staff page can load one, such as a pass's QR code. */
    private const SECRET = '~/(consent|pass|kiosk/start|wall|staff/welcome|staff/invitation|email/verify)/~i';

    public function store(Request $request): Response
    {
        $page = $request->input('page');
        $kept = is_string($page) && in_array(Str::before(ltrim((string) self::pathOnly($page), '/'), '/'), self::PAGES, true);
        if (! $kept || preg_match(self::SECRET, (string) json_encode($request->only('page', 'source', 'message', 'stack'), JSON_UNESCAPED_SLASHES))) {
            return response()->noContent();
        }

        return parent::store($request);
    }
}
