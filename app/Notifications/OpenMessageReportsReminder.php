<?php

namespace App\Notifications;

use App\Filament\Resources\MessageReportResource;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class OpenMessageReportsReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $count) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reports = $this->count . ' ' . Str::plural('report', $this->count);

        return (new MailMessage)
            ->subject("{$reports} waiting for review on Knuckleball")
            ->line("{$reports} " . ($this->count === 1 ? 'has' : 'have') . ' been open for more than 12 hours.')
            ->action('Review Reports', MessageReportResource::getUrl('index', panel: 'cp'));
    }
}
