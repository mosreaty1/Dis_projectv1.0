<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RateCounter extends Model
{
    protected $table    = 'rate_counters';
    public    $timestamps = false;

    protected $fillable = ['identity', 'window_start', 'count'];

    protected $casts = [
        'window_start' => 'datetime',
    ];
}
