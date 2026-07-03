<?php

namespace App\Console\Commands;

use App\Services\SmartSchedulingService;
use Illuminate\Console\Command;

class SendAppointmentReminders extends Command
{
    protected $signature = 'consulta:send-reminders';

    protected $description = 'Create in-app reminders using the configured appointment reminder lead time';

    public function handle(SmartSchedulingService $scheduling): int
    {
        $count = $scheduling->sendDueReminders();
        $this->info("Created reminders for {$count} appointment(s).");

        return self::SUCCESS;
    }
}
