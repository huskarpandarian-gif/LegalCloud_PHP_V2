<?php

use Illuminate\Support\Facades\Route;

const SERVICE = 'api-gateway';
require __DIR__.'/../app/Common.php';
Route::any('/{path?}', function () {
    return require __DIR__.'/../app/Api.php';
})->where('path', '.*');
