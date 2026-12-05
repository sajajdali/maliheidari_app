<?php

use App\Http\Controllers\Shared\MediaController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => 'Heidari Clinic API',
        'version' => '1.0.0',
        'status' => 'ok',
    ]);
});

Route::get('/media/private', [MediaController::class, 'showPrivate'])
    ->name('media.private')
    ->middleware('signed');
