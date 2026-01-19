<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MapController;
use App\Http\Controllers\Api\SiteController;
use App\Http\Controllers\Api\ManholeController;
use App\Http\Controllers\Api\ManholeClosureController;
use App\Http\Controllers\Api\TowerController;
use App\Http\Controllers\Api\TowerClosureController;
use App\Http\Controllers\Api\BuildingController;
use App\Http\Controllers\Api\CableController;
use App\Http\Controllers\Api\OdfController;
use App\Http\Controllers\Api\OltController;
use App\Http\Controllers\Api\SplitterController;
use App\Http\Controllers\Api\ConnectionController;
use App\Http\Controllers\Api\TraceController;

Route::get('/map/features', [MapController::class, 'features']);

Route::post('/sites', [SiteController::class, 'store']);
Route::get('/sites/{site}', [SiteController::class, 'show']);
Route::post('/sites/{site}/odfs', [OdfController::class, 'store']);
Route::post('/sites/{site}/olts', [OltController::class, 'store']);
Route::delete('/sites/{site}', [SiteController::class, 'destroy']);
Route::delete('/odfs/{odf}', [OdfController::class, 'destroy']);
Route::delete('/olts/{olt}', [OltController::class, 'destroy']);
Route::get('/manholes/{manhole}', [ManholeController::class, 'show']);
Route::post('/manholes/{manhole}/closures', [ManholeClosureController::class, 'store']);
Route::get('/towers/{tower}', [TowerController::class, 'show']);
Route::post('/towers/{tower}/closures', [TowerClosureController::class, 'store']);
Route::post('/closures/{closure}/splitters', [SplitterController::class, 'store']);
Route::delete('/manholes/{manhole}', [ManholeController::class, 'destroy']);
Route::delete('/towers/{tower}', [TowerController::class, 'destroy']);
Route::delete('/closures/{closure}', [ManholeClosureController::class, 'destroy']);
Route::delete('/splitters/{splitter}', [SplitterController::class, 'destroy']);
Route::post('/manholes', [ManholeController::class, 'store']);
Route::post('/towers', [TowerController::class, 'store']);
Route::get('/buildings/{building}', [BuildingController::class, 'show']);
Route::post('/buildings', [BuildingController::class, 'store']);
Route::post('/cables', [CableController::class, 'store']);
Route::get('/cables/{cable}', [CableController::class, 'show']);
Route::delete('/buildings/{building}', [BuildingController::class, 'destroy']);
Route::delete('/cables/{cable}', [CableController::class, 'destroy']);
Route::post('/connections', [ConnectionController::class, 'store']);
Route::delete('/connections/{connection}', [ConnectionController::class, 'destroy']);
Route::get('/trace', [TraceController::class, 'trace']);
