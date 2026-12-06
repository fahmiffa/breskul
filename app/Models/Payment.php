<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'name',
        'nominal',
        'jatuh_tempo',
        'app',
        'auto_renew',
        'spp',
    ];

    protected $attributes = [
        'spp' => 0,
    ];

    protected $casts = [
        'auto_renew' => 'boolean',
        'spp' => 'boolean',
        'jatuh_tempo' => 'date',
    ];
}
