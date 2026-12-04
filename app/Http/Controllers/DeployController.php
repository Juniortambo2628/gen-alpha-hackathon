<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Called by scripts/deploy-remote.sh after the release symlink switches, so PHP-FPM drops cached code. */
class DeployController extends Controller
{
    public function opcacheReset(Request $request): JsonResponse
    {
        $expected = (string) config('genalpha.deploy_hook_token');
        abort_unless($expected !== '' && hash_equals($expected, (string) $request->header('X-Deploy-Token')), 404);

        $reset = function_exists('opcache_reset') ? opcache_reset() : false;
        clearstatcache(true);

        return response()->json(['opcache_reset' => $reset]);
    }
}
