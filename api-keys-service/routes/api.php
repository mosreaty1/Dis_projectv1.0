<?php

use App\Http\Controllers\ApiKeyController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn() => response()->json([
    'status'  => 'healthy',
    'service' => 'api-keys-service',
]));

Route::get('/ready', function () {
    try {
        DB::connection()->getPdo();
        return response()->json(['status' => 'ready']);
    } catch (\Exception) {
        return response()->json(['status' => 'not ready'], 503);
    }
});

Route::post('/keys',              [ApiKeyController::class, 'store']);
Route::post('/keys/verify',       [ApiKeyController::class, 'verify']);
Route::post('/keys/{id}/revoke',  [ApiKeyController::class, 'revoke']);
