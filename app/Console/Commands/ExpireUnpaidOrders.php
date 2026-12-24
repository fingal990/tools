<?php

namespace App\Console\Commands;

use App\Services\OrderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:expire-unpaid')]
#[Description('Cancel unpaid orders whose payment window has passed and release their stock')]
class ExpireUnpaidOrders extends Command
{
    public function handle(OrderService $orders): int
    {
        $count = $orders->expireUnpaid();

        $this->info("Canceled {$count} unpaid ".str('order')->plural($count).'.');

        return self::SUCCESS;
    }
}
