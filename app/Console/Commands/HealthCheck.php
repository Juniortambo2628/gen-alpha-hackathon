<?php

// Copy of okjt/laravel-kit 0.28 (OKJT#91). Delete when GenAlpha adopts laravel-kit (DECISIONS 86).

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Health\Health;

/** The health page in a terminal, for the server and for deploy scripts: exits 1 when any check fails. */
class HealthCheck extends Command
{
    protected $signature = 'okjt:health {--json : Print the report as JSON}';

    protected $description = 'Run the health checks (database, cache, mail, queue, storage, app, scheduler and the project\'s own)';

    public function handle(): int
    {
        $report = Health::run();
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $mark = ['ok' => '<fg=green>ok</>', 'warning' => '<fg=yellow>warning</>', 'error' => '<fg=red>error</>'];
            $this->table(['Check', 'Status', 'Message'], collect($report['checks'])
                ->map(fn ($c) => [$c['label'], $mark[$c['status']], $c['message']])->values()->all());
            foreach ($report['counts'] as $label => $n) {
                $this->line("{$label}: ".($n ?? '?'));
            }
            $this->line('Overall: '.$report['status']);
        }

        return $report['status'] === 'healthy' ? self::SUCCESS : self::FAILURE;
    }
}
