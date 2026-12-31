<?php

namespace App\Console\Commands;

use App\Services\OrderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:expire-unpaid')]
#[Description('Remind bank transfer customers before the deadline, then cancel unpaid orders whose payment window has passed and release their stock')]
class ExpireUnpaidOrders extends Command
{
    public function handle(OrderService $orders): int
    {
        $reminded = $orders->sendPaymentReminders();
        $this->info("Sent {$reminded} payment ".str('reminder')->plural($reminded).'.');

        $count = $orders->expireUnpaid();
        $this->info("Canceled {$count} unpaid ".str('order')->plural($count).'.');

        return self::SUCCESS;
    }
}
