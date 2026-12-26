<?php

namespace App\Notifications;

use App\Models\Organisation;
use App\Services\Billing;
use App\Services\Plans;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** A week before a paid plan runs out (ROADMAP-V5 C2, DECISIONS 132): nothing renews by itself, so we say so. */
class PlanEnding extends Notification
{
    public function __construct(public Organisation $organisation) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $org = $this->organisation;
        $plan = Plans::all()[$org->plan]['name'] ?? $org->plan;
        $grace = (int) config('hatua.grace_days');

        // Another plan is paid for already and starts by itself (DECISIONS 134).
        if ($next = Billing::upNext($org)[0] ?? null) {
            return (new MailMessage)
                ->subject("Your Hatua {$plan} plan ends on ".$org->plan_paid_until->format('j F'))
                ->line("{$org->name}'s {$plan} plan is paid until ".$org->plan_paid_until->format('j F Y')
                    .". Your {$next['name']} plan, already paid for, starts then and runs until ".Carbon::parse($next['until'])->format('j F Y').'.')
                ->line("To stay on {$plan}, pay for the next period on Billing.")
                ->action('See your plan', url('/admin/billing'));
        }

        return (new MailMessage)
            ->subject("Your Hatua {$plan} plan ends on ".$org->plan_paid_until->format('j F'))
            ->line("{$org->name}'s {$plan} plan is paid until ".$org->plan_paid_until->format('j F Y').'. It does not renew by itself.')
            ->line("Pay for the next period on Billing to keep it. If you do not, it carries on for {$grace} more days, then your organisation moves to Starter: your events and their data stay, with Starter's limits.")
            ->action('Renew on Billing', url('/admin/billing'));
    }
}
