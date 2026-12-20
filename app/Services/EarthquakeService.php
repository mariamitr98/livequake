<?php

namespace App\Services;

use App\Events\EarthquakesSynced;
use App\Models\Earthquake;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EarthquakeService
{
    /**
     * Fetch the latest earthquakes from USGS and synchronize
     * them with the local database.
     *
     * @return array{fetched: int, processed: int, skipped: int}
     */
    public function syncLatest(?int $limit = null): array
    {
        $limit ??= config('earthquakes.sync.default_limit');

        // Fetch earthquake data before opening a database transaction.
        $response = Http::acceptJson()
            ->timeout(config('earthquakes.usgs.timeout'))
            ->retry(
                config('earthquakes.usgs.retry_attempts'),
                config('earthquakes.usgs.retry_delay')
            )
            ->get(config('earthquakes.usgs.url'), [
                'format' => 'geojson',
                'limit' => $limit,
                'orderby' => 'time',
            ]);

        $response->throw();

        $payload = $response->json();

        // An invalid JSON body decodes to null: treat it as an empty feed,
        // but never silently, otherwise a broken upstream feed would look
        // exactly like a quiet day.
        if (! is_array($payload)) {
            Log::warning('The USGS earthquake feed returned an invalid JSON payload.', [
                'url' => config('earthquakes.usgs.url'),
            ]);

            $features = [];
        } else {
            $features = is_array($payload['features'] ?? null) ? $payload['features'] : [];
        }

        $records = [];
        $skipped = 0;

        // Transform USGS features into database-ready records.
        foreach ($features as $feature) {
            $data = $this->mapFeature($feature);

            if ($data === null) {
                $skipped++;

                continue;
            }

            // Deduplicate records using the unique USGS identifier.
            $records[$data['usgs_id']] = $data;
        }

        $records = array_values($records);

        // Ensure all batches are committed or rolled back together.
        $processed = DB::transaction(function () use ($records) {
            $processed = 0;

            // Process records in batches to reduce database queries
            // and avoid exceeding database parameter limits.
            foreach (array_chunk($records, config('earthquakes.sync.batch_size')) as $batch) {
                $processed += Earthquake::upsert(
                    $batch,
                    ['usgs_id'],
                    [
                        'magnitude',
                        'place',
                        'latitude',
                        'longitude',
                        'depth',
                        'occurred_at',
                        'usgs_updated_at',
                        'tsunami',
                        'significance',
                        'status',
                        'url',
                    ]
                );
            }

            return $processed;
        });

        // Broadcast only after the database transaction has succeeded.
        if ($processed > 0) {
            EarthquakesSynced::dispatch($processed);
        }

        return [
            'fetched' => count($features),
            'processed' => $processed,
            'skipped' => $skipped,
        ];
    }

    /**
     * Map a USGS GeoJSON feature to the Earthquake model attributes.
     *
     * Return null when required data is missing.
     *
     * @param  array<string, mixed>  $feature  A GeoJSON feature as returned by the USGS API.
     * @return array<string, mixed>|null The attributes of the earthquake, or null when the feature is incomplete.
     */
    private function mapFeature(array $feature): ?array
    {
        $properties = $feature['properties'] ?? [];
        $coordinates = $feature['geometry']['coordinates'] ?? null;

        // Skip incomplete features that cannot be safely persisted.
        if (
            ! isset($feature['id']) ||
            ! isset($properties['time']) ||
            ! isset($properties['updated']) ||
            ! isset($properties['mag']) ||
            ! is_array($coordinates) ||
            ! isset($coordinates[0], $coordinates[1], $coordinates[2])
        ) {
            return null;
        }

        // GeoJSON coordinates follow longitude, latitude, depth order.
        // USGS timestamps are provided in Unix milliseconds.
        return [
            'usgs_id' => $feature['id'],
            'magnitude' => $properties['mag'],
            'place' => $properties['place'] ?? null,
            'longitude' => $coordinates[0],
            'latitude' => $coordinates[1],
            'depth' => $coordinates[2],
            'occurred_at' => CarbonImmutable::createFromTimestampMs(
                $properties['time']
            ),
            'usgs_updated_at' => CarbonImmutable::createFromTimestampMs(
                $properties['updated']
            ),
            'tsunami' => (bool) ($properties['tsunami'] ?? false),
            'significance' => (int) ($properties['sig'] ?? 0),
            'status' => $properties['status'] ?? 'unknown',
            'url' => $properties['url'] ?? null,
        ];
    }
}
