<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'map'); // default landing on the map
Route::view('/map', 'map'); // keep legacy map path
Route::view('/core-trace', 'core-trace');
Route::get('/cabinet/{site}', function (string $site) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetSiteId' => (int) $site,
        'cabinetAssetType' => 'site',
        'cabinetAssetId' => (int) $site,
    ]);
})->whereNumber('site');
Route::get('/cabinet/{site}/odf-cable', function (string $site) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetSiteId' => (int) $site,
        'cabinetAssetType' => 'site',
        'cabinetAssetId' => (int) $site,
        'cabinetView' => 'odf-cable',
    ]);
})->whereNumber('site');
Route::get('/cabinet/{site}/onu-olt', function (string $site) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetSiteId' => (int) $site,
        'cabinetAssetType' => 'site',
        'cabinetAssetId' => (int) $site,
        'cabinetView' => 'onu-olt',
    ]);
})->whereNumber('site');

Route::get('/towers/{tower}/cabinet', function (string $tower) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetAssetType' => 'tower',
        'cabinetAssetId' => (int) $tower,
    ]);
})->whereNumber('tower');

Route::get('/manholes/{manhole}/cabinet', function (string $manhole) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetAssetType' => 'manhole',
        'cabinetAssetId' => (int) $manhole,
    ]);
})->whereNumber('manhole');

Route::get('/buildings/{building}/cabinet', function (string $building) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetAssetType' => 'building',
        'cabinetAssetId' => (int) $building,
    ]);
})->whereNumber('building');
