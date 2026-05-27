<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'donor_id',
        'name',
        'phone',
        'email',
        'amount',
        'cause',
        'cause_code',
        'address',
        'pan',
        'frequency',
        'want_80g',
        'razorpay_subscription_id',
        'razorpay_plan_id',
        'status',
        'next_payment_at'
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'want_80g' => 'boolean',
        'next_payment_at' => 'datetime',
    ];

    public function donor()
    {
        return $this->belongsTo(Donor::class);
    }

    public function donations()
    {
        return $this->hasMany(Donation::class);
    }
}