<?php

use Illuminate\Support\Facades\Route;

Route::view('/map', 'map'); // simple blade that loads the JS
Route::get('/cabinet/{site}', function (string $site) {
    return view('map', [
        'cabinetStandalone' => true,
        'cabinetSiteId' => (int) $site,
    ]);
})->whereNumber('site');
