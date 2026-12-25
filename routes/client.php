<?php

use Illuminate\Support\Facades\Route;
use Staff\MeController;

// /api/client/extensions/staff: whoever is signed in. Each method asks for the role itself.
Route::controller(MeController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::get('/words/{language}', 'words')->where('language', '[A-Za-z_-]{2,12}');
    Route::get('/colleagues', 'colleagues');
    Route::post('/people/{person}/password', 'password')->whereNumber('person')->middleware('throttle:10,1,staff-password');
    Route::delete('/look', 'stop');
});
