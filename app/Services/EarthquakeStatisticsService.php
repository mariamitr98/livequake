<?php

namespace App\Services;

use App\Models\Earthquake;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EarthquakeStatisticsService
{
    /**
     * Generate earthquake statistics for the dashboard.
     *
     * @return array{
     *     generated_at: string,
     *     last_24_hours: array{
     *         total: int,
     *         strong: int,
     *         maximum_magnitude: float|null,
     *         average_magnitude: float|null
     *     },
     *     last_7_days: array{
     *         total: int,
     *         strong: int,
     *         maximum_magnitude: float|null,
     *         average_magnitude: float|null
     *     },
     *     charts: array{
     *         hourly: Collection<int, array{hour: string, total: int}>,
     *         magnitude_distribution: Collection<int, array{label: string, total: int}>,
     *         depth_distribution: Collection<int, array{label: string, total: int}>
     *     }
     * }
     */
    public function getStatistics(): array
    {
        $now = CarbonImmutable::now('UTC');
        $last24Hours = $now->subHours(24);
        $last7Days = $now->subDays(7);

        $last24Query = Earthquake::query()
            ->where('occurred_at', '>=', $last24Hours);

        $last7Query = Earthquake::query()
            ->where('occurred_at', '>=', $last7Days);

        $last24 = [
            'total' => (clone $last24Query)->count(),
            'strong' => (clone $last24Query)
                ->where('magnitude', '>=', 4)
                ->count(),
            'maximum_magnitude' => (clone $last24Query)
                ->max('magnitude'),
            'average_magnitude' => (clone $last24Query)
                ->avg('magnitude'),
        ];

        $last7 = [
            'total' => (clone $last7Query)->count(),
            'strong' => (clone $last7Query)
                ->where('magnitude', '>=', 4)
                ->count(),
            'maximum_magnitude' => (clone $last7Query)
                ->max('magnitude'),
            'average_magnitude' => (clone $last7Query)
                ->avg('magnitude'),
        ];

        $hourly = DB::table('earthquakes')
            ->selectRaw(
                "date_trunc('hour', occurred_at) as hour, COUNT(*) as total"
            )
            ->where('occurred_at', '>=', $last24Hours)
            ->groupByRaw("date_trunc('hour', occurred_at)")
            ->orderBy('hour')
            ->get()
            ->map(static fn (\stdClass $item): array => [
                'hour' => CarbonImmutable::parse($item->hour)
                    ->toIso8601String(),
                'total' => (int) $item->total,
            ]);

        $magnitudeDistribution = DB::table('earthquakes')
            ->selectRaw("
                CASE
                    WHEN magnitude < 2 THEN '< 2.0'
                    WHEN magnitude < 3 THEN '2.0 - 2.9'
                    WHEN magnitude < 4 THEN '3.0 - 3.9'
                    WHEN magnitude < 5 THEN '4.0 - 4.9'
                    ELSE '5.0+'
                END as bucket,
                COUNT(*) as total
            ")
            ->where('occurred_at', '>=', $last7Days)
            ->groupBy('bucket')
            ->orderByRaw('MIN(magnitude) ASC')
            ->get()
            ->map(static fn (\stdClass $item): array => [
                'label' => (string) $item->bucket,
                'total' => (int) $item->total,
            ]);

        $depthDistribution = DB::table('earthquakes')
            ->selectRaw("
                CASE
                    WHEN depth < 10 THEN '0 - 10 km'
                    WHEN depth < 30 THEN '10 - 30 km'
                    WHEN depth < 70 THEN '30 - 70 km'
                    ELSE '70+ km'
                END as bucket,
                COUNT(*) as total
            ")
            ->where('occurred_at', '>=', $last7Days)
            ->whereNotNull('depth')
            ->groupBy('bucket')
            ->orderByRaw('MIN(depth) ASC')
            ->get()
            ->map(static fn (\stdClass $item): array => [
                'label' => (string) $item->bucket,
                'total' => (int) $item->total,
            ]);

        return [
            'generated_at' => $now->toIso8601String(),

            'last_24_hours' => [
                'total' => $last24['total'],
                'strong' => $last24['strong'],
                'maximum_magnitude' => $last24['maximum_magnitude'] !== null
                    ? (float) $last24['maximum_magnitude']
                    : null,
                'average_magnitude' => $last24['average_magnitude'] !== null
                    ? round((float) $last24['average_magnitude'], 2)
                    : null,
            ],

            'last_7_days' => [
                'total' => $last7['total'],
                'strong' => $last7['strong'],
                'maximum_magnitude' => $last7['maximum_magnitude'] !== null
                    ? (float) $last7['maximum_magnitude']
                    : null,
                'average_magnitude' => $last7['average_magnitude'] !== null
                    ? round((float) $last7['average_magnitude'], 2)
                    : null,
            ],

            'charts' => [
                'hourly' => $hourly,
                'magnitude_distribution' => $magnitudeDistribution,
                'depth_distribution' => $depthDistribution,
            ],
        ];
    }
}
