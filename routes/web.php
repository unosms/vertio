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
Route::get('/cabinet/{site}/splice/{closure}', function (string $site, string $closure) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetSiteId' => (int) $site,
        'cabinetAssetType' => 'site',
        'cabinetAssetId' => (int) $site,
        'cabinetView' => 'splice',
        'spliceClosureId' => (int) $closure,
    ]);
})->whereNumber('site')->whereNumber('closure');

Route::get('/towers/{tower}/cabinet', function (string $tower) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetAssetType' => 'tower',
        'cabinetAssetId' => (int) $tower,
    ]);
})->whereNumber('tower');
Route::get('/towers/{tower}/splice/{closure}', function (string $tower, string $closure) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetAssetType' => 'tower',
        'cabinetAssetId' => (int) $tower,
        'cabinetView' => 'splice',
        'spliceClosureId' => (int) $closure,
    ]);
})->whereNumber('tower')->whereNumber('closure');

Route::get('/manholes/{manhole}/cabinet', function (string $manhole) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetAssetType' => 'manhole',
        'cabinetAssetId' => (int) $manhole,
    ]);
})->whereNumber('manhole');
Route::get('/manholes/{manhole}/splice/{closure}', function (string $manhole, string $closure) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetAssetType' => 'manhole',
        'cabinetAssetId' => (int) $manhole,
        'cabinetView' => 'splice',
        'spliceClosureId' => (int) $closure,
    ]);
})->whereNumber('manhole')->whereNumber('closure');

Route::get('/buildings/{building}/cabinet', function (string $building) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetAssetType' => 'building',
        'cabinetAssetId' => (int) $building,
    ]);
})->whereNumber('building');
Route::get('/buildings/{building}/splice/{closure}', function (string $building, string $closure) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetAssetType' => 'building',
        'cabinetAssetId' => (int) $building,
        'cabinetView' => 'splice',
        'spliceClosureId' => (int) $closure,
    ]);
})->whereNumber('building')->whereNumber('closure');
