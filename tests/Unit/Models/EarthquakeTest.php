<?php

use App\Models\Earthquake;
use Carbon\CarbonImmutable;

/*
|--------------------------------------------------------------------------
| Earthquake model
|--------------------------------------------------------------------------
|
| The casts are the contract between the database and the application:
| decimals, timestamps and booleans must survive the round trip in a
| predictable shape. Mass assignment guards the persistence boundary.
|
*/

it('casts the magnitude to a fixed two decimal string', function () {
    $earthquake = new Earthquake(['magnitude' => 5.4]);

    expect($earthquake->magnitude)->toBe('5.40')
        ->and($earthquake->magnitude)->toBeString();
});

it('casts the coordinates and the depth to fixed decimal strings', function () {
    $earthquake = new Earthquake([
        'latitude' => 34.1234567,
        'longitude' => 139.1234567,
        'depth' => 42.5,
    ]);

    expect($earthquake->latitude)->toBe('34.123457')
        ->and($earthquake->longitude)->toBe('139.123457')
        ->and($earthquake->depth)->toBe('42.500');
});

it('casts the timestamps to immutable datetimes', function () {
    $earthquake = new Earthquake([
        'occurred_at' => '2025-12-17 19:33:20',
        'usgs_updated_at' => '2025-12-17 19:34:20',
    ]);

    expect($earthquake->occurred_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($earthquake->usgs_updated_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($earthquake->occurred_at->utc()->toDateTimeString())->toBe('2025-12-17 19:33:20');
});

it('casts the tsunami flag to a boolean', function () {
    expect((new Earthquake(['tsunami' => 1]))->tsunami)->toBeTrue()
        ->and((new Earthquake(['tsunami' => 0]))->tsunami)->toBeFalse();
});

it('casts the significance to an integer', function () {
    expect((new Earthquake(['significance' => '456']))->significance)->toBe(456)
        ->and((new Earthquake(['significance' => 456]))->significance)->toBeInt();
});

it('mass assigns the fillable attributes', function () {
    $earthquake = new Earthquake([
        'usgs_id' => 'us7000abcd1',
        'magnitude' => 5.4,
        'place' => '120 km SSE of Tokyo, Japan',
        'significance' => 456,
    ]);

    expect($earthquake->usgs_id)->toBe('us7000abcd1')
        ->and($earthquake->place)->toBe('120 km SSE of Tokyo, Japan')
        ->and($earthquake->significance)->toBe(456);
});

it('ignores attributes that are not fillable', function () {
    $earthquake = new Earthquake([
        'usgs_id' => 'us7000abcd1',
        'id' => 999,
        'created_at' => '2020-01-01 00:00:00',
    ]);

    expect($earthquake->id)->toBeNull()
        ->and($earthquake->created_at)->toBeNull()
        ->and($earthquake->usgs_id)->toBe('us7000abcd1');
});

it('exposes the fillable attributes that the synchronisation relies on', function () {
    expect((new Earthquake)->getFillable())
        ->toContain('usgs_id', 'magnitude', 'place', 'latitude', 'longitude', 'depth', 'occurred_at')
        ->toContain('usgs_updated_at', 'tsunami', 'significance', 'status', 'url')
        ->toHaveCount(12);
});
