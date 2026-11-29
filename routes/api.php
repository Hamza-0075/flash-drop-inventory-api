<?php

use Illuminate\Http\Request;
use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;

// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::post('/auth/token', [AuthController::class, 'store'])
        ->name('auth.token');
});
