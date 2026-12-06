<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Bill extends Model
{

    protected $appends = ['state'];

    public function getstateAttribute()
    {
        if ($this->status == 0) {
            return "Tagihan";
        }
        return "Lunas";
    }

    public function head()
    {
        return $this->belongsTo(Head::class, 'head_id');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }

    public function adjustments()
    {
        return $this->hasMany(Adjustment::class, 'bill_id');
    }

    public function getAdjustmentTotalAttribute(): float
    {
        if ($this->relationLoaded('adjustments')) {
            return (float) $this->adjustments->sum('nominal');
        }

        return (float) $this->adjustments()->sum('nominal');
    }

    public function getTotalNominalAttribute(): float
    {
        $base = (float) ($this->payment->nominal ?? 0);

        return max(0, $base + $this->adjustment_total);
    }
}
