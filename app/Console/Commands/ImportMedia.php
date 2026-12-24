<?php

namespace App\Console\Commands;

use App\Services\Media\MediaLibrary;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('media:import')]
#[Description('Add files already on the public disk (e.g. older product images) to the file manager')]
class ImportMedia extends Command
{
    public function handle(MediaLibrary $library): int
    {
        $count = $library->importExisting();

        $this->info("Added {$count} ".str('file')->plural($count).' to the file manager.');

        return self::SUCCESS;
    }
}
