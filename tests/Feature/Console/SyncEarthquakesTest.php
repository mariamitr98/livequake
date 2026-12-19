<?php

use App\Models\Earthquake;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;

/*
|--------------------------------------------------------------------------
| earthquakes:sync command
|--------------------------------------------------------------------------
|
| The command is the entry point of the ingestion pipeline. Its contract
| with the scheduler is the exit code: SUCCESS, INVALID or FAILURE.
|
*/

beforeEach(function () {
    config([
        'earthquakes.usgs.retry_attempts' => 1,
        'earthquakes.usgs.retry_delay' => 0,
    ]);
});

/**
 * The scheduled event of the synchronisation command.
 */
function syncEvent(): ?Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'earthquakes:sync'));
}

it('synchronises the earthquakes and reports the summary', function () {
    fakeUsgs(readFixture('usgs_earthquakes.json'));

    $this->artisan('earthquakes:sync')
        ->expectsOutputToContain('Synchronizing earthquakes...')
        ->expectsOutputToContain('Synchronization completed successfully.')
        ->assertExitCode(Command::SUCCESS);

    expect(Earthquake::count())->toBe(3);
});

it('uses the configured default limit when no option is given', function () {
    config(['earthquakes.sync.default_limit' => 7]);

    fakeUsgs(['features' => []]);

    $this->artisan('earthquakes:sync')->assertExitCode(Command::SUCCESS);

    Http::assertSent(function ($request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['limit'] === '7';
    });
});

it('accepts a custom limit', function () {
    fakeUsgs(['features' => []]);

    $this->artisan('earthquakes:sync', ['--limit' => 10])->assertExitCode(Command::SUCCESS);

    Http::assertSent(function ($request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['limit'] === '10';
    });
});

it('accepts the lowest allowed limit', function () {
    fakeUsgs(['features' => []]);

    $this->artisan('earthquakes:sync', ['--limit' => 1])->assertExitCode(Command::SUCCESS);

    Http::assertSent(function ($request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['limit'] === '1';
    });
});

it('accepts the highest allowed limit', function () {
    fakeUsgs(['features' => []]);

    $this->artisan('earthquakes:sync', ['--limit' => 1000])->assertExitCode(Command::SUCCESS);

    Http::assertSent(function ($request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['limit'] === '1000';
    });
});

it('rejects a limit of zero', function () {
    $this->artisan('earthquakes:sync', ['--limit' => 0])
        ->expectsOutputToContain('The limit must be an integer between 1 and 1000.')
        ->assertExitCode(Command::INVALID);
});

it('rejects a negative limit', function () {
    $this->artisan('earthquakes:sync', ['--limit' => -5])
        ->assertExitCode(Command::INVALID);
});

it('rejects a limit above the maximum', function () {
    $this->artisan('earthquakes:sync', ['--limit' => 5000])
        ->assertExitCode(Command::INVALID);
});

it('rejects a limit that is not an integer', function () {
    $this->artisan('earthquakes:sync', ['--limit' => 'abc'])
        ->assertExitCode(Command::INVALID);
});

it('rejects a decimal limit', function () {
    $this->artisan('earthquakes:sync', ['--limit' => '2.5'])
        ->expectsOutputToContain('The limit must be an integer between 1 and 1000.')
        ->assertExitCode(Command::INVALID);
});

it('fails when the USGS API is unavailable', function () {
    fakeUsgs('Service Unavailable', 503);

    $this->artisan('earthquakes:sync')
        ->expectsOutputToContain('Synchronization failed')
        ->assertExitCode(Command::FAILURE);
});

it('stores nothing when the synchronisation fails', function () {
    fakeUsgs('Service Unavailable', 503);

    $this->artisan('earthquakes:sync')->assertExitCode(Command::FAILURE);

    expect(Earthquake::count())->toBe(0);
});

it('is idempotent across two consecutive runs', function () {
    fakeUsgs(readFixture('usgs_earthquakes.json'));

    $this->artisan('earthquakes:sync')->assertExitCode(Command::SUCCESS);
    $this->artisan('earthquakes:sync')->assertExitCode(Command::SUCCESS);

    expect(Earthquake::count())->toBe(3);
});

it('schedules the synchronisation every minute without overlapping', function () {
    $event = syncEvent();

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(5);
});

it('skips the run when another process holds the lock', function () {
    fakeUsgs(readFixture('usgs_earthquakes.json'));

    $event = syncEvent();

    expect($event)->not->toBeNull();

    // Simulate a concurrent run that still holds the mutex.
    $event->mutex->create($event);

    expect($event->shouldSkipDueToOverlapping())->toBeTrue()
        ->and(Http::recorded())->toBeEmpty()
        ->and(Earthquake::count())->toBe(0);
});

it('runs the synchronisation when the lock is free', function () {
    fakeUsgs(readFixture('usgs_earthquakes.json'));

    $event = syncEvent();

    expect($event)->not->toBeNull()
        ->and($event->shouldSkipDueToOverlapping())->toBeFalse();
});
