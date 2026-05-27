<?php


namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Coupon extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'description',
        'type',
        'value',
        'minimum_amount',
        'maximum_discount',
        'usage_limit',
        'used_count',
        'usage_limit_per_user',
        'is_active',
        'starts_at',
        'expires_at',
        'applicable_products',
        'applicable_categories',
        'created_by',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'minimum_amount' => 'decimal:2',
        'maximum_discount' => 'decimal:2',
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'applicable_products' => 'array',
        'applicable_categories' => 'array',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usages()
    {
        return $this->hasMany(CouponUsage::class);
    }

    public function isValid($userId = null, $cartTotal = 0, $products = [])
    {
        // Check if coupon is active
        if (!$this->is_active) {
            return ['valid' => false, 'message' => 'Coupon is not active'];
        }

        // Check date validity
        $now = Carbon::now();
        if ($this->starts_at && $now->lt($this->starts_at)) {
            return ['valid' => false, 'message' => 'Coupon is not yet active'];
        }
        if ($this->expires_at && $now->gt($this->expires_at)) {
            return ['valid' => false, 'message' => 'Coupon has expired'];
        }

        // Check minimum amount
        if ($this->minimum_amount && $cartTotal < $this->minimum_amount) {
            return ['valid' => false, 'message' => "Minimum order amount of {$this->minimum_amount} required"];
        }

        // Check usage limit
        if ($this->usage_limit && $this->used_count >= $this->usage_limit) {
            return ['valid' => false, 'message' => 'Coupon usage limit exceeded'];
        }

        // Check per user limit
        if ($userId && $this->usage_limit_per_user) {
            $userUsageCount = $this->usages()->where('user_id', $userId)->count();
            if ($userUsageCount >= $this->usage_limit_per_user) {
                return ['valid' => false, 'message' => 'You have exceeded the usage limit for this coupon'];
            }
        }

        // Check product applicability
        if ($this->applicable_products && !empty($this->applicable_products)) {
            $productIds = collect($products)->pluck('id')->toArray();
            $hasApplicableProduct = !empty(array_intersect($productIds, $this->applicable_products));
            if (!$hasApplicableProduct) {
                return ['valid' => false, 'message' => 'Coupon is not applicable to the products in your cart'];
            }
        }

        // Check category applicability
        if ($this->applicable_categories && !empty($this->applicable_categories)) {
            $categories = collect($products)->pluck('category')->unique()->toArray();
            $hasApplicableCategory = !empty(array_intersect($categories, $this->applicable_categories));
            if (!$hasApplicableCategory) {
                return ['valid' => false, 'message' => 'Coupon is not applicable to the product categories in your cart'];
            }
        }

        return ['valid' => true, 'message' => 'Coupon is valid'];
    }

    public function calculateDiscount($cartTotal)
    {
        if ($this->type === 'percentage') {
            $discount = ($cartTotal * $this->value) / 100;
            if ($this->maximum_discount) {
                $discount = min($discount, $this->maximum_discount);
            }
        } else {
            $discount = min($this->value, $cartTotal);
        }

        return round($discount, 2);
    }
}