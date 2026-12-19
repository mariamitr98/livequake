<?php

use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| Test environment isolation
|--------------------------------------------------------------------------
|
| The suite runs against PostgreSQL and Redis, the same engines used in
| production, but on dedicated databases. These tests verify that the
| application uses the expected isolated testing configuration.
|
*/

it('runs against an isolated test database', function () {
    expect(DB::getDatabaseName())->toBe('livequake_testing');
});

it('runs against an isolated Redis database', function () {
    expect((int) config('database.redis.default.database'))
        ->toBe(2)
        ->and((int) config('database.redis.cache.database'))
        ->toBe(3);
});

it('keeps the cache and the queue in memory during the tests', function () {
    expect(config('cache.default'))->toBe('array')
        ->and(config('queue.default'))->toBe('sync')
        ->and(config('session.driver'))->toBe('array');
});
