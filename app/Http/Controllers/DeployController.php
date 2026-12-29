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

        clearstatcache(true);
        try {
            $reset = function_exists('opcache_reset') ? opcache_reset() : 'not available';
        } catch (\Throwable $e) {
            $reset = $e->getMessage(); // a server that does not allow it says so here, and the deploy log shows it
        }

        // The release PHP is running, which the deploy compares with the one it has just put in place.
        return response()->json(['opcache_reset' => $reset, 'release' => basename(base_path())]);
    }
}
