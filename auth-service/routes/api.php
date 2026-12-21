<?php

use Illuminate\Support\Facades\Route;

const SERVICE = 'auth-service';
require __DIR__.'/../app/Common.php';
Route::any('/{path?}', function () {
    return require __DIR__.'/../app/Api.php';
})->where('path', '.*');
