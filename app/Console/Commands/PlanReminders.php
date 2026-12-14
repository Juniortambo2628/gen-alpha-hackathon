<?php

namespace App\Console\Commands;

use App\Models\Organisation;
use App\Notifications\PlanEnding;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Writes to each organisation whose paid plan ends within a week, once a period (ROADMAP-V5 C2, DECISIONS 132). */
class PlanReminders extends Command
{
    protected $signature = 'hatua:plan-reminders';

    protected $description = 'Remind organisations whose paid plan ends within a week';

    public function handle(): int
    {
        $sent = 0;
        Organisation::query()
            ->whereNotIn('plan', ['starter', 'enterprise'])
            ->whereNotNull('plan_paid_until')
            ->whereBetween('plan_paid_until', [now(), now()->addDays(7)])
            ->whereNull('plan_reminded_at')
            ->whereNotNull('billing_email')
            ->each(function (Organisation $org) use (&$sent) {
                Notification::route('mail', $org->billing_email)->notify(new PlanEnding($org));
                $org->forceFill(['plan_reminded_at' => now()])->save();
                Audit::record('organisation.plan_reminder', $org->slug, ['until' => $org->plan_paid_until->toDateString()]);
                $sent++;
            });

        $this->info("Reminders sent: {$sent}.");

        return self::SUCCESS;
    }
}
