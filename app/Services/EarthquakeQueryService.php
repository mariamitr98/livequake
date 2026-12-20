<?php

namespace App\Services;

use App\Models\Earthquake;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EarthquakeQueryService
{
    /**
     * Return a paginated list of earthquakes with optional filters.
     *
     * @param array{
     *     search?: string,
     *     minimum_magnitude?: string,
     *     minimum_depth?: string,
     *     maximum_depth?: string,
     *     date_from?: string,
     *     date_to?: string
     * } $filters
     * @return LengthAwarePaginator<int, Earthquake>
     */
    public function getPaginated(
        array $filters = [],
        int $perPage = 20
    ): LengthAwarePaginator {
        $query = Earthquake::query();

        $search = trim($filters['search'] ?? '');

        if ($search !== '') {
            $query->where('place', 'ilike', "%{$search}%");
        }

        $numericFilters = [
            'minimum_magnitude' => ['magnitude', '>='],
            'minimum_depth' => ['depth', '>='],
            'maximum_depth' => ['depth', '<='],
        ];

        foreach ($numericFilters as $key => [$column, $operator]) {
            $value = $filters[$key] ?? '';

            if ($value !== '' && is_numeric($value)) {
                $query->where($column, $operator, (float) $value);
            }
        }

        if (($filters['date_from'] ?? '') !== '') {
            $query->whereDate(
                'occurred_at',
                '>=',
                $filters['date_from']
            );
        }

        if (($filters['date_to'] ?? '') !== '') {
            $query->whereDate(
                'occurred_at',
                '<=',
                $filters['date_to']
            );
        }

        return $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Return the ID of the most recent earthquake.
     */
    public function getLatestEarthquakeId(): ?int
    {
        return Earthquake::query()
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->value('id');
    }
}
