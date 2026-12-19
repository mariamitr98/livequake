<?php

use App\Services\EarthquakeService;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

pest()->extend(RefreshDatabase::class)->in('Feature');

beforeEach(function () {
    // A request that is not explicitly faked fails the test instead of
    // reaching the real USGS API.
    Http::preventStrayRequests();
});

/**
 * Read the raw contents of a fixture from tests/Fixtures.
 */
function readFixture(string $name): string
{
    $path = base_path('tests/Fixtures/'.$name);

    if (! is_file($path)) {
        throw new RuntimeException("Fixture [{$name}] does not exist.");
    }

    return file_get_contents($path);
}

/**
 * Read and decode a JSON fixture from tests/Fixtures.
 */
function readFixtureJson(string $name): array
{
    return json_decode(readFixture($name), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Build a complete USGS GeoJSON feature that can be tweaked per test.
 */
function usgsFeature(array $overrides = []): array
{
    return array_replace_recursive([
        'type' => 'Feature',
        'id' => 'us7000test1',
        'properties' => [
            'mag' => 4.2,
            'place' => '10 km N of Somewhere',
            'time' => 1766000000000,
            'updated' => 1766000060000,
            'tsunami' => 0,
            'sig' => 200,
            'status' => 'reviewed',
            'url' => 'https://earthquake.usgs.gov/earthquakes/feed/v1.0/detail/us7000test1.geojson',
        ],
        'geometry' => [
            'type' => 'Point',
            'coordinates' => [139.1234567, 34.1234567, 42.5],
        ],
    ], $overrides);
}

/**
 * Fake a response coming from the USGS endpoint.
 *
 * An array payload is encoded to JSON by the HTTP client itself.
 */
function fakeUsgs(array|string $payload, int $status = 200): void
{
    Http::fake([
        'earthquake.usgs.gov/*' => Http::response($payload, $status),
    ]);
}

/**
 * Reset the throttle counter of a rate limiter for a given client address.
 *
 * The throttle middleware derives its key from the limiter name and the
 * address of the caller. The Redis flavoured middleware keeps its counters
 * in a Redis hash while the default one keeps them in the cache, so both
 * have to be cleared to make a test independent from any previous run.
 */
function resetRateLimiter(string $name, string $ip): void
{
    $key = md5($name.$ip);

    Redis::connection()->del($key);

    app(RateLimiter::class)->clear($key);
}

/**
 * Invoke the service's private GeoJSON mapper.
 *
 * The mapping is the pure unit of logic we want to pin down, but it is
 * currently a private method. Reflection keeps the production code
 * untouched; extracting it into a dedicated transformer would remove
 * the need for it entirely.
 */
function mapUsgsFeature(array $feature): ?array
{
    $service = app(EarthquakeService::class);

    return (new ReflectionMethod(EarthquakeService::class, 'mapFeature'))
        ->invoke($service, $feature);
}
