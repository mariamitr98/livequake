<?php

namespace App\Services;

use App\Models\Earthquake;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class EarthquakeService
{
    private const API_URL = 'https://earthquake.usgs.gov/fdsnws/event/1/query';

    /**
     * Fetch the latest earthquakes from USGS and synchronize
     * them with the local database.
     *
     * @return array{fetched: int, processed: int, skipped: int}
     */
    public function syncLatest(int $limit = 5): array
    {

        // Fetch earthquake data before opening a database transaction.
        $response = Http::acceptJson()
            ->timeout(20)
            ->retry(3, 500)
            ->get(self::API_URL, [
                'format' => 'geojson',
                'limit' => $limit,
                'orderby' => 'time',
            ]);

        $features = $response->throw()->json('features', []);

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
            foreach (array_chunk($records, 500) as $batch) {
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
