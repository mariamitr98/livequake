<?php

namespace App\Http\Controllers;

use App\Models\Earthquake;
use App\Services\EarthquakeQueryService;
use App\Services\EarthquakeService;
use App\Services\EarthquakeStatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EarthquakeController extends Controller
{
    /**
     * Return a paginated list of stored earthquakes.
     */
    public function index(
        EarthquakeQueryService $service
    ): JsonResponse {
        return response()->json(
            $service->getPaginated(perPage: 20)
        );
    }

    /**
     * Synchronize the latest earthquakes from the USGS API.
     */
    public function sync(
        Request $request,
        EarthquakeService $service
    ): JsonResponse {
        $maxLimit = config('earthquakes.sync.max_limit');

        $validated = $request->validate([
            'limit' => [
                'sometimes',
                'integer',
                'min:1',
                'max:'.$maxLimit,
            ],
        ]);

        $limit = $validated['limit']
            ?? config('earthquakes.sync.default_limit');

        $result = $service->syncLatest($limit);

        return response()->json($result);
    }

    /**
     * Return the latest earthquakes for the map.
     */
    public function map(): JsonResponse
    {
        $earthquakes = Earthquake::query()
            ->select([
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
            ])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereBetween('latitude', [-90, 90])
            ->whereBetween('longitude', [-180, 180])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        return response()->json([
            'data' => $earthquakes,
        ]);
    }

    /**
     * Return earthquake statistics for the dashboard.
     */
    public function statistics(
        EarthquakeStatisticsService $statisticsService
    ): JsonResponse {
        return response()->json(
            $statisticsService->getStatistics()
        );
    }
}
