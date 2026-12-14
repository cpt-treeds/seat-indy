<?php

namespace CptTreeds\SeatIndy\Console\Commands;

use CptTreeds\SeatIndy\Services\SdeImporter;
use Illuminate\Console\Command;
use Throwable;

class SyncSde extends Command
{
    protected $signature = 'seatindy:sync-sde';
    protected $description = 'Import the latest official EVE Online Static Data Export industry recipes';

    public function handle(SdeImporter $importer): int
    {
        $this->info('Downloading and importing the latest CCP SDE tables...');

        try {
            $counts = $importer->sync();
        } catch (Throwable $exception) {
            report($exception);
            $this->error('SDE import failed: ' . $exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Imported %s item types, %s blueprints, %s material rows and %s product rows.',
            number_format($counts['types']),
            number_format($counts['blueprints']),
            number_format($counts['materials']),
            number_format($counts['products'])
        ));

        return self::SUCCESS;
    }
}
