<?php

namespace App\Console\Commands;

use App\Services\Security\UserAssignmentService;
use Illuminate\Console\Command;

class ExpireUserAssignmentsCommand extends Command
{
    protected $signature = 'assignments:expire-overdue';

    protected $description = 'Marque comme expirées les affectations actives dont la date de fin est dépassée.';

    public function handle(UserAssignmentService $service): int
    {
        $count = $service->expireOverdue();
        $this->info("{$count} affectation(s) expirée(s).");

        return self::SUCCESS;
    }
}
