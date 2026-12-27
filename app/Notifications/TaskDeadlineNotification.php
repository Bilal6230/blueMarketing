<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Durable deadline alert identity, separate from mutable assignment alerts. */
final class TaskDeadlineNotification extends Notification
{
    public function via(object $notifiable): array { return ['database']; }
}
