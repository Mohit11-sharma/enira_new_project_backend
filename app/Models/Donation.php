<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Donation extends Model
{
    use HasFactory;

    protected $appends = [
        'certificate_number',
    ];

    protected $fillable = [
        'donor_id',
        'subscription_id',
        'name',
        'phone',
        'email',
        'amount',
        'pan',
        'address',
        'cause',
        'cause_code',
        'frequency',
        'want_80g',
        'razorpay_order_id',
        'razorpay_payment_id',
        'razorpay_subscription_id',
        'payment_status',
        'payment_method',
        'certificate',
    ];

    protected $casts = [
        'want_80g' => 'boolean',
        'amount' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    public function donor()
    {
        return $this->belongsTo(Donor::class, 'donor_id', 'id');
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class, 'subscription_id', 'id');
    }

    public function getCertificateNumberAttribute(): ?string
    {
        $donor = $this->relationLoaded('donor') ? $this->donor : $this->donor()->first();

        if (!$donor || !$this->id || !$this->created_at) {
            return null;
        }

        return sprintf(
            '%s-%s-%s',
            $donor->unique_id,
            $this->id,
            $this->created_at->format('Ymd')
        );
    }
}
