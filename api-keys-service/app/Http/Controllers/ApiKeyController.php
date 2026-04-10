<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ApiKeyController
{
    private const SERVICE = 'api-keys-service';

    // -----------------------------------------------------------------------
    // POST /keys
    // -----------------------------------------------------------------------

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'owner'      => 'required|string|max:255',
            'scopes'     => 'sometimes|array',
            'scopes.*'   => 'string',
            'expires_in' => 'sometimes|integer|min:1',
        ]);

        $rawKey    = 'ak_' . bin2hex(random_bytes(32));
        $keyHash   = hash('sha256', $rawKey);
        $expiresAt = isset($validated['expires_in'])
            ? now()->addSeconds($validated['expires_in'])
            : null;

        $apiKey = ApiKey::create([
            'owner'       => $validated['owner'],
            'key_hash'    => $keyHash,
            'scopes_json' => json_encode($validated['scopes'] ?? []),
            'expires_at'  => $expiresAt,
        ]);

        return $this->ok([
            'id'         => $apiKey->id,
            'key'        => $rawKey,   // returned once — never stored plain
            'owner'      => $apiKey->owner,
            'scopes'     => json_decode($apiKey->scopes_json, true),
            'expires_at' => $expiresAt?->toISOString(),
            'created_at' => $apiKey->created_at->toISOString(),
        ], 201);
    }

    // -----------------------------------------------------------------------
    // POST /keys/verify
    // -----------------------------------------------------------------------

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => 'required|string',
        ]);

        $apiKey = ApiKey::where('key_hash', hash('sha256', $validated['key']))->first();

        if (!$apiKey) {
            return $this->ok(['valid' => false, 'reason' => 'NOT_FOUND']);
        }

        if ($apiKey->revoked_at) {
            return $this->ok(['valid' => false, 'reason' => 'REVOKED']);
        }

        if ($apiKey->expires_at && now()->greaterThan($apiKey->expires_at)) {
            return $this->ok(['valid' => false, 'reason' => 'EXPIRED']);
        }

        return $this->ok([
            'valid'  => true,
            'id'     => $apiKey->id,
            'owner'  => $apiKey->owner,
            'scopes' => json_decode($apiKey->scopes_json, true),
        ]);
    }

    // -----------------------------------------------------------------------
    // POST /keys/{id}/revoke
    // -----------------------------------------------------------------------

    public function revoke(int $id): JsonResponse
    {
        $apiKey = ApiKey::find($id);

        if (!$apiKey) {
            return $this->err('NOT_FOUND', "Key {$id} not found", 404);
        }

        if ($apiKey->revoked_at) {
            return $this->err('ALREADY_REVOKED', 'Key is already revoked', 409);
        }

        $apiKey->update(['revoked_at' => now()]);

        return $this->ok([
            'id'         => $apiKey->id,
            'revoked_at' => $apiKey->revoked_at->toISOString(),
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
