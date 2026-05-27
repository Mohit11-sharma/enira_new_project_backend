<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cart extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function getTotalAmountAttribute(): float
    {
        return $this->items->sum(function ($item) {
            return $item->quantity * $item->price;
        });
    }

    public function getTotalItemsAttribute(): int
    {
        return $this->items->sum('quantity');
    }

    public function addItem(Product $product, int $quantity = 1)
    {
        $existingItem = $this->items()->where('product_id', $product->id)->first();

        if ($existingItem) {
            $newQuantity = $existingItem->quantity + $quantity;
            $existingItem->update([
                'quantity' => $newQuantity,
                'total_price' => $product->price * $newQuantity,
            ]);
            return $existingItem;
        }

        return $this->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price' => $product->price,
            'cart_id' => $this->id,
            'total_price' => $product->price * $quantity, // <-- THIS IS REQUIRED
        ]);
    }

    public function removeItem(Product $product): bool
    {
        return $this->items()->where('product_id', $product->id)->delete();
    }

    public function updateItemQuantity(Product $product, int $quantity): bool
    {
        if ($quantity <= 0) {
            return $this->removeItem($product);
        }

        return $this->items()
            ->where('product_id', $product->id)
            ->update([
                'quantity' => $quantity,
                'total_price' => $product->price * $quantity, // <-- add this line
            ]);
    }

    public function clear(): bool
    {
        return $this->items()->delete();
    }
}