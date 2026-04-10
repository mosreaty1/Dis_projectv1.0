<?php

namespace App\Http\Controllers;

use App\Models\RateCounter;
use App\Models\RateLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RateLimitController
{
    private const SERVICE = 'rate-limit-service';

    // -----------------------------------------------------------------------
    // POST /ratelimit/check
    //
    // Fixed-window algorithm: one counter per (identity, minute-bucket).
    // -----------------------------------------------------------------------

    public function check(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identity' => 'required|string|max:255',
            'endpoint' => 'sometimes|string|max:255',
        ]);

        $identity = $validated['identity'];

        // Resolve limit for this identity (fall back to env default → 60)
        $limitRow       = RateLimit::find($identity);
        $limitPerMinute = $limitRow?->limit_per_minute
            ?? (int) env('DEFAULT_RATE_LIMIT', 60);

        // Current fixed window: floor timestamp to the current minute
        $windowStart = now()->startOfMinute();
        $resetAt     = $windowStart->copy()->addMinute();

        // Atomically increment the counter for this window
        DB::table('rate_counters')
            ->upsert(
                [
                    'identity'     => $identity,
                    'window_start' => $windowStart->toDateTimeString(),
                    'count'        => 1,
                ],
                ['identity', 'window_start'],   // unique key columns
                ['count' => DB::raw('rate_counters.count + 1')]
            );

        $counter = RateCounter::where('identity', $identity)
            ->where('window_start', $windowStart)
            ->first();

        $currentCount = $counter?->count ?? 1;
        $allowed      = $currentCount <= $limitPerMinute;
        $remaining    = max(0, $limitPerMinute - $currentCount);

        return $this->ok([
            'allowed'    => $allowed,
            'identity'   => $identity,
            'count'      => $currentCount,
            'limit'      => $limitPerMinute,
            'remaining'  => $remaining,
            'reset_at'   => $resetAt->toISOString(),
        ], $allowed ? 200 : 429);
    }

    // -----------------------------------------------------------------------
    // POST /ratelimit/limits  — configure a custom limit for an identity
    // -----------------------------------------------------------------------

    public function setLimit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identity'         => 'required|string|max:255',
            'limit_per_minute' => 'required|integer|min:1',
        ]);

        $record = RateLimit::updateOrCreate(
            ['identity'         => $validated['identity']],
            ['limit_per_minute' => $validated['limit_per_minute']]
        );

        return $this->ok([
            'identity'         => $record->identity,
            'limit_per_minute' => $record->limit_per_minute,
        ], 200);
    }

    // -----------------------------------------------------------------------
    // GET /ratelimit/limits/{identity}  — inspect current limit
    // -----------------------------------------------------------------------

    public function getLimit(string $identity): JsonResponse
    {
        $limitRow = RateLimit::find($identity);

        return $this->ok([
            'identity'         => $identity,
            'limit_per_minute' => $limitRow?->limit_per_minute
                ?? (int) env('DEFAULT_RATE_LIMIT', 60),
            'custom'           => $limitRow !== null,
        ]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function ok(array $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => $data,
            'meta'    => [
                'service'    => self::SERVICE,
                'request_id' => (string) Str::uuid(),
            ],
        ], $status);
    }

    private function err(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error'   => [
                'code'    => $code,
                'message' => $message,
                'details' => $details,
            ],
            'meta' => [
                'service'    => self::SERVICE,
                'request_id' => (string) Str::uuid(),
            ],
        ], $status);
    }
}
