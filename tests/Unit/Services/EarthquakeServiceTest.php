<?php

use Carbon\CarbonImmutable;

/*
|--------------------------------------------------------------------------
| USGS GeoJSON -> Earthquake attributes
|--------------------------------------------------------------------------
|
| These tests pin down the pure transformation logic: the GeoJSON feature
| shape, the millisecond epoch handling and the GeoJSON coordinate order
| (longitude, latitude, depth). No HTTP and no database are involved.
|
*/

it('maps every attribute of a complete feature', function () {
    $mapped = mapUsgsFeature(readFixtureJson('usgs_earthquakes.json')['features'][0]);

    expect($mapped)->not->toBeNull()
        ->and($mapped['usgs_id'])->toBe('us7000abcd1')
        ->and($mapped['magnitude'])->toBe(5.4)
        ->and($mapped['place'])->toBe('120 km SSE of Tokyo, Japan')
        ->and($mapped['longitude'])->toBe(139.1234567)
        ->and($mapped['latitude'])->toBe(34.1234567)
        ->and($mapped['depth'])->toBe(42.5)
        ->and($mapped['tsunami'])->toBeFalse()
        ->and($mapped['significance'])->toBe(456)
        ->and($mapped['status'])->toBe('reviewed')
        ->and($mapped['url'])->toBe(
            'https://earthquake.usgs.gov/earthquakes/feed/v1.0/detail/us7000abcd1.geojson'
        );
});

it('converts millisecond epochs into UTC datetimes', function () {
    $mapped = mapUsgsFeature(readFixtureJson('usgs_earthquakes.json')['features'][0]);

    expect($mapped['occurred_at'])->toBeInstanceOf(CarbonImmutable::class)
        ->and($mapped['occurred_at']->getTimestamp())->toBe(1766000000)
        ->and($mapped['occurred_at']->utc()->toDateTimeString())->toBe('2025-12-17 19:33:20')
        ->and($mapped['usgs_updated_at']->getTimestamp())->toBe(1766000060)
        ->and($mapped['usgs_updated_at']->utc()->toDateTimeString())->toBe('2025-12-17 19:34:20');
});

it('does not mistake millisecond epochs for second epochs', function () {
    $mapped = mapUsgsFeature(readFixtureJson('usgs_earthquakes.json')['features'][0]);

    // Reading the timestamp as seconds would place the event more than
    // fifty thousand years in the future.
    expect($mapped['occurred_at']->year)->toBe(2025)
        ->and($mapped['usgs_updated_at']->year)->toBe(2025);
});

it('keeps the GeoJSON coordinate order of longitude, latitude and depth', function () {
    $mapped = mapUsgsFeature(readFixtureJson('usgs_earthquakes.json')['features'][2]);

    expect($mapped['longitude'])->toBe(-118.7654321)
        ->and($mapped['latitude'])->toBe(34.8765432)
        ->and($mapped['depth'])->toBe(8.75);
});

it('keeps a null place', function () {
    $mapped = mapUsgsFeature(usgsFeature(['properties' => ['place' => null]]));

    expect($mapped)->not->toBeNull()
        ->and($mapped['place'])->toBeNull();
});

it('defaults the tsunami flag to false when it is missing', function () {
    $feature = usgsFeature();
    unset($feature['properties']['tsunami']);

    $mapped = mapUsgsFeature($feature);

    expect($mapped)->not->toBeNull()
        ->and($mapped['tsunami'])->toBeFalse();
});

it('casts the tsunami flag to a boolean', function () {
    $mapped = mapUsgsFeature(usgsFeature(['properties' => ['tsunami' => 1]]));

    expect($mapped['tsunami'])->toBeTrue()
        ->and($mapped['tsunami'])->toBeBool();
});

it('defaults the significance to zero when it is missing', function () {
    $feature = usgsFeature();
    unset($feature['properties']['sig']);

    $mapped = mapUsgsFeature($feature);

    expect($mapped)->not->toBeNull()
        ->and($mapped['significance'])->toBe(0)
        ->and($mapped['significance'])->toBeInt();
});

it('defaults the status to unknown when it is missing', function () {
    $feature = usgsFeature();
    unset($feature['properties']['status']);

    $mapped = mapUsgsFeature($feature);

    expect($mapped)->not->toBeNull()
        ->and($mapped['status'])->toBe('unknown');
});

it('defaults the url to null when it is missing', function () {
    $feature = usgsFeature();
    unset($feature['properties']['url']);

    $mapped = mapUsgsFeature($feature);

    expect($mapped)->not->toBeNull()
        ->and($mapped['url'])->toBeNull();
});

it('rejects a feature without an identifier', function () {
    $feature = usgsFeature();
    unset($feature['id']);

    expect(mapUsgsFeature($feature))->toBeNull();
});

it('rejects a feature without a time', function () {
    $feature = usgsFeature();
    unset($feature['properties']['time']);

    expect(mapUsgsFeature($feature))->toBeNull();
});

it('rejects a feature without an updated timestamp', function () {
    $feature = usgsFeature();
    unset($feature['properties']['updated']);

    expect(mapUsgsFeature($feature))->toBeNull();
});

it('rejects a feature without a magnitude', function () {
    $feature = usgsFeature();
    unset($feature['properties']['mag']);

    expect(mapUsgsFeature($feature))->toBeNull();
});

it('rejects a feature without geometry', function () {
    $feature = usgsFeature();
    unset($feature['geometry']);

    expect(mapUsgsFeature($feature))->toBeNull();
});

it('rejects a feature whose coordinates are not an array', function () {
    $feature = usgsFeature();
    $feature['geometry']['coordinates'] = 'not-an-array';

    expect(mapUsgsFeature($feature))->toBeNull();
});

it('rejects a feature whose coordinates are incomplete', function () {
    $feature = usgsFeature();
    // Depth is missing.
    $feature['geometry']['coordinates'] = [139.1234567, 34.1234567];

    expect(mapUsgsFeature($feature))->toBeNull();
});

it('rejects a feature with no properties at all', function () {
    expect(mapUsgsFeature([
        'type' => 'Feature',
        'id' => 'us7000test1',
        'geometry' => ['type' => 'Point', 'coordinates' => [1, 2, 3]],
    ]))->toBeNull();
});
