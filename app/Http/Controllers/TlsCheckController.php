<?php

namespace App\Http\Controllers;

use App\Support\Hosts;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * For the web server's on-demand certificates (DECISIONS 124, docs/HATUA-SITE.md): before it asks Let's Encrypt for
 * a certificate, it asks here whether the address is one of ours. Only the install's own addresses, an organisation's
 * subdomain and a checked domain are; anything else is refused, so nobody can make the server request certificates
 * for any name they point at it.
 */
class TlsCheckController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $domain = Hosts::normalise((string) $request->query('domain', ''));
        $ok = $domain !== '' && (Hosts::isInstall($domain) || Hosts::organisation($domain));

        return response($ok ? 'ok' : 'unknown', $ok ? 200 : 404, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
    }
}
