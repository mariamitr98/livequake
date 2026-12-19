<?php

namespace App\Http\Controllers;

use App\Models\Earthquake;
use App\Services\EarthquakeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EarthquakeController extends Controller
{
    /**
     * Return a paginated list of stored earthquakes.
     */
    public function index(): JsonResponse
    {
        $earthquakes = Earthquake::query()
            ->orderByDesc('occurred_at')
            ->paginate(20);

        return response()->json($earthquakes);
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
            ->orderByDesc('occurred_at')
            ->limit(500)
            ->get();

        return response()->json([
            'data' => $earthquakes,
        ]);
    }
}
