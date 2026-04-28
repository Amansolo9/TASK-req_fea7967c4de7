<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Behavior\PreferenceModelService;
use Illuminate\Console\Command;

class PreferenceRecomputeCommand extends Command
{
    protected $signature = 'meridian:preferences-recompute';
    protected $description = 'Recompute interest tags and preference vectors with decay';

    public function handle(PreferenceModelService $svc): int
    {
        User::where('status', 'active')->chunkById(200, function ($users) use ($svc) {
            foreach ($users as $u) $svc->recompute($u->id);
        });
        return self::SUCCESS;
    }
}
