<?php

namespace App\Console\Commands;

use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendAppointmentReminders extends Command
{
    protected $signature = 'consulta:send-reminders';

    protected $description = 'Create in-app reminders using the configured appointment reminder lead time';

    public function handle(NotificationService $notifications): int
    {
        $count = $notifications->sendDueReminders();
        $this->info("Delivered {$count} in-app reminder(s).");

        return self::SUCCESS;
    }
}
