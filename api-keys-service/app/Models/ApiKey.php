<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiKey extends Model
{
    protected $table = 'api_keys';

    protected $fillable = [
        'owner',
        'key_hash',
        'scopes_json',
        'expires_at',
        'revoked_at',
    ];

    protected $casts = [
        'expires_at'  => 'datetime',
        'revoked_at'  => 'datetime',
        'created_at'  => 'datetime',
    ];
}
