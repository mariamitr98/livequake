<?php

use App\Http\Controllers\EarthquakeController;
use Illuminate\Support\Facades\Route;

Route::get('/earthquakes', [EarthquakeController::class, 'index'])
    ->middleware('throttle:earthquakes');

Route::get('/earthquakes/map', [EarthquakeController::class, 'map'])
    ->middleware('throttle:earthquakes');

Route::get('/earthquakes/statistics', [EarthquakeController::class, 'statistics'])
    ->middleware('throttle:earthquakes');
