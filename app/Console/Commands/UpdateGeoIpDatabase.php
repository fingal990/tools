<?php

namespace App\Console\Commands;

use App\Support\Stats\GeoIpUpdateException;
use App\Support\Stats\GeoIpUpdater;
use App\Support\Stats\StatisticsSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('stats:update-geoip {--force : Download even when the installed file is the latest release}')]
#[Description('Download the MaxMind GeoLite2 Country database for the visit statistics when a newer release exists')]
class UpdateGeoIpDatabase extends Command
{
    public function handle(GeoIpUpdater $updater, StatisticsSettings $settings): int
    {
        if (! $settings->hasCredentials()) {
            $this->info('No MaxMind account saved (工作台 → 访问统计 → 设置); skipped.');

            return self::SUCCESS;
        }

        try {
            $result = $updater->update((bool) $this->option('force'));
        } catch (GeoIpUpdateException $e) {
            $this->error('Could not update the country database: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info($result === 'updated' ? 'Country database updated.' : 'Country database is already the latest release.');

        return self::SUCCESS;
    }
}
