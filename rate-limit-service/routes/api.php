<?php

use App\Http\Controllers\RateLimitController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn() => response()->json([
    'status'  => 'healthy',
    'service' => 'rate-limit-service',
]));

Route::get('/ready', function () {
    try {
        DB::connection()->getPdo();
        return response()->json(['status' => 'ready']);
    } catch (\Exception) {
        return response()->json(['status' => 'not ready'], 503);
    }
});

Route::post('/ratelimit/check',              [RateLimitController::class, 'check']);
Route::post('/ratelimit/limits',             [RateLimitController::class, 'setLimit']);
Route::get('/ratelimit/limits/{identity}',   [RateLimitController::class, 'getLimit']);
