<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'category',
        'price',
        'original_price',
        'discount_percentage',
        'discount_starts_at',
        'discount_ends_at',
        'is_on_sale',
        'image',
        'images', // Additional images
        'stock', // Keep for backward compatibility
        'stock_quantity', // New field for better naming
        'sku',
        'is_active',
        'created_by',
        'weight',
        'dimensions',
        'meta_title',
        'meta_description',
        'tags',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'original_price' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'discount_starts_at' => 'datetime',
        'discount_ends_at' => 'datetime',
        'is_on_sale' => 'boolean',
        'is_active' => 'boolean',
        'images' => 'array',
        'dimensions' => 'array',
        'tags' => 'array',
    ];

    protected $appends = ['current_price', 'is_in_stock'];

    // Relationships
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cartItems()
    {
        return $this->hasMany(CartItem::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    // Accessors
    public function getCurrentPriceAttribute()
    {
        if ($this->is_on_sale && $this->isDiscountActive()) {
            return $this->original_price - ($this->original_price * $this->discount_percentage / 100);
        }
        return $this->price;
    }

    public function getIsInStockAttribute()
    {
        return ($this->stock_quantity ?? $this->stock ?? 0) > 0;
    }

    public function getStockQuantityAttribute($value)
    {
        // Fallback to 'stock' if 'stock_quantity' is null
        return $value ?? $this->attributes['stock'] ?? 0;
    }

    // Methods
    public function isDiscountActive()
    {
        $now = now();
        
        if ($this->discount_starts_at && $now->lt($this->discount_starts_at)) {
            return false;
        }
        
        if ($this->discount_ends_at && $now->gt($this->discount_ends_at)) {
            return false;
        }
        
        return true;
    }

    public function decrementStock(int $quantity)
    {
        $currentStock = $this->stock_quantity ?? $this->stock ?? 0;
        
        if ($currentStock >= $quantity) {
            $this->decrement('stock_quantity', $quantity);
            // Also update stock for backward compatibility
            $this->decrement('stock', $quantity);
            return true;
        }
        
        return false;
    }

    public function incrementStock(int $quantity)
    {
        $this->increment('stock_quantity', $quantity);
        // Also update stock for backward compatibility
        $this->increment('stock', $quantity);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeInStock($query)
    {
        return $query->where(function($q) {
            $q->where('stock_quantity', '>', 0)
              ->orWhere('stock', '>', 0);
        });
    }

    public function scopeOnSale($query)
    {
        return $query->where('is_on_sale', true)
                    ->where(function($q) {
                        $q->whereNull('discount_starts_at')
                          ->orWhere('discount_starts_at', '<=', now());
                    })
                    ->where(function($q) {
                        $q->whereNull('discount_ends_at')
                          ->orWhere('discount_ends_at', '>=', now());
                    });
    }
}