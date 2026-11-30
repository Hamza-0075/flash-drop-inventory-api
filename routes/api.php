<?php

use Illuminate\Http\Request;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DropController;
use App\Http\Controllers\Api\V1\ReservationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::post('/auth/token', [AuthController::class, 'store'])
        ->name('auth.token');

    Route::middleware(['auth:sanctum'])->group(function () {

        Route::get('/test-auth', function (Request $request) {
            return response()->json([
                'user' => $request->user()->uuid,
            ]);
        })->middleware('abilities:drops:read');

        Route::get('/drops', [DropController::class, 'index'])
            ->middleware('abilities:drops:read')
            ->name('drops.index');

        Route::post('/drops/{drop}/reserve', [ReservationController::class, 'store'])
            ->middleware([
                'abilities:drops:reserve',
                'drop.window',
            ])
            ->name('drops.reserve');

        Route::post(
            '/reservations/{reservation}/confirm',
            [ReservationController::class, 'confirm']
        )
            ->middleware('abilities:drops:reserve')
            ->name('reservations.confirm');
    });
});
