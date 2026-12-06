<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Adjustment extends Model
{
    protected $fillable = [
        'bill_id',
        'note',
        'nominal',
    ];

    protected $casts = [
        'bill_id' => 'integer',
        'nominal' => 'decimal:2',
    ];

    public function bill()
    {
        return $this->belongsTo(Bill::class, 'bill_id');
    }
}
