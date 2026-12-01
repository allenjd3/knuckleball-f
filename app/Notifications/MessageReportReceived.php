<?php

namespace App\Notifications;

use App\Filament\Resources\MessageReportResource;
use App\Models\MessageReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells admins a conversation was reported. The messages themselves stay in
 * the admin panel and are never emailed.
 */
class MessageReportReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly MessageReport $report) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('A conversation was reported on Knuckleball')
            ->line("Reason: **{$this->report->reason->label()}**")
            ->line('Please review it within 24 hours.')
            ->action('Review Report', MessageReportResource::getUrl('index', panel: 'cp'));
    }
}
