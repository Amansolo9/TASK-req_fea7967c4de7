<?php

namespace App\Console\Commands;

use App\Services\Discipline\DisciplineService;
use Illuminate\Console\Command;

class ExpireDisciplineCommand extends Command
{
    protected $signature = 'meridian:discipline-expire';
    protected $description = 'Auto-expire disciplinary records past expires_at';

    public function handle(DisciplineService $svc): int
    {
        $n = $svc->expireDue();
        $this->info("expired $n records");
        return self::SUCCESS;
    }
}
