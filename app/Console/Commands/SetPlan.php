<?php

namespace App\Console\Commands;

use App\Models\Organisation;
use App\Services\Billing;
use App\Services\Plans;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Puts an organisation on a plan by hand (DECISIONS 131): for a school that pays by invoice, an Enterprise agreement,
 * or a discount. Online payment sets plans itself once it is built.
 */
class SetPlan extends Command
{
    protected $signature = 'hatua:plan {organisation : The organisation\'s slug}
        {plan? : starter, school, network or enterprise; left out, shows the plan}
        {--period= : monthly or yearly}
        {--until= : Paid until this date (Y-m-d); left out, no end}';

    protected $description = 'Show or set an organisation\'s Hatua plan';

    public function handle(): int
    {
        $org = Organisation::query()->where('slug', $this->argument('organisation'))->first();
        if (! $org) {
            $this->error('No organisation has that slug.');

            return self::FAILURE;
        }
        if ($plan = $this->argument('plan')) {
            if (! isset(Plans::all()[$plan])) {
                $this->error('Plans: '.implode(', ', array_keys(Plans::all())).'.');

                return self::FAILURE;
            }
            $period = $this->option('period');
            if ($period !== null && ! in_array($period, ['monthly', 'yearly'], true)) {
                $this->error('The period is monthly or yearly.');

                return self::FAILURE;
            }
            $until = $this->option('until') ? Carbon::createFromFormat('Y-m-d', $this->option('until'))->endOfDay() : null;
            $org->forceFill(['plan' => $plan, 'plan_period' => $period, 'plan_paid_until' => $until])->save();
            Audit::forOrganisation($org, 'organisation.plan', ['plan' => $plan, 'period' => $period, 'until' => $until?->toDateString(), 'by' => 'command']);
        }
        $now = Plans::of($org->fresh());
        $this->line("{$org->name}: {$now['name']}".($now['lapsed'] ? " (the {$now['chosen']} plan has run out)" : '')
            .($now['paid_until'] ? ', paid until '.$now['paid_until']->toDateString() : ''));

        foreach (Billing::upNext($org->fresh()) as $next) {
            $this->line("  then {$next['name']}".($next['from'] ? ", from {$next['from']} to {$next['until']}" : ', once this plan has an end'));
        }

        return self::SUCCESS;
    }
}
