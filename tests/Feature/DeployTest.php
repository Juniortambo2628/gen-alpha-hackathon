<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/** A deploy cannot blank the site (DECISIONS 145): scripts/deploy-remote.sh runs here on a made-up site. */
class DeployTest extends TestCase
{
    use RefreshDatabase;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir().'/deploy-'.bin2hex(random_bytes(6)).'/site.test/app';
        File::ensureDirectoryExists("{$this->base}/shared");
        // Nothing listens there, so visitors never get the new code: a PHP that is stuck looks the same.
        File::put("{$this->base}/shared/.env", "APP_URL=http://127.0.0.1:9\n");
        File::put("{$this->base}/php", "#!/bin/sh\nexit 0\n");
        chmod("{$this->base}/php", 0755);
        foreach (['r1', 'r2'] as $r) {
            File::ensureDirectoryExists("{$this->base}/releases/$r/scripts");
            File::ensureDirectoryExists("{$this->base}/releases/$r/public/build/assets");
            File::copy(base_path('scripts/deploy-remote.sh'), "{$this->base}/releases/$r/scripts/deploy-remote.sh");
            File::put("{$this->base}/releases/$r/public/build/manifest.json", json_encode(['file' => "assets/app-$r.js"], JSON_UNESCAPED_SLASHES));
            File::put("{$this->base}/releases/$r/public/build/assets/app-$r.js", $r);
            touch("{$this->base}/releases/$r/public/index.php", 1000000);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->base, 2));
        parent::tearDown();
    }

    public function test_the_last_releases_files_stay_and_a_deploy_nobody_sees_fails(): void
    {
        $run = Process::env(['PHP_BIN' => "{$this->base}/php", 'CHECK_WAIT' => '0'])
            ->run(['bash', "{$this->base}/releases/r2/scripts/deploy-remote.sh", 'r2']);

        $this->assertSame('r1', File::get("{$this->base}/current/public/build/assets/app-r1.js"));
        $this->assertSame('r2', File::get("{$this->base}/current/public/build/assets/app-r2.js"));
        // The last release's first file is marked as changed, so PHP lets go of it; the new one's is left alone.
        clearstatcache();
        $this->assertGreaterThan(1000000, filemtime("{$this->base}/releases/r1/public/index.php"));
        $this->assertSame(1000000, filemtime("{$this->base}/releases/r2/public/index.php"));
        $this->assertSame(1, $run->exitCode());
        $this->assertStringContainsString('systemctl reload php8.3-fpm', $run->output());
    }

    public function test_the_reset_needs_its_token(): void
    {
        config(['genalpha.deploy_hook_token' => 'right']);
        $this->post('/_deploy/opcache-reset', [], ['X-Deploy-Token' => 'wrong'])->assertNotFound();
        $this->post('/_deploy/opcache-reset', [], ['X-Deploy-Token' => 'right'])->assertOk()->assertJsonStructure(['opcache_reset'])->assertJsonPath('release', basename(base_path()));
    }
}
