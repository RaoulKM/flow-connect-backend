<?php

namespace App\Console\Commands;

use App\Services\HR\DeliveryService;
use Illuminate\Console\Command;

class Deliver extends Command
{
    protected $signature = 'flow:deliver {--limit=30}';

    protected $description = 'Send pending invitations and messages';

    public function handle(DeliveryService $delivery): void
    {
        $limit = min(100, (int) $this->option('limit'));
        $count = 0;
        while ($count < $limit && $delivery->runOne()) {
            $count++;
        }
        $this->info("Jobs processed: $count");
    }
}
