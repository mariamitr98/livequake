<?php

use App\Livewire\Dashboard;
use Database\Factories\EarthquakeFactory;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Livewire Earthquake Dashboard
|--------------------------------------------------------------------------
|
| Verify earthquake rendering, filtering, pagination, validation and
| component refresh after earthquake synchronization.
|
*/

it('renders the dashboard component on the public page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSeeLivewire(Dashboard::class);
});

it('displays an empty state when no earthquakes exist', function () {
    Livewire::test(Dashboard::class)
        ->assertSee('No earthquakes found.');
});

it('displays stored earthquakes', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Athens, Greece',
        'magnitude' => 4.5,
        'depth' => 12.5,
    ]);

    Livewire::test(Dashboard::class)
        ->assertSee('Athens, Greece')
        ->assertSee('4.50')
        ->assertSee('12.5 km');
});

it('orders earthquakes from the newest to the oldest', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Oldest earthquake',
        'occurred_at' => '2025-01-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Newest earthquake',
        'occurred_at' => '2025-06-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Middle earthquake',
        'occurred_at' => '2025-03-01 00:00:00',
    ]);

    Livewire::test(Dashboard::class)
        ->assertSeeInOrder([
            'Newest earthquake',
            'Middle earthquake',
            'Oldest earthquake',
        ]);
});

it('searches earthquake locations case insensitively', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Athens, Greece',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Tokyo, Japan',
    ]);

    Livewire::test(Dashboard::class)
        ->set('search', 'athens')
        ->assertSee('Athens, Greece')
        ->assertDontSee('Tokyo, Japan')
        ->assertHasNoErrors();
});

it('filters earthquakes by minimum magnitude', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Low magnitude earthquake',
        'magnitude' => 2.5,
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Boundary magnitude earthquake',
        'magnitude' => 4.0,
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'High magnitude earthquake',
        'magnitude' => 5.5,
    ]);

    Livewire::test(Dashboard::class)
        ->set('minimumMagnitude', '4')
        ->assertSee('Boundary magnitude earthquake')
        ->assertSee('High magnitude earthquake')
        ->assertDontSee('Low magnitude earthquake')
        ->assertHasNoErrors();
});

it('filters earthquakes by minimum depth', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Shallow earthquake',
        'depth' => 5,
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Deep earthquake',
        'depth' => 50,
    ]);

    Livewire::test(Dashboard::class)
        ->set('minimumDepth', '20')
        ->assertSee('Deep earthquake')
        ->assertDontSee('Shallow earthquake')
        ->assertHasNoErrors();
});

it('filters earthquakes by maximum depth', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Shallow earthquake',
        'depth' => 5,
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Deep earthquake',
        'depth' => 50,
    ]);

    Livewire::test(Dashboard::class)
        ->set('maximumDepth', '20')
        ->assertSee('Shallow earthquake')
        ->assertDontSee('Deep earthquake')
        ->assertHasNoErrors();
});

it('filters earthquakes within a depth range', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Shallow earthquake',
        'depth' => 5,
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Intermediate earthquake',
        'depth' => 30,
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Deep earthquake',
        'depth' => 100,
    ]);

    Livewire::test(Dashboard::class)
        ->set('minimumDepth', '10')
        ->set('maximumDepth', '50')
        ->assertSee('Intermediate earthquake')
        ->assertDontSee('Shallow earthquake')
        ->assertDontSee('Deep earthquake')
        ->assertHasNoErrors();
});

it('filters earthquakes within an inclusive date range', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Before date range',
        'occurred_at' => '2025-01-01 12:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Start date earthquake',
        'occurred_at' => '2025-03-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'End date earthquake',
        'occurred_at' => '2025-03-31 23:59:59',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'After date range',
        'occurred_at' => '2025-06-01 12:00:00',
    ]);

    Livewire::test(Dashboard::class)
        ->set('dateFrom', '2025-03-01')
        ->set('dateTo', '2025-03-31')
        ->assertSee('Start date earthquake')
        ->assertSee('End date earthquake')
        ->assertDontSee('Before date range')
        ->assertDontSee('After date range')
        ->assertHasNoErrors();
});

it('combines multiple earthquake filters', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Athens matching earthquake',
        'magnitude' => 5.5,
        'depth' => 20,
        'occurred_at' => '2025-03-15 12:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Athens weak earthquake',
        'magnitude' => 2.5,
        'depth' => 20,
        'occurred_at' => '2025-03-15 12:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Athens deep earthquake',
        'magnitude' => 5.5,
        'depth' => 100,
        'occurred_at' => '2025-03-15 12:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Athens old earthquake',
        'magnitude' => 5.5,
        'depth' => 20,
        'occurred_at' => '2025-01-01 12:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Tokyo earthquake',
        'magnitude' => 5.5,
        'depth' => 20,
        'occurred_at' => '2025-03-15 12:00:00',
    ]);

    Livewire::test(Dashboard::class)
        ->set('search', 'Athens')
        ->set('minimumMagnitude', '4')
        ->set('minimumDepth', '10')
        ->set('maximumDepth', '50')
        ->set('dateFrom', '2025-03-01')
        ->set('dateTo', '2025-03-31')
        ->assertSee('Athens matching earthquake')
        ->assertDontSee('Athens weak earthquake')
        ->assertDontSee('Athens deep earthquake')
        ->assertDontSee('Athens old earthquake')
        ->assertDontSee('Tokyo earthquake')
        ->assertHasNoErrors();
});

it('rejects invalid numeric filters', function (string $property) {
    Livewire::test(Dashboard::class)
        ->set($property, 'invalid')
        ->assertHasErrors([$property => 'numeric']);
})->with([
    'minimumMagnitude',
    'minimumDepth',
    'maximumDepth',
]);

it('rejects an invalid depth range', function () {
    Livewire::test(Dashboard::class)
        ->set('minimumDepth', '50')
        ->set('maximumDepth', '10')
        ->assertHasErrors(['maximumDepth' => 'gte']);
});

it('rejects invalid date formats', function (string $property) {
    Livewire::test(Dashboard::class)
        ->set($property, 'invalid-date')
        ->assertHasErrors([$property => 'date_format']);
})->with([
    'dateFrom',
    'dateTo',
]);

it('rejects an invalid date range', function () {
    Livewire::test(Dashboard::class)
        ->set('dateFrom', '2025-06-01')
        ->set('dateTo', '2025-01-01')
        ->assertHasErrors(['dateTo' => 'after_or_equal']);
});

it('rejects search strings longer than 255 characters', function () {
    Livewire::test(Dashboard::class)
        ->set('search', str_repeat('a', 256))
        ->assertHasErrors(['search' => 'max']);
});

it('paginates earthquakes with fifteen records per page', function () {
    EarthquakeFactory::new()->count(15)->create([
        'place' => 'Recent earthquake',
        'occurred_at' => '2025-06-01 12:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Old earthquake on second page',
        'occurred_at' => '2025-01-01 12:00:00',
    ]);

    Livewire::test(Dashboard::class)
        ->assertSee('Recent earthquake')
        ->assertDontSee('Old earthquake on second page')
        ->call('nextPage')
        ->assertSet('paginators.page', 2)
        ->assertSee('Old earthquake on second page')
        ->assertDontSee('Recent earthquake');
});

it('resets pagination when a filter changes', function () {
    EarthquakeFactory::new()->count(20)->create([
        'place' => 'Athens, Greece',
    ]);

    Livewire::test(Dashboard::class)
        ->call('nextPage')
        ->assertSet('paginators.page', 2)
        ->set('search', 'Athens')
        ->assertSet('paginators.page', 1);
});

it('resets all filters and pagination', function () {
    Livewire::test(Dashboard::class)
        ->set('search', 'Athens')
        ->set('minimumMagnitude', '4')
        ->set('minimumDepth', '10')
        ->set('maximumDepth', '50')
        ->set('dateFrom', '2025-01-01')
        ->set('dateTo', '2025-12-31')
        ->call('setPage', 2)
        ->call('resetFilters')
        ->assertSet('search', '')
        ->assertSet('minimumMagnitude', '')
        ->assertSet('minimumDepth', '')
        ->assertSet('maximumDepth', '')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertSet('paginators.page', 1)
        ->assertHasNoErrors();
});

it('clears validation errors when filters are reset', function () {
    Livewire::test(Dashboard::class)
        ->set('minimumMagnitude', 'invalid')
        ->assertHasErrors(['minimumMagnitude'])
        ->call('resetFilters')
        ->assertSet('minimumMagnitude', '')
        ->assertHasNoErrors();
});

it('refreshes the table after earthquake synchronization', function () {
    $component = Livewire::test(Dashboard::class)
        ->assertSee('No earthquakes found.');

    EarthquakeFactory::new()->create([
        'place' => 'New synchronized earthquake',
    ]);

    $component
        ->dispatch('earthquakes-synced')
        ->assertSee('New synchronized earthquake')
        ->assertDontSee('No earthquakes found.');
});

it('preserves active filters when earthquakes are synchronized', function () {
    $component = Livewire::test(Dashboard::class)
        ->set('search', 'Athens')
        ->set('minimumMagnitude', '4');

    EarthquakeFactory::new()->create([
        'place' => 'Athens synchronized earthquake',
        'magnitude' => 5.5,
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Tokyo synchronized earthquake',
        'magnitude' => 6.0,
    ]);

    $component
        ->dispatch('earthquakes-synced')
        ->assertSet('search', 'Athens')
        ->assertSet('minimumMagnitude', '4')
        ->assertSee('Athens synchronized earthquake')
        ->assertDontSee('Tokyo synchronized earthquake');
});

it('preserves the current page when earthquakes are synchronized', function () {
    EarthquakeFactory::new()->count(20)->create();

    Livewire::test(Dashboard::class)
        ->call('nextPage')
        ->assertSet('paginators.page', 2)
        ->dispatch('earthquakes-synced')
        ->assertSet('paginators.page', 2);
});

it('marks only the globally latest earthquake', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Older earthquake',
        'occurred_at' => '2025-01-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Newest earthquake',
        'occurred_at' => '2025-06-01 00:00:00',
    ]);

    $component = Livewire::test(Dashboard::class);

    $component
        ->assertSee('Latest')
        ->assertSeeInOrder([
            'Latest',
            'Newest earthquake',
            'Older earthquake',
        ]);
});

it('does not mark an earthquake on the second page as latest', function () {
    EarthquakeFactory::new()->count(15)->create([
        'place' => 'Recent earthquake',
        'occurred_at' => '2025-06-01 12:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Older earthquake on second page',
        'occurred_at' => '2025-01-01 12:00:00',
    ]);

    Livewire::test(Dashboard::class)
        ->assertSee('Latest')
        ->call('nextPage')
        ->assertSee('Older earthquake on second page')
        ->assertDontSee('Latest');
});

it('does not mark an older filtered earthquake as latest', function () {
    EarthquakeFactory::new()->create([
        'place' => 'Newest Tokyo earthquake',
        'occurred_at' => '2025-06-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Older Athens earthquake',
        'occurred_at' => '2025-01-01 00:00:00',
    ]);

    Livewire::test(Dashboard::class)
        ->set('search', 'Athens')
        ->assertSee('Older Athens earthquake')
        ->assertDontSee('Newest Tokyo earthquake')
        ->assertDontSee('Latest');
});

it('marks the highest ID as latest when occurrence times are equal', function () {
    EarthquakeFactory::new()->create([
        'place' => 'First earthquake',
        'occurred_at' => '2025-06-01 00:00:00',
    ]);

    EarthquakeFactory::new()->create([
        'place' => 'Second earthquake',
        'occurred_at' => '2025-06-01 00:00:00',
    ]);

    Livewire::test(Dashboard::class)
        ->assertSeeInOrder([
            'Latest',
            'Second earthquake',
            'First earthquake',
        ]);
});
