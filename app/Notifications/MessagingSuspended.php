<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class MessagingSuspended extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ?Carbon $until) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Knuckleball messaging has been ' . ($this->until ? 'paused' : 'turned off'))
            ->line($this->until
                ? 'Your messaging is paused until ' . $this->until->format('M j, Y g:i A') . ' UTC because the messaging rules were broken.'
                : 'Your messaging has been turned off because the messaging rules were broken.')
            ->line('The rest of your account still works. If you think this is a mistake, write to hello@knuckleball.app.');
    }
}
