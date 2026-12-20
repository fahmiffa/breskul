<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class paymentPonpes extends Model
{
    protected $table = 'payment_ponpes';

    protected $fillable = [
        'student_id',
        'nominal',
        'keterangan',
        'type',
        'status',
    ];

    protected $casts = [
        'nominal' => 'decimal:2',
        'status'  => 'integer',
    ];

    public function student()
    {
        return $this->belongsTo(Students::class, 'student_id', 'id');
    }
}
