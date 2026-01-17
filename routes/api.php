<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MapController;
use App\Http\Controllers\Api\SiteController;
use App\Http\Controllers\Api\ManholeController;
use App\Http\Controllers\Api\BuildingController;
use App\Http\Controllers\Api\CableController;
use App\Http\Controllers\Api\OdfController;

Route::get('/map/features', [MapController::class, 'features']);

Route::post('/sites', [SiteController::class, 'store']);
Route::get('/sites/{site}', [SiteController::class, 'show']);
Route::post('/sites/{site}/odfs', [OdfController::class, 'store']);
Route::post('/manholes', [ManholeController::class, 'store']);
Route::post('/buildings', [BuildingController::class, 'store']);
Route::post('/cables', [CableController::class, 'store']);
