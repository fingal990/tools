<?php

namespace App\Console\Commands;

use App\Support\Currencies;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

#[Signature('currency:update-rates')]
#[Description('Download daily exchange rates for the reference prices shown to customers')]
class UpdateCurrencyRates extends Command
{
    public function handle(Currencies $currencies): int
    {
        try {
            $count = $currencies->refresh();
        } catch (ConnectionException|RequestException $e) {
            $this->error('Could not download exchange rates: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Updated {$count} exchange rates.");

        return self::SUCCESS;
    }
}
