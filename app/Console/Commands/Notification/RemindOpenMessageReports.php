<?php

namespace App\Console\Commands\Notification;

use App\Enums\Role;
use App\Models\MessageReport;
use App\Models\User;
use App\Notifications\OpenMessageReportsReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class RemindOpenMessageReports extends Command
{
    protected $signature = 'notify:open-message-reports';

    protected $description = 'Email admins about message reports still open after 12 hours';

    public function handle(): int
    {
        $count = MessageReport::query()->open()->where('created_at', '<=', now()->subHours(12))->count();

        if ($count > 0) {
            Notification::send(User::query()->where('role', Role::ADMIN->value)->get(), new OpenMessageReportsReminder($count));
        }

        return self::SUCCESS;
    }
}
