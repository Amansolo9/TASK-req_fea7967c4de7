<?php

namespace App\Support;

use Illuminate\Log\Logger;

class InjectRequestIdTap
{
    public function __invoke(Logger $logger): void
    {
        // Formatter handles injection; tap is a placeholder for future processors.
    }
}
