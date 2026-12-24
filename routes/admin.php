<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;
use Staff\RolesController;

// /api/admin/extensions/staff: administrators only. Who gets which rights is decided in the panel, never with an API key.
Route::controller(RolesController::class)->middleware(RequireSessionAuthentication::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/find', 'find');
    Route::get('/trail', 'trail');
    Route::post('/roles', 'save');
    Route::put('/roles/{role}', 'save')->whereNumber('role');
    Route::delete('/roles/{role}', 'delete')->whereNumber('role');
    Route::post('/roles/{role}/look', 'look')->whereNumber('role');
    Route::put('/members/{person}', 'give')->whereNumber('person');
    Route::delete('/members/{person}', 'take')->whereNumber('person');
});
