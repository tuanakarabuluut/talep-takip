<?php

use App\Http\Controllers\Api\WorkRequestController;
use App\Http\Middleware\EnsureTokenCanWrite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Adresler /api/v1 ile başlar. Kullanım: docs/API.md
Route::prefix('v1')->middleware(['throttle:api', 'auth:api'])->group(function () {
    Route::get('/me', fn (Request $request) => [
        'id' => $request->user()->id,
        'name' => $request->user()->name,
        'role' => $request->user()->role->value,
        'department' => $request->user()->department->name,
    ]);

    Route::controller(WorkRequestController::class)->prefix('requests')->group(function () {
        Route::get('/', 'index');
        Route::get('/{workRequest}', 'show')->whereNumber('workRequest');

        Route::middleware(EnsureTokenCanWrite::class)->group(function () {
            Route::post('/', 'store');
            Route::post('/{workRequest}/approve', 'approve');
            Route::post('/{workRequest}/reject', 'reject');
        });
    });
});
