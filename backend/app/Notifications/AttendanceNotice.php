<?php
namespace App\Notifications;

use Illuminate\Notifications\Notification;

class AttendanceNotice extends Notification
{
    public function __construct(private string $event, private array $details = []) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['event' => $this->event, ...$this->details];
    }
}
