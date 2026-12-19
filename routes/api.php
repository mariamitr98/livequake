<?php

use App\Http\Controllers\EarthquakeController;
use Illuminate\Support\Facades\Route;

Route::get('/earthquakes', [EarthquakeController::class, 'index'])
    ->middleware('throttle:earthquakes');
