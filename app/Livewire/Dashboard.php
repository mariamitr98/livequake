<?php

namespace App\Livewire;

use App\Services\EarthquakeQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class Dashboard extends Component
{
    use WithPagination;

    public string $search = '';

    public string $minimumMagnitude = '';

    public string $minimumDepth = '';

    public string $maximumDepth = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    /**
     * Validation rules for earthquake filters.
     *
     * @return array<string, string>
     */
    protected function rules(): array
    {
        return [
            'search' => 'nullable|string|max:255',
            'minimumMagnitude' => 'nullable|numeric',
            'minimumDepth' => 'nullable|numeric',
            'maximumDepth' => 'nullable|numeric'
                .($this->minimumDepth !== '' ? '|gte:minimumDepth' : ''),
            'dateFrom' => 'nullable|date_format:Y-m-d',
            'dateTo' => 'nullable|date_format:Y-m-d'
                .($this->dateFrom !== '' ? '|after_or_equal:dateFrom' : ''),
        ];
    }

    /**
     * Validate filters and reset pagination when they change.
     */
    public function updated(string $property): void
    {
        if (array_key_exists($property, $this->rules())) {
            $this->validate();

            $this->resetPage();
        }
    }

    /**
     * Clear all filters.
     */
    public function resetFilters(): void
    {
        $this->reset([
            'search',
            'minimumMagnitude',
            'minimumDepth',
            'maximumDepth',
            'dateFrom',
            'dateTo',
        ]);

        $this->resetValidation();

        $this->resetPage();
    }

    /**
     * Refresh the table after synchronization.
     */
    #[On('earthquakes-synced')]
    public function refreshEarthquakes(): void
    {
        // Livewire automatically re-renders the component.
    }

    public function render(
        EarthquakeQueryService $service
    ): View {
        $validator = Validator::make([
            'search' => $this->search,
            'minimumMagnitude' => $this->minimumMagnitude,
            'minimumDepth' => $this->minimumDepth,
            'maximumDepth' => $this->maximumDepth,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
        ], $this->rules());

        if ($validator->fails()) {
            return view('livewire.dashboard', [
                'earthquakes' => new LengthAwarePaginator([], 0, 15),
                'latestEarthquakeId' => null,
            ]);
        }

        return view('livewire.dashboard', [
            'earthquakes' => $service->getPaginated(
                filters: [
                    'search' => $this->search,
                    'minimum_magnitude' => $this->minimumMagnitude,
                    'minimum_depth' => $this->minimumDepth,
                    'maximum_depth' => $this->maximumDepth,
                    'date_from' => $this->dateFrom,
                    'date_to' => $this->dateTo,
                ],
                perPage: 15
            ),
            'latestEarthquakeId' => $service->getLatestEarthquakeId(),
        ]);
    }
}
