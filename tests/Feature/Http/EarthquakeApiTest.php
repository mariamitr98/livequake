<?php

use App\Models\Earthquake;
use Carbon\CarbonImmutable;
use Database\Factories\EarthquakeFactory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;

/*
|--------------------------------------------------------------------------
| Earthquake REST API
|--------------------------------------------------------------------------
|
| The public read endpoint of the application. The payload shape and the
| rate limiting are part of the contract with third party consumers.
|
| Every test uses its own client address, because the rate limiter is keyed
| by the address of the caller. That keeps the tests independent from each
| other and from the counters of a previous run.
|
*/

function apiClientIp(): string
{
    // A random address of the private range keeps the throttle counters of
    // the tests isolated from each other and from a previous run.
    return '10.'.fake()->numberBetween(0, 255).'.'.fake()->numberBetween(0, 255).'.'.fake()->numberBetween(1, 254);
}

beforeEach(function () {
    $ip = apiClientIp();

    $this->withServerVariables(array_merge($this->serverVariables, [
        'REMOTE_ADDR' => $ip,
    ]));

    resetRateLimiter('earthquakes', $ip);
});

it('returns an empty list when no earthquake has been recorded', function () {
    $response = $this->getJson('/api/earthquakes');

    $response->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('total', 0)
        ->assertJsonPath('per_page', 20);
});

it('returns the stored earthquakes in a paginated payload', function () {
    EarthquakeFactory::new()->count(3)->create();

    $response = $this->getJson('/api/earthquakes');

    $response->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('per_page', 20)
        ->assertJsonPath('total', 3)
        ->assertJsonStructure([
            'current_page',
            'data' => [
                [
                    'id',
                    'usgs_id',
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
                    'created_at',
                    'updated_at',
                ],
            ],
            'first_page_url',
            'from',
            'last_page',
            'last_page_url',
            'links',
            'next_page_url',
            'path',
            'prev_page_url',
            'to',
            'total',
        ]);
});

it('orders the earthquakes from the most recent to the oldest', function () {
    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000oldest',
        'occurred_at' => '2025-01-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000newest',
        'occurred_at' => '2025-06-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000middle',
        'occurred_at' => '2025-03-01 00:00:00',
    ]);

    $response = $this->getJson('/api/earthquakes');

    $response->assertOk();

    expect(collect($response->json('data'))->pluck('usgs_id')->all())->toBe([
        'us7000newest',
        'us7000middle',
        'us7000oldest',
    ]);
});

it('paginates the results with twenty records per page', function () {
    EarthquakeFactory::new()->count(25)->create();

    $response = $this->getJson('/api/earthquakes');

    $response->assertOk()
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('total', 25)
        ->assertJsonPath('last_page', 2);
});

it('returns the remaining records on the second page', function () {
    EarthquakeFactory::new()->count(25)->create();

    $response = $this->getJson('/api/earthquakes?page=2');

    $response->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('current_page', 2);
});

it('exposes the earthquake attributes with the expected types', function () {
    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000abcd1',
        'magnitude' => 5.4,
        'place' => '120 km SSE of Tokyo, Japan',
        'latitude' => 34.123457,
        'longitude' => 139.123457,
        'depth' => 42.5,
        'occurred_at' => '2025-12-17 19:33:20',
        'tsunami' => true,
        'significance' => 456,
        'status' => 'reviewed',
    ]);

    $response = $this->getJson('/api/earthquakes');

    $response->assertOk();

    $earthquake = $response->json('data.0');

    expect($earthquake['usgs_id'])->toBe('us7000abcd1')
        ->and($earthquake['magnitude'])->toBe('5.40')
        ->and($earthquake['place'])->toBe('120 km SSE of Tokyo, Japan')
        ->and($earthquake['tsunami'])->toBeTrue()
        ->and($earthquake['significance'])->toBe(456)
        ->and($earthquake['occurred_at'])->toStartWith('2025-12-17');
});

it('rate limits the endpoint after thirty requests per minute', function () {
    EarthquakeFactory::new()->count(3)->create();

    for ($request = 1; $request <= 30; $request++) {
        $this->getJson('/api/earthquakes')
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', 30);
    }

    $this->getJson('/api/earthquakes')->assertStatus(429);
});

it('counts the requests per client address', function () {
    $this->getJson('/api/earthquakes')->assertOk();
    $this->getJson('/api/earthquakes')->assertOk();

    // Another caller starts from zero.
    $otherIp = '198.51.100.'.fake()->numberBetween(1, 254);

    resetRateLimiter('earthquakes', $otherIp);

    $this->withServerVariables(array_merge($this->serverVariables, [
        'REMOTE_ADDR' => $otherIp,
    ]))->getJson('/api/earthquakes')
        ->assertOk()
        ->assertHeader('X-RateLimit-Remaining', 29);
});

it('accepts requests again once the rate limit window has passed', function () {
    // A five second window keeps the test reliable while staying fast.
    RateLimiter::for('earthquakes', fn () => Limit::perSecond(30, 5)->by(request()->ip()));

    // The first request opens the window.
    $this->getJson('/api/earthquakes')->assertOk();

    // Twenty nine more requests fill it up.
    for ($request = 2; $request <= 30; $request++) {
        $this->getJson('/api/earthquakes')->assertOk();
    }

    // The thirty first one is rejected.
    $this->getJson('/api/earthquakes')->assertStatus(429);

    sleep(6);

    // Once the window has passed the caller is served again.
    $this->getJson('/api/earthquakes')->assertOk();
});

it('returns both the internal id and the USGS identifier', function () {
    $earthquake = EarthquakeFactory::new()->create();

    $response = $this->getJson('/api/earthquakes');

    $response->assertOk();

    expect($response->json('data.0.id'))->toBe($earthquake->id)
        ->and($response->json('data.0.usgs_id'))->toBe($earthquake->usgs_id);
});

it('returns earthquakes with valid coordinates for the map', function () {
    EarthquakeFactory::new()->count(3)->create();

    $response = $this->getJson('/api/earthquakes/map');

    $response->assertOk()
        ->assertJsonCount(3, 'data');

    foreach ($response->json('data') as $earthquake) {
        expect($earthquake['latitude'])->not->toBeNull()
            ->and($earthquake['longitude'])->not->toBeNull();
    }
});

it('returns map earthquakes in descending occurrence order', function () {
    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000oldest',
        'occurred_at' => '2025-01-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000newest',
        'occurred_at' => '2025-06-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000middle',
        'occurred_at' => '2025-03-01 00:00:00',
    ]);

    $response = $this->getJson('/api/earthquakes/map');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                [
                    'id',
                    'usgs_id',
                    'magnitude',
                    'place',
                    'latitude',
                    'longitude',
                    'depth',
                    'occurred_at',
                    'tsunami',
                    'significance',
                    'url',
                ],
            ],
        ]);

    expect(collect($response->json('data'))->pluck('usgs_id')->all())->toBe([
        'us7000newest',
        'us7000middle',
        'us7000oldest',
    ]);
});

it('limits the map response to five hundred earthquakes', function () {
    EarthquakeFactory::new()->count(501)->create();

    $response = $this->getJson('/api/earthquakes/map');

    $response->assertOk()
        ->assertJsonCount(500, 'data');
});

it('returns empty statistics when no earthquakes have been recorded', function () {
    $response = $this->getJson('/api/earthquakes/statistics');

    $response->assertOk()
        ->assertJsonStructure([
            'generated_at',
            'last_24_hours' => [
                'total',
                'strong',
                'maximum_magnitude',
                'average_magnitude',
            ],
            'last_7_days' => [
                'total',
                'strong',
                'maximum_magnitude',
                'average_magnitude',
            ],
            'charts' => [
                'hourly',
                'magnitude_distribution',
                'depth_distribution',
            ],
        ])
        ->assertJsonPath('last_24_hours.total', 0)
        ->assertJsonPath('last_24_hours.strong', 0)
        ->assertJsonPath('last_24_hours.maximum_magnitude', null)
        ->assertJsonPath('last_24_hours.average_magnitude', null)
        ->assertJsonPath('last_7_days.total', 0);
});

it('calculates earthquake statistics and chart distributions correctly', function () {
    CarbonImmutable::setTestNow('2026-12-19 12:00:00 UTC');

    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000stats1',
        'magnitude' => 5.5,
        'depth' => 5,
        'occurred_at' => CarbonImmutable::now()->subHour(),
    ]);

    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000stats2',
        'magnitude' => 4.0,
        'depth' => 20,
        'occurred_at' => CarbonImmutable::now()->subHours(5),
    ]);

    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000stats3',
        'magnitude' => 2.5,
        'depth' => 50,
        'occurred_at' => CarbonImmutable::now()->subHours(26),
    ]);

    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000stats4',
        'magnitude' => 1.5,
        'depth' => 100,
        'occurred_at' => CarbonImmutable::now()->subDays(3),
    ]);

    // Outside the seven-day window.
    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000stats5',
        'magnitude' => 6.0,
        'depth' => 150,
        'occurred_at' => CarbonImmutable::now()->subDays(8),
    ]);

    $response = $this->getJson('/api/earthquakes/statistics');

    CarbonImmutable::setTestNow();

    $response->assertOk()
        ->assertJsonPath('last_24_hours.total', 2)
        ->assertJsonPath('last_24_hours.strong', 2)
        ->assertJsonPath('last_24_hours.maximum_magnitude', 5.5)
        ->assertJsonPath('last_24_hours.average_magnitude', 4.75)
        ->assertJsonPath('last_7_days.total', 4)
        ->assertJsonPath('last_7_days.strong', 2)
        ->assertJsonPath('last_7_days.maximum_magnitude', 5.5)
        ->assertJsonPath('last_7_days.average_magnitude', 3.38)
        ->assertJsonCount(2, 'charts.hourly')
        ->assertJsonCount(4, 'charts.magnitude_distribution')
        ->assertJsonCount(4, 'charts.depth_distribution');

    expect(collect($response->json('charts.magnitude_distribution'))
        ->pluck('total')->sum())->toBe(4)
        ->and(collect($response->json('charts.depth_distribution'))
            ->pluck('total')->sum())->toBe(4);
});

it('excludes earthquakes with out-of-range coordinates from the map', function () {
    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000valid',
        'place' => 'Valid coordinates',
        'latitude' => 37.9838,
        'longitude' => 23.7275,
    ]);

    EarthquakeFactory::new()->create([
        'usgs_id' => 'us7000invalid',
        'place' => 'Invalid coordinates',
        'latitude' => 95,
        'longitude' => 200,
    ]);

    $response = $this->getJson('/api/earthquakes/map');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.usgs_id', 'us7000valid');
});
