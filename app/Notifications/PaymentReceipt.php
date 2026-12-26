<?php

namespace App\Notifications;

use App\Models\Payment;
use App\Services\Plans;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The receipt for a plan payment (ROADMAP-V5 C2, DECISIONS 132), sent once, when the payment settles. */
class PaymentReceipt extends Notification
{
    public function __construct(public Payment $payment) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->payment;
        $plan = Plans::all()[$p->plan]['name'] ?? $p->plan;

        return (new MailMessage)
            ->subject("Receipt {$p->receipt_number}: Hatua {$plan} plan")
            ->greeting('Thank you')
            ->line("We received {$p->money()} for {$p->organisation->name}'s {$plan} plan, ".($p->period === 'yearly' ? 'for a year' : 'for a month').'.')
            ->line("Receipt: {$p->receipt_number}")
            ->line('Paid: '.$p->paid_at->format('j F Y').($p->channel ? " ({$p->channel})" : ''))
            ->line("The {$plan} plan is paid until ".$p->covers_until->format('j F Y').'.')
            ->line("Paystack reference: {$p->reference}")
            ->action('See your plan', url('/admin/billing'));
    }
}
