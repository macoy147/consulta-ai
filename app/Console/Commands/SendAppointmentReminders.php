<?php

namespace App\Console\Commands;

use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendAppointmentReminders extends Command
{
    protected $signature = 'consulta:send-reminders';

    protected $description = 'Create in-app appointment, action-plan task and office follow-up reminders';

    public function handle(NotificationService $notifications): int
    {
        $count = $notifications->sendDueReminders();
        $count += app(\App\Services\AftercareReminderService::class)->sendDueReminders();
        $this->info("Delivered {$count} in-app reminder(s).");

        return self::SUCCESS;
    }
}
