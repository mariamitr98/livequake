<?php

namespace App\Console\Commands;

use App\Services\EarthquakeService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('earthquakes:sync {--limit= : Number of earthquakes to fetch}')]
#[Description('Synchronize latest earthquakes from USGS')]
class SyncEarthquakes extends Command
{
    /**
     * Execute the earthquake synchronization command.
     */
    public function handle(EarthquakeService $service): int
    {
        // Validate the requested number of earthquakes.
        $limit = filter_var(
            $this->option('limit') ?? config('earthquakes.sync.default_limit'),
            FILTER_VALIDATE_INT
        );

        $maxLimit = config('earthquakes.sync.max_limit');

        if ($limit === false || $limit < 1 || $limit > $maxLimit) {
            $this->error("The limit must be an integer between 1 and {$maxLimit}.");

            return self::INVALID;
        }

        $this->info('Synchronizing earthquakes...');

        try {
            // Delegate synchronization logic to the service layer.
            $result = $service->syncLatest($limit);

            // Display synchronization statistics in the console.
            $this->table(
                ['Metric', 'Count'],
                [
                    ['Fetched', $result['fetched']],
                    ['Processed', $result['processed']],
                    ['Skipped', $result['skipped']],
                ]
            );

            $this->info('Synchronization completed successfully.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            // Report the exception through Laravel's exception handler.
            report($e);

            $this->error('Synchronization failed: '.$e->getMessage());

            return self::FAILURE;
        }

    }
}
