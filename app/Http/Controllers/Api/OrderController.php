<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Cart;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use App\Mail\OrderConfirmation;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Order::where('user_id', auth()->id())
                ->with(['items.product', 'payments'])
                ->orderBy('created_at', 'desc');

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            $orders = $query->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $orders
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve orders',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
{
    try {
        // Log incoming request for debugging
        \Log::info('Order creation request', [
            'user_id' => auth()->id(),
            'has_cart_items' => !empty($request->cart_items),
            'cart_items_count' => count($request->cart_items ?? []),
            'payment_method' => $request->payment_method
        ]);

        $validated = $request->validate([
            'shipping_name' => 'required|string|max:255',
            'shipping_email' => 'required|email|max:255',
            'shipping_phone' => 'required|string|max:20',
            'shipping_address' => 'required|string',
            'shipping_city' => 'required|string|max:100',
            'shipping_state' => 'required|string|max:100',
            'shipping_postal_code' => 'required|string|max:20',
            'shipping_country' => 'required|string|max:100',
            'billing_same_as_shipping' => 'boolean',
            'billing_name' => 'nullable|string|max:255',
            'billing_email' => 'nullable|email|max:255',
            'billing_phone' => 'nullable|string|max:20',
            'billing_address' => 'nullable|string',
            'billing_city' => 'nullable|string|max:100',
            'billing_state' => 'nullable|string|max:100',
            'billing_postal_code' => 'nullable|string|max:20',
            'billing_country' => 'nullable|string|max:100',
            'coupon_code' => 'nullable|string',
            'notes' => 'nullable|string',
            'payment_method' => 'required|in:cod,razorpay,easybuzz',
            'currency' => 'nullable|string',
            'payment_status' => 'nullable|string|in:pending,paid,failed',
            'cart_items' => 'nullable|array',
            'cart_items.*.product_id' => 'required_with:cart_items|integer|exists:products,id',
            'cart_items.*.quantity' => 'required_with:cart_items|integer|min:1',
            'cart_items.*.price' => 'nullable|numeric|min:0',
        ]);

        DB::beginTransaction();

        // Get cart items - either from request or from database
        $cartItemsData = [];
        
        if (!empty($validated['cart_items'])) {
            // Frontend sent cart items directly
            foreach ($validated['cart_items'] as $item) {
                $product = Product::find($item['product_id']);
                if (!$product) {
                    throw new \Exception("Product not found: {$item['product_id']}");
                }
                
                // Use provided price or product's current price
                $itemPrice = $item['price'] ?? $product->price;
                
                $cartItemsData[] = (object)[
                    'product' => $product,
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'price' => $itemPrice
                ];
            }
        } else {
            // Fallback to database cart
            $cart = Cart::where('user_id', auth()->id())->with('items.product')->first();
            
            if (!$cart || $cart->items->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cart is empty. Please add items to cart before checkout.'
                ], 400);
            }
            
            foreach ($cart->items as $cartItem) {
                $cartItemsData[] = (object)[
                    'product' => $cartItem->product,
                    'product_id' => $cartItem->product->id,
                    'quantity' => $cartItem->quantity,
                    'price' => $cartItem->product->price
                ];
            }
        }

        if (empty($cartItemsData)) {
            return response()->json([
                'success' => false,
                'message' => 'No items to order. Please add items to cart.'
            ], 400);
        }

        // Check stock availability for all items
        foreach ($cartItemsData as $cartItem) {
            $product = $cartItem->product;
            $quantity = $cartItem->quantity;
            
            if (isset($product->stock) && $product->stock < $quantity) {
                return response()->json([
                    'success' => false,
                    'message' => "Insufficient stock for {$product->name}",
                    'available_stock' => $product->stock
                ], 400);
            }
        }

        // Calculate order totals
        $subtotal = 0;
        foreach ($cartItemsData as $item) {
            $subtotal += $item->price * $item->quantity;
        }
        
        $discountAmount = 0;
        $couponInfo = null;

        // Apply coupon if provided
        if (!empty($validated['coupon_code'])) {
            $coupon = \App\Models\Coupon::where('code', $validated['coupon_code'])
                ->where('is_active', true)
                ->where('start_date', '<=', now())
                ->where('end_date', '>=', now())
                ->first();

            if ($coupon && method_exists($coupon, 'isValid') && $coupon->isValid()) {
                if ($coupon->discount_type === 'percentage') {
                    $discountAmount = ($subtotal * $coupon->discount_value) / 100;
                    if ($coupon->max_discount_amount) {
                        $discountAmount = min($discountAmount, $coupon->max_discount_amount);
                    }
                } else {
                    $discountAmount = $coupon->discount_value;
                }
                $couponInfo = [
                    'code' => $coupon->code,
                    'type' => $coupon->discount_type,
                    'value' => $coupon->discount_value
                ];
            }
        }

        $taxAmount = ($subtotal - $discountAmount) * 0.18; // 18% GST
        $shippingAmount = $subtotal >= 500 ? 0 : 50; // Free shipping over ₹500
        
        // Add COD fee if applicable
        $codAmount = ($validated['payment_method'] === 'cod') ? 25 : 0;
        
        $totalAmount = $subtotal - $discountAmount + $taxAmount + $shippingAmount + $codAmount;

        // Set billing address same as shipping if requested
        if ($validated['billing_same_as_shipping'] ?? true) {
            $validated['billing_name'] = $validated['shipping_name'];
            $validated['billing_email'] = $validated['shipping_email'];
            $validated['billing_phone'] = $validated['shipping_phone'];
            $validated['billing_address'] = $validated['shipping_address'];
            $validated['billing_city'] = $validated['shipping_city'];
            $validated['billing_state'] = $validated['shipping_state'];
            $validated['billing_postal_code'] = $validated['shipping_postal_code'];
            $validated['billing_country'] = $validated['shipping_country'];
        }

        // Determine initial status and payment status based on payment method
        // Status ENUM typically includes: pending, processing, shipped, delivered, cancelled, refunded
        // Payment Status ENUM typically includes: pending, paid, failed, refunded
        $initialStatus = 'pending';
        $paymentStatus = 'pending';
        
        // For COD, set as processing immediately
        if ($validated['payment_method'] === 'cod') {
            $initialStatus = 'processing';
            $paymentStatus = 'pending'; // Will be 'paid' when delivered and payment collected
        }

        // Generate unique order number
        $orderNumber = 'ORD-' . strtoupper(uniqid());

        // Create order
        $order = Order::create([
            'user_id' => auth()->id(),
            'order_number' => $orderNumber,
            'status' => $initialStatus,
            'payment_status' => $paymentStatus,
            'payment_method' => $validated['payment_method'],
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'shipping_amount' => $shippingAmount,
            'discount_amount' => $discountAmount,
            'cod_amount' => $codAmount,
            'total_amount' => $totalAmount,
            'currency' => $validated['currency'] ?? 'INR',
            'coupon_code' => $couponInfo['code'] ?? null,
            'coupon_type' => $couponInfo['type'] ?? null,
            'coupon_value' => $couponInfo['value'] ?? null,
            'shipping_name' => $validated['shipping_name'],
            'shipping_email' => $validated['shipping_email'],
            'shipping_phone' => $validated['shipping_phone'],
            'shipping_address' => $validated['shipping_address'],
            'shipping_city' => $validated['shipping_city'],
            'shipping_state' => $validated['shipping_state'],
            'shipping_postal_code' => $validated['shipping_postal_code'],
            'shipping_country' => $validated['shipping_country'],
            'billing_name' => $validated['billing_name'],
            'billing_email' => $validated['billing_email'],
            'billing_phone' => $validated['billing_phone'],
            'billing_address' => $validated['billing_address'],
            'billing_city' => $validated['billing_city'],
            'billing_state' => $validated['billing_state'],
            'billing_postal_code' => $validated['billing_postal_code'],
            'billing_country' => $validated['billing_country'],
            'notes' => $validated['notes'] ?? null,
        ]);

        // Create order items and update product stock
        foreach ($cartItemsData as $cartItem) {
            $product = $cartItem->product;
            $quantity = $cartItem->quantity;
            $price = $cartItem->price;
            
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_sku' => $product->sku ?? null,
                'quantity' => $quantity,
                'unit_price' => $price,
                'total_price' => $quantity * $price,
                'product_details' => json_encode([
                    'name' => $product->name,
                    'description' => $product->description ?? '',
                    'image' => $product->image ?? '',
                    'category' => $product->category ?? '',
                ])
            ]);

            // Update product stock
            if (isset($product->stock)) {
                $product->decrement('stock', $quantity);
            }
        }

        // Clear the cart only if it exists in database
        $cart = Cart::where('user_id', auth()->id())->first();
        if ($cart) {
            $cart->items()->delete();
        }

        // Handle post-order actions based on payment method
        if ($validated['payment_method'] === 'cod') {
            // For COD, send confirmation email immediately
            try {
                $invoice = \App\Models\Invoice::create([
                    'order_id' => $order->id,
                    'user_id' => $order->user_id,
                    'billing_name' => $order->billing_name,
                    'billing_email' => $order->billing_email,
                    'billing_phone' => $order->billing_phone,
                    'billing_address' => $order->billing_address,
                    'billing_city' => $order->billing_city,
                    'billing_state' => $order->billing_state,
                    'billing_postal_code' => $order->billing_postal_code,
                    'billing_country' => $order->billing_country,
                    'shipping_name' => $order->shipping_name,
                    'shipping_email' => $order->shipping_email,
                    'shipping_phone' => $order->shipping_phone,
                    'shipping_address' => $order->shipping_address,
                    'shipping_city' => $order->shipping_city,
                    'shipping_state' => $order->shipping_state,
                    'shipping_postal_code' => $order->shipping_postal_code,
                    'shipping_country' => $order->shipping_country,
                    'subtotal' => $order->subtotal,
                    'tax_amount' => $order->tax_amount,
                    'shipping_amount' => $order->shipping_amount,
                    'discount_amount' => $order->discount_amount,
                    'total_amount' => $totalAmount,
                    'currency' => $order->currency,
                    'status' => 'sent',
                    'notes' => $order->notes,
                    'invoice_date' => now()->toDateString(),
                    'due_date' => now()->addDays(30)->toDateString(),
                    'customer_name' => $order->shipping_name,
                    'customer_email' => $order->shipping_email,
                    'customer_address' => $order->shipping_address . ', ' . $order->shipping_city . ', ' . $order->shipping_state . ' ' . $order->shipping_postal_code,
                    'customer_phone' => $order->shipping_phone,
                ]);

                $pdfPath = app(\App\Http\Controllers\Api\InvoiceController::class)->generateInvoicePDF($invoice);
                
                Mail::to($order->shipping_email ?? $order->billing_email)
                    ->send(new \App\Mail\OrderConfirmation($order, $pdfPath));
                
                \Log::info('COD Order confirmation email sent', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'email' => $order->shipping_email
                ]);
            } catch (\Exception $e) {
                \Log::error('Failed to send COD order confirmation email', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage()
                ]);
            }
        }

        // Create Razorpay order if payment method is Razorpay
        if ($validated['payment_method'] === 'razorpay') {
            try {
                if (config('services.razorpay.key') && config('services.razorpay.secret')) {
                    $razorpay = new \Razorpay\Api\Api(
                        config('services.razorpay.key'),
                        config('services.razorpay.secret')
                    );

                    $razorpayOrder = $razorpay->order->create([
                        'amount' => round($totalAmount * 100), // Amount in paise
                        'currency' => $validated['currency'] ?? 'INR',
                        'receipt' => $orderNumber,
                        'notes' => [
                            'order_id' => $order->id,
                            'customer_email' => $order->shipping_email,
                            'customer_phone' => $order->shipping_phone
                        ]
                    ]);

                    $order->update([
                        'tracking_number' => $razorpayOrder->id
                    ]);

                    \Log::info('Razorpay order created', [
                        'order_id' => $order->id,
                        'razorpay_order_id' => $razorpayOrder->id
                    ]);
                }
            } catch (\Exception $e) {
                \Log::error('Failed to create Razorpay order', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage()
                ]);
            }
        }

        DB::commit();

        $order->load(['items.product', 'user']);

        return response()->json([
            'success' => true,
            'message' => $validated['payment_method'] === 'cod' 
                ? 'Order placed successfully' 
                : 'Order created, please complete payment',
            'data' => $order
        ], 201);

    } catch (ValidationException $e) {
        DB::rollBack();
        \Log::error('Order validation failed', [
            'errors' => $e->errors(),
            'input' => $request->except(['password'])
        ]);
        
        return response()->json([
            'success' => false,
            'message' => 'Validation failed',
            'errors' => $e->errors()
        ], 422);
    } catch (\Exception $e) {
        DB::rollBack();
        \Log::error('Order creation failed', [
            'error' => $e->getMessage(),
            'line' => $e->getLine(),
            'file' => $e->getFile(),
            'trace' => $e->getTraceAsString(),
            'user_id' => auth()->id(),
            'request_data' => $request->except(['password'])
        ]);
        
        return response()->json([
            'success' => false,
            'message' => 'Failed to create order: ' . $e->getMessage(),
            'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
        ], 500);
    }
}

    /**
     * Confirm order after successful payment verification
     * This is called AFTER Razorpay payment is verified
     */
    public function confirmOrder(Request $request, Order $order): JsonResponse
    {
        try {
            $validated = $request->validate([
                'payment_id' => 'required|string',
                'payment_status' => 'required|in:paid,completed'
            ]);

            // Check if order is already confirmed
            if ($order->status === 'confirmed' || $order->status === 'paid') {
                return response()->json([
                    'success' => true,
                    'message' => 'Order already confirmed',
                    'data' => $order
                ]);
            }

            // Update order status and payment details
            $order->update([
                'status' => 'confirmed',
                'payment_status' => $validated['payment_status'],
                'payment_id' => $validated['payment_id'],
                'paid_at' => now()
            ]);

            // Refresh order with relationships
            $order->load(['items.product', 'user']);

            // Generate invoice for online payment orders
            try {
                $invoice = \App\Models\Invoice::create([
                    'order_id' => $order->id,
                    'user_id' => $order->user_id,
                    'billing_name' => $order->billing_name,
                    'billing_email' => $order->billing_email,
                    'billing_phone' => $order->billing_phone,
                    'billing_address' => $order->billing_address,
                    'billing_city' => $order->billing_city,
                    'billing_state' => $order->billing_state,
                    'billing_postal_code' => $order->billing_postal_code,
                    'billing_country' => $order->billing_country,
                    'shipping_name' => $order->shipping_name,
                    'shipping_email' => $order->shipping_email,
                    'shipping_phone' => $order->shipping_phone,
                    'shipping_address' => $order->shipping_address,
                    'shipping_city' => $order->shipping_city,
                    'shipping_state' => $order->shipping_state,
                    'shipping_postal_code' => $order->shipping_postal_code,
                    'shipping_country' => $order->shipping_country,
                    'subtotal' => $order->subtotal,
                    'tax_amount' => $order->tax_amount,
                    'shipping_amount' => $order->shipping_amount,
                    'discount_amount' => $order->discount_amount,
                    'total_amount' => $order->total_amount,
                    'currency' => $order->currency,
                    'status' => 'paid',
                    'notes' => $order->notes,
                    'invoice_date' => now()->toDateString(),
                    'due_date' => now()->toDateString(),
                    'customer_name' => $order->shipping_name,
                    'customer_email' => $order->shipping_email,
                    'customer_address' => $order->shipping_address . ', ' . $order->shipping_city . ', ' . $order->shipping_state . ' ' . $order->shipping_postal_code,
                    'customer_phone' => $order->shipping_phone,
                ]);

                $pdfPath = app(\App\Http\Controllers\Api\InvoiceController::class)->generateInvoicePDF($invoice);
                
                // Send confirmation email with invoice
                Mail::to($order->shipping_email)->send(new OrderConfirmation($order, $pdfPath));
                
                Log::info('Order confirmation email sent after payment', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'email' => $order->shipping_email,
                    'payment_id' => $validated['payment_id']
                ]);
            } catch (\Exception $e) {
                Log::error('Failed to send order confirmation email', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage()
                ]);
                // Don't fail the entire request if email fails
            }

            // Log audit entry
            \App\Models\AuditLog::create([
                'user_id' => auth()->id() ?? $order->user_id,
                'action' => 'order_confirmed',
                'model_type' => 'Order',
                'model_id' => $order->id,
                'description' => "Order #{$order->order_number} confirmed after payment verification",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Order confirmed and email sent successfully',
                'data' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'email_sent' => true
                ]
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Order confirmation failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to confirm order: ' . $e->getMessage()
            ], 500);
        }
    }

    public function show(Order $order): JsonResponse
    {
        try {
            // Ensure the order belongs to the authenticated user
            if ($order->user_id !== auth()->id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to order'
                ], 403);
            }

            $order->load(['items.product', 'payments', 'invoice']);

            return response()->json([
                'success' => true,
                'data' => $order
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve order',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function cancel(Request $request, Order $order)
    {
        $user = $request->user();
        // Allow only admins or the order owner
        if ($user->role !== 'admin' && $order->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access to order'
            ], 403);
        }
        $order->status = 'cancelled';
        $order->cancelled_at = now();
        $order->save();

        return response()->json([
            'success' => true,
            'message' => 'Order cancelled successfully',
            'data' => $order
        ]);
    }

    public function track(Order $order): JsonResponse
    {
        try {
            // Ensure the order belongs to the authenticated user
            if ($order->user_id !== auth()->id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to order'
                ], 403);
            }

            $trackingInfo = [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'tracking_number' => $order->tracking_number,
                'carrier' => $order->carrier,
                'shipped_at' => $order->shipped_at,
                'delivered_at' => $order->delivered_at,
                'timeline' => $this->getOrderTimeline($order)
            ];

            return response()->json([
                'success' => true,
                'data' => $trackingInfo
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve tracking information',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function trackByOrderNumber($order_number)
    {
        $order = Order::where('order_number', $order_number)->first();

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found'
            ], 404);
        }

        $trackingInfo = [
            'order_number' => $order->order_number,
            'status' => $order->status,
            'tracking_number' => $order->tracking_number ?? null,
            'carrier' => $order->carrier ?? null,
            'shipped_at' => $order->shipped_at,
            'delivered_at' => $order->delivered_at,
            'timeline' => method_exists($this, 'getOrderTimeline') ? $this->getOrderTimeline($order) : [],
            'subtotal' => $order->subtotal,
            'tax_amount' => $order->tax_amount,
            'shipping_amount' => $order->shipping_amount,
            'discount_amount' => $order->discount_amount,
            'total_amount' => $order->total_amount,
            'currency' => $order->currency ?? 'INR',
            'shipping_name' => $order->shipping_name,
            'shipping_email' => $order->shipping_email,
            'shipping_phone' => $order->shipping_phone,
            'shipping_address' => $order->shipping_address,
            'shipping_city' => $order->shipping_city,
            'shipping_state' => $order->shipping_state,
            'shipping_postal_code' => $order->shipping_postal_code,
            'shipping_country' => $order->shipping_country,
            'billing_name' => $order->billing_name,
            'billing_email' => $order->billing_email,
            'billing_phone' => $order->billing_phone,
            'billing_address' => $order->billing_address,
            'billing_city' => $order->billing_city,
            'billing_state' => $order->billing_state,
            'billing_postal_code' => $order->billing_postal_code,
            'billing_country' => $order->billing_country,
            'items' => $order->items ?? [],
            'notes' => $order->notes,
            'created_at' => $order->created_at,
            'updated_at' => $order->updated_at,
        ];

        return response()->json([
            'success' => true,
            'data' => $trackingInfo
        ]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        try {
            $query = Order::with(['items.product', 'user'])
                ->orderBy($request->get('sort_by', 'created_at'), $request->get('sort_order', 'desc'));

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('order_number', 'like', "%$search%")
                      ->orWhere('shipping_name', 'like', "%$search%")
                      ->orWhere('shipping_email', 'like', "%$search%");
                });
            }

            $orders = $query->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $orders
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve admin orders',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'status' => 'required|string|in:pending,processing,shipped,delivered,cancelled,refunded'
        ]);
        $order->status = $request->status;
        $order->save();

        return response()->json(['success' => true, 'message' => 'Order status updated', 'data' => $order]);
    }

    private function applyCoupon(string $couponCode, float $subtotal): array
    {
        // This would integrate with your coupon system
        // For now, returning a basic structure
        return [
            'success' => false,
            'discount_amount' => 0,
            'coupon' => null
        ];
    }

    private function getOrderTimeline(Order $order): array
    {
        $timeline = [
            [
                'status' => 'pending',
                'title' => 'Order Placed',
                'description' => 'Your order has been placed successfully',
                'date' => $order->created_at,
                'completed' => true
            ]
        ];

        if ($order->status === 'processing' || $order->shipped_at || $order->delivered_at) {
            $timeline[] = [
                'status' => 'processing',
                'title' => 'Processing',
                'description' => 'Your order is being processed',
                'date' => $order->updated_at,
                'completed' => true
            ];
        }

        if ($order->shipped_at) {
            $timeline[] = [
                'status' => 'shipped',
                'title' => 'Shipped',
                'description' => 'Your order has been shipped',
                'date' => $order->shipped_at,
                'completed' => true
            ];
        }

        if ($order->delivered_at) {
            $timeline[] = [
                'status' => 'delivered',
                'title' => 'Delivered',
                'description' => 'Your order has been delivered',
                'date' => $order->delivered_at,
                'completed' => true
            ];
        }

        return $timeline;
    }
}