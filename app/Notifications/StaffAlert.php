<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A system-written alert for staff (roadmap v3, K1). Fixed wording, codes and team numbers only,
 * nothing a teen wrote, and nobody can reply to it.
 */
class StaffAlert extends Notification
{
    public function __construct(
        public string $kind,
        public string $key,
        public string $title,
        public string $message,
        public ?string $link = null,
        public ?int $eventId = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'key' => $this->key, 'title' => $this->title, 'message' => $this->message, 'link' => $this->link, 'event_id' => $this->eventId];
    }
}
