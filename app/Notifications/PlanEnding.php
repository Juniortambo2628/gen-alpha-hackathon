<?php

namespace App\Notifications;

use App\Models\Organisation;
use App\Services\Plans;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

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

        return (new MailMessage)
            ->subject("Your Hatua {$plan} plan ends on ".$org->plan_paid_until->format('j F'))
            ->line("{$org->name}'s {$plan} plan is paid until ".$org->plan_paid_until->format('j F Y').'. It does not renew by itself.')
            ->line("Pay for the next period on Billing to keep it. If you do not, it carries on for {$grace} more days, then your organisation moves to Starter: your events and their data stay, with Starter's limits.")
            ->action('Renew on Billing', url('/admin/billing'));
    }
}
