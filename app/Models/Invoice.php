<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_number',
        'order_id',
        'user_id',
        'status',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total_amount',
        'currency',
        'invoice_date',
        'due_date',
        'paid_at',
        'sent_at',
        'voided_at',
        'company_name',
        'company_address',
        'company_phone',
        'company_email',
        'company_tax_id',
        'customer_name',
        'customer_email',
        'customer_address',
        'customer_phone',
        'notes',
        'pdf_path',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'invoice_date' => 'date',
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'sent_at' => 'datetime',
        'voided_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'draft' => 'gray',
            'sent' => 'blue',
            'paid' => 'green',
            'overdue' => 'red',
            'cancelled' => 'yellow',
            'voided' => 'purple',
            default => 'gray',
        };
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'paid' && $this->due_date < now();
    }

    public function canBeVoided(): bool
    {
        return !in_array($this->status, ['paid', 'voided']);
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($invoice) {
            if (empty($invoice->invoice_number)) {
                $invoice->invoice_number = 'INV-' . date('Y') . '-' . str_pad(static::count() + 1, 6, '0', STR_PAD_LEFT);
            }
        });
    }

    public static function generateInvoice($order)
    {
        // Generate invoice for the order
        return self::create([
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'subtotal' => $order->subtotal,
            'tax_amount' => $order->tax_amount,
            'discount_amount' => $order->discount_amount,
            'total_amount' => $order->total_amount,
            'currency' => $order->currency,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'company_name' => config('app.company_name', 'NGO Shop'),
            'company_address' => config('app.company_address', ''),
            'company_phone' => config('app.company_phone', ''),
            'company_email' => config('app.company_email', ''),
            'customer_name' => $order->shipping_name,
            'customer_email' => $order->shipping_email,
            'customer_address' => $order->shipping_address . ', ' . $order->shipping_city . ', ' . $order->shipping_state . ' ' . $order->shipping_postal_code,
            'customer_phone' => $order->shipping_phone,
            'status' => 'draft'
        ]);
    }
}