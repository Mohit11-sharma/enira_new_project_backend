<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Donor extends Model
{
    use HasFactory;

    protected $fillable = [
        'unique_id',
        'name',
        'email',
        'phone',
        'address',
        'pan',
        'total_amount',
        'causes',
        'donation_count',
        'first_donation_at',
        'last_donation_at'
    ];

    protected $casts = [
        'causes' => 'array',
        'total_amount' => 'decimal:2',
        'first_donation_at' => 'datetime',
        'last_donation_at' => 'datetime',
    ];

    public function donations()
    {
        return $this->hasMany(Donation::class);
    }

    /**
     * Generate next unique donor ID
     */
    public static function generateUniqueId()
    {
        $lastDonor = self::orderBy('id', 'desc')->first();
        
        if (!$lastDonor) {
            return 'A1';
        }

        $lastId = $lastDonor->unique_id;
        preg_match('/([A-Z]+)(\d+)/', $lastId, $matches);
        
        $letter = $matches[1];
        $number = (int)$matches[2];

        // Increment logic
        if ($number < 999) {
            $number++;
        } else {
            // Move to next letter series
            $number = 1;
            $letter = $letter === 'Z' ? 'AA' : (strlen($letter) === 1 ? chr(ord($letter) + 1) : 'AA');
        }

        return $letter . $number;
    }

    /**
     * Update donor's cause breakdown
     */
    public function updateCause($causeCode, $amount)
    {
        $causes = $this->causes ?? [];
        
        if (isset($causes[$causeCode])) {
            $causes[$causeCode] += $amount;
        } else {
            $causes[$causeCode] = $amount;
        }
        
        $this->causes = $causes;
        $this->save();
    }

    /**
     * Get primary cause (highest donation)
     */
    public function getPrimaryCauseAttribute()
    {
        if (!$this->causes || empty($this->causes)) {
            return null;
        }

        return array_key_first(array_filter($this->causes, function($amount) {
            return $amount == max($this->causes);
        }));
    }

    /**
     * Get formatted causes string
     */
    public function getFormattedCausesAttribute()
    {
        if (!$this->causes || empty($this->causes)) {
            return 'N/A';
        }

        return implode(', ', array_keys($this->causes));
    }
}