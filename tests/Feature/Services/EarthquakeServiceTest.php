<?php

use App\Models\Earthquake;
use App\Services\EarthquakeService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
|--------------------------------------------------------------------------
| Earthquake synchronisation
|--------------------------------------------------------------------------
|
| The service is the write path of the application. These tests cover the
| contract with the USGS API, the idempotent upsert and the resilience
| against malformed payloads, using the HTTP fake so no network access
| ever happens.
|
*/

beforeEach(function () {
    // Keep the suite fast: a single attempt with no back-off delay.
    config([
        'earthquakes.usgs.retry_attempts' => 1,
        'earthquakes.usgs.retry_delay' => 0,
    ]);
});

it('persists the earthquakes returned by the USGS API', function () {
    fakeUsgs(readFixture('usgs_earthquakes.json'));

    $result = app(EarthquakeService::class)->syncLatest();

    expect($result)->toBe([
        'fetched' => 3,
        'processed' => 3,
        'skipped' => 0,
    ])->and(Earthquake::count())->toBe(3);

    $earthquake = Earthquake::where('usgs_id', 'us7000abcd1')->firstOrFail();

    expect($earthquake->magnitude)->toBe('5.40')
        ->and($earthquake->place)->toBe('120 km SSE of Tokyo, Japan')
        ->and($earthquake->latitude)->toBe('34.123457')
        ->and($earthquake->longitude)->toBe('139.123457')
        ->and($earthquake->depth)->toBe('42.500')
        ->and($earthquake->tsunami)->toBeFalse()
        ->and($earthquake->significance)->toBe(456)
        ->and($earthquake->status)->toBe('reviewed')
        ->and($earthquake->occurred_at->utc()->toDateTimeString())->toBe('2025-12-17 19:33:20')
        ->and($earthquake->usgs_updated_at->utc()->toDateTimeString())->toBe('2025-12-17 19:34:20');
});

it('stores the tsunami flag and the significance of a major event', function () {
    fakeUsgs(readFixture('usgs_earthquakes.json'));

    app(EarthquakeService::class)->syncLatest();

    $earthquake = Earthquake::where('usgs_id', 'us7000ijkl3')->firstOrFail();

    expect($earthquake->tsunami)->toBeTrue()
        ->and($earthquake->significance)->toBe(921)
        ->and($earthquake->magnitude)->toBe('6.10');
});

it('requests the USGS feed with the expected query parameters', function () {
    fakeUsgs(['features' => []]);

    app(EarthquakeService::class)->syncLatest(25);

    Http::assertSent(function (Request $request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['format'] === 'geojson'
            && $query['limit'] === '25'
            && $query['orderby'] === 'time';
    });
});

it('falls back to the configured default limit', function () {
    config(['earthquakes.sync.default_limit' => 42]);

    fakeUsgs(['features' => []]);

    app(EarthquakeService::class)->syncLatest();

    Http::assertSent(function (Request $request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['limit'] === '42';
    });
});

it('updates an existing earthquake instead of duplicating it', function () {
    Earthquake::create([
        'usgs_id' => 'us7000abcd1',
        'magnitude' => 4.1,
        'place' => 'A stale place name',
        'latitude' => 1.5,
        'longitude' => 2.5,
        'depth' => 10,
        'occurred_at' => '2025-01-01 00:00:00',
        'usgs_updated_at' => '2025-01-01 00:00:00',
        'tsunami' => false,
        'significance' => 10,
        'status' => 'automatic',
        'url' => 'https://example.test/stale.geojson',
    ]);

    fakeUsgs(readFixture('usgs_earthquakes.json'));

    $result = app(EarthquakeService::class)->syncLatest();

    expect(Earthquake::count())->toBe(3)
        ->and($result['processed'])->toBe(3);

    $earthquake = Earthquake::where('usgs_id', 'us7000abcd1')->firstOrFail();

    expect($earthquake->magnitude)->toBe('5.40')
        ->and($earthquake->place)->toBe('120 km SSE of Tokyo, Japan')
        ->and($earthquake->status)->toBe('reviewed');
});

it('does not create duplicates when the same event is synchronised twice', function () {
    fakeUsgs(readFixture('usgs_earthquakes.json'));

    app(EarthquakeService::class)->syncLatest();
    app(EarthquakeService::class)->syncLatest();

    expect(Earthquake::count())->toBe(3);
});

it('deduplicates features that share the same USGS identifier', function () {
    $payload = readFixtureJson('usgs_earthquakes.json');

    // The very same event, twice, the second one with a revised magnitude.
    $payload['features'][] = $payload['features'][0];
    $payload['features'][] = array_replace_recursive(
        $payload['features'][0],
        ['properties' => ['mag' => 6.9]]
    );

    fakeUsgs($payload);

    $result = app(EarthquakeService::class)->syncLatest();

    expect($result['fetched'])->toBe(5)
        ->and($result['processed'])->toBe(3)
        ->and($result['skipped'])->toBe(0)
        ->and(Earthquake::count())->toBe(3)
        ->and(Earthquake::where('usgs_id', 'us7000abcd1')->firstOrFail()->magnitude)->toBe('6.90');
});

it('skips features that are missing required data', function () {
    fakeUsgs([
        'features' => [
            ['id' => 'broken-1', 'properties' => ['mag' => 4.2], 'geometry' => ['coordinates' => [1, 2, 3]]],
            ['id' => 'broken-2', 'properties' => ['time' => 1766000000000, 'updated' => 1766000060000, 'mag' => 4.2]],
            ['id' => 'broken-3', 'properties' => ['time' => 1766000000000, 'updated' => 1766000060000, 'mag' => 4.2], 'geometry' => ['coordinates' => [1, 2]]],
            ['id' => 'broken-4', 'properties' => ['updated' => 1766000060000, 'mag' => 4.2], 'geometry' => ['coordinates' => [1, 2, 3]]],
        ],
    ]);

    $result = app(EarthquakeService::class)->syncLatest();

    expect($result['fetched'])->toBe(4)
        ->and($result['processed'])->toBe(0)
        ->and($result['skipped'])->toBe(4)
        ->and(Earthquake::count())->toBe(0);
});

it('processes a payload that mixes valid and invalid features', function () {
    $payload = readFixtureJson('usgs_earthquakes.json');

    // A feature without a magnitude cannot be persisted.
    unset($payload['features'][1]['properties']['mag']);

    fakeUsgs($payload);

    $result = app(EarthquakeService::class)->syncLatest();

    expect($result['fetched'])->toBe(3)
        ->and($result['processed'])->toBe(2)
        ->and($result['skipped'])->toBe(1)
        ->and(Earthquake::count())->toBe(2)
        ->and(Earthquake::pluck('usgs_id')->all())->toContain('us7000abcd1', 'us7000ijkl3')
        ->not->toContain('us7000efgh2');
});

it('handles an empty USGS response', function () {
    fakeUsgs(['type' => 'FeatureCollection', 'features' => []]);

    $result = app(EarthquakeService::class)->syncLatest();

    expect($result)->toBe([
        'fetched' => 0,
        'processed' => 0,
        'skipped' => 0,
    ])->and(Earthquake::count())->toBe(0);
});

it('treats a malformed JSON response as an empty feed', function () {
    Log::spy();

    fakeUsgs('{ this is not json', 200);

    $result = app(EarthquakeService::class)->syncLatest();

    expect($result)->toBe([
        'fetched' => 0,
        'processed' => 0,
        'skipped' => 0,
    ])->and(Earthquake::count())->toBe(0);

    Log::shouldHaveReceived('warning')->once();
});

it('retries after a temporary USGS API failure', function () {
    config([
        'earthquakes.usgs.retry_attempts' => 3,
        'earthquakes.usgs.retry_delay' => 0,
    ]);

    Http::fake([
        'earthquake.usgs.gov/*' => Http::sequence()
            ->push('Service Unavailable', 503)
            ->push(readFixture('usgs_earthquakes.json'), 200),
    ]);

    $result = app(EarthquakeService::class)->syncLatest();

    expect($result['fetched'])->toBe(3)
        ->and($result['processed'])->toBe(3)
        ->and(Earthquake::count())->toBe(3);

    Http::assertSentCount(2);
});

it('gives up after the configured number of attempts', function () {
    config([
        'earthquakes.usgs.retry_attempts' => 3,
        'earthquakes.usgs.retry_delay' => 0,
    ]);

    Http::fake([
        'earthquake.usgs.gov/*' => Http::response('Service Unavailable', 503),
    ]);

    expect(fn () => app(EarthquakeService::class)->syncLatest())
        ->toThrow(RequestException::class);

    Http::assertSentCount(3);
});

it('fails when the USGS API returns an error', function () {
    fakeUsgs('Service Unavailable', 503);

    expect(fn () => app(EarthquakeService::class)->syncLatest())
        ->toThrow(RequestException::class);
});

it('persists nothing when the USGS API returns an error', function () {
    fakeUsgs('Service Unavailable', 503);

    expect(fn () => app(EarthquakeService::class)->syncLatest())
        ->toThrow(RequestException::class);

    expect(Earthquake::count())->toBe(0);
});

it('keeps the previously stored earthquakes when the API fails', function () {
    // The first call succeeds, the second one fails. A single sequence is
    // needed because a second fake would not replace the first one.
    Http::fake([
        'earthquake.usgs.gov/*' => Http::sequence()
            ->push(readFixture('usgs_earthquakes.json'), 200)
            ->push('Service Unavailable', 503),
    ]);

    app(EarthquakeService::class)->syncLatest();

    expect(Earthquake::count())->toBe(3);

    expect(fn () => app(EarthquakeService::class)->syncLatest())
        ->toThrow(RequestException::class);

    expect(Earthquake::count())->toBe(3);
});

it('writes the records in batches', function () {
    config(['earthquakes.sync.batch_size' => 2]);

    fakeUsgs(readFixture('usgs_earthquakes.json'));

    $queries = [];

    DB::listen(function ($query) use (&$queries) {
        $queries[] = strtolower($query->sql);
    });

    app(EarthquakeService::class)->syncLatest();

    $inserts = array_filter(
        $queries,
        fn (string $sql): bool => str_contains($sql, 'insert into') && str_contains($sql, 'earthquakes')
    );

    expect($inserts)->toHaveCount(2)
        ->and(Earthquake::count())->toBe(3);
});

it('rolls back every batch when a later batch fails', function () {
    config(['earthquakes.sync.batch_size' => 2]);

    $payload = readFixtureJson('usgs_earthquakes.json');

    // The third feature belongs to the second batch and breaks the insert,
    // so the first batch has to be rolled back as well.
    unset($payload['features'][2]['properties']['url']);

    fakeUsgs($payload);

    expect(fn () => app(EarthquakeService::class)->syncLatest())
        ->toThrow(QueryException::class);

    expect(Earthquake::count())->toBe(0);
});
