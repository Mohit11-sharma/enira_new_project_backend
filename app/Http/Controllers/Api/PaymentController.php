<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Razorpay\Api\Api;

class PaymentController extends Controller
{
    private $razorpayId;
    private $razorpaySecret;

    public function __construct()
    {
        $this->razorpayId = env('RAZORPAY_KEY_ID');
        $this->razorpaySecret = env('RAZORPAY_KEY_SECRET');
    }

    /**
     * Initiate payment process
     * Supports both orderId and order_id parameter names
     */
    public function initiatePayment(Request $request): JsonResponse
    {
        try {
            Log::info('Payment initiation request received', [
                'request_data' => $request->all(),
                'user_id' => auth()->id()
            ]);

            // Support both orderId and order_id
            $orderId = $request->input('orderId') ?? $request->input('order_id');
            
            if (!$orderId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order ID is required'
                ], 400);
            }

            // Get order
            $order = Order::find($orderId);
            
            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order not found'
                ], 404);
            }

            // Verify order belongs to user (unless admin)
            if ($order->user_id !== auth()->id() && (!auth()->user() || !in_array(auth()->user()->role, ['admin', 'manager']))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to order'
                ], 403);
            }

            // Check if order is already paid
            if (in_array($order->payment_status, ['paid', 'completed'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order is already paid'
                ], 400);
            }

            // Handle COD if payment method is specified
            $paymentMethod = $request->input('paymentMethod') ?? $request->input('payment_method') ?? $order->payment_method;
            
            if ($paymentMethod === 'cod') {
                return $this->handleCODPayment($order);
            }

            // Default to Razorpay payment
            return $this->initiateRazorpayPayment($order, $paymentMethod ?? 'razorpay');

        } catch (\Exception $e) {
            Log::error('Payment initiation failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to initiate payment',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Handle Cash on Delivery payment
     */
    private function handleCODPayment(Order $order): JsonResponse
    {
        try {
            DB::beginTransaction();

            Log::info('Processing COD payment', ['order_id' => $order->id]);

            // Generate unique payment ID
            $paymentId = 'PAY-COD-' . strtoupper(uniqid());

            // Create payment record
            $payment = Payment::create([
                'payment_id' => $paymentId,
                'order_id' => $order->id,
                'user_id' => $order->user_id,
                'amount' => $order->total_amount,
                'currency' => $order->currency ?? 'INR',
                'status' => 'pending',
                'payment_method' => 'wallet', // Using wallet enum for COD
                'gateway' => 'cod',
                'gateway_response' => json_encode([
                    'method' => 'Cash on Delivery',
                    'status' => 'Pending delivery',
                    'created_at' => now()->toDateTimeString()
                ])
            ]);

            // Update order status
            $order->update([
                'payment_status' => 'pending',
                'payment_method' => 'cod',
                'status' => 'processing'
            ]);

            DB::commit();

            Log::info('COD payment processed successfully', [
                'order_id' => $order->id,
                'payment_id' => $payment->id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Order placed successfully with COD',
                'data' => [
                    'payment_id' => $payment->id,
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'payment_method' => 'cod',
                    'amount' => $order->total_amount,
                    'redirect_url' => null
                ]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('COD payment failed', [
                'error' => $e->getMessage(),
                'order_id' => $order->id
            ]);
            throw $e;
        }
    }

    /**
     * Initiate Razorpay payment
     */
    private function initiateRazorpayPayment(Order $order, string $paymentMethod): JsonResponse
    {
        try {
            Log::info('Initiating Razorpay payment', [
                'order_id' => $order->id,
                'amount' => $order->total_amount
            ]);

            if (!$this->razorpayId || !$this->razorpaySecret) {
                throw new \Exception('Razorpay credentials not configured');
            }

            $api = new Api($this->razorpayId, $this->razorpaySecret);

            // Create Razorpay order
            $razorpayOrderData = [
                'receipt' => $order->order_number,
                'amount' => round($order->total_amount * 100), // Amount in paise
                'currency' => $order->currency ?? 'INR',
                'payment_capture' => 1, // Auto capture payment
                'notes' => [
                    'order_id' => $order->id,
                    'customer_name' => $order->shipping_name,
                    'customer_email' => $order->shipping_email
                ]
            ];

            Log::info('Creating Razorpay order', $razorpayOrderData);

            $razorpayOrder = $api->order->create($razorpayOrderData);

            Log::info('Razorpay order created', [
                'razorpay_order_id' => $razorpayOrder->id
            ]);

            // Generate unique payment ID
            $paymentId = 'PAY-RZP-' . strtoupper(uniqid());

            // Map payment method to enum values
            $mappedMethod = $this->mapPaymentMethod($paymentMethod);

            // Create payment record
            $payment = Payment::create([
                'payment_id' => $paymentId,
                'order_id' => $order->id,
                'user_id' => $order->user_id,
                'amount' => $order->total_amount,
                'currency' => $order->currency ?? 'INR',
                'status' => 'pending',
                'payment_method' => $mappedMethod,
                'gateway' => 'razorpay',
                'gateway_order_id' => $razorpayOrder->id,
                'gateway_response' => json_encode([
                    'razorpay_order_id' => $razorpayOrder->id,
                    'initiated_at' => now()->toDateTimeString(),
                    'amount' => $razorpayOrder->amount,
                    'currency' => $razorpayOrder->currency
                ])
            ]);

            // Update order
            $order->update([
                'payment_method' => 'razorpay',
                'payment_status' => 'pending'
            ]);

            Log::info('Payment record created', [
                'payment_id' => $payment->id,
                'razorpay_order_id' => $razorpayOrder->id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Razorpay order created successfully',
                'data' => [
                    'payment_id' => $payment->id,
                    'razorpay_order_id' => $razorpayOrder->id,
                    'razorpay_key_id' => $this->razorpayId,
                    'amount' => round($order->total_amount * 100),
                    'currency' => $order->currency ?? 'INR',
                    'order_number' => $order->order_number,
                    'customer' => [
                        'name' => $order->shipping_name,
                        'email' => $order->shipping_email,
                        'contact' => $order->shipping_phone
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Razorpay payment initiation failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }

    /**
     * Map payment method to database enum
     */
    private function mapPaymentMethod(string $method): string
    {
        $mapping = [
            'razorpay' => 'easybuzz',
            'card' => 'card',
            'upi' => 'upi',
            'netbanking' => 'netbanking',
            'wallet' => 'wallet',
            'cod' => 'wallet'
        ];

        return $mapping[$method] ?? 'easybuzz';
    }

    /**
     * Verify Razorpay payment
     */
    public function verifyRazorpayPayment(Request $request): JsonResponse
    {
        try {
            Log::info('Razorpay payment verification request', $request->all());

            $validated = $request->validate([
                'razorpay_order_id' => 'required|string',
                'razorpay_payment_id' => 'required|string',
                'razorpay_signature' => 'required|string',
            ]);

            // Find payment by razorpay_order_id
            $payment = Payment::where('gateway_order_id', $validated['razorpay_order_id'])->first();
            
            if (!$payment) {
                Log::error('Payment not found for Razorpay order', [
                    'razorpay_order_id' => $validated['razorpay_order_id']
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'Payment record not found'
                ], 404);
            }

            $order = $payment->order;

            // Verify signature
            $api = new Api($this->razorpayId, $this->razorpaySecret);
            
            $attributes = [
                'razorpay_order_id' => $validated['razorpay_order_id'],
                'razorpay_payment_id' => $validated['razorpay_payment_id'],
                'razorpay_signature' => $validated['razorpay_signature']
            ];

            try {
                $api->utility->verifyPaymentSignature($attributes);
                Log::info('Razorpay signature verified successfully');
            } catch (\Exception $e) {
                Log::error('Razorpay signature verification failed', [
                    'error' => $e->getMessage(),
                    'payment_id' => $payment->id
                ]);
                
                $payment->update([
                    'status' => 'failed',
                    'failed_at' => now(),
                    'failure_reason' => 'Signature verification failed',
                    'gateway_response' => json_encode([
                        'error' => 'Signature verification failed',
                        'failed_at' => now()->toDateTimeString(),
                        'razorpay_payment_id' => $validated['razorpay_payment_id']
                    ])
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Payment verification failed - Invalid signature'
                ], 400);
            }

            DB::beginTransaction();

            // Fetch payment details from Razorpay
            try {
                $razorpayPayment = $api->payment->fetch($validated['razorpay_payment_id']);
                
                Log::info('Razorpay payment details fetched', [
                    'payment_id' => $razorpayPayment->id,
                    'status' => $razorpayPayment->status,
                    'method' => $razorpayPayment->method ?? null
                ]);
                
                // Update payment status
                $payment->update([
                    'status' => 'completed',
                    'gateway_payment_id' => $validated['razorpay_payment_id'],
                    'transaction_id' => $razorpayPayment->acquirer_data['bank_transaction_id'] ?? null,
                    'paid_at' => now(),
                    'gateway_response' => json_encode([
                        'razorpay_payment_id' => $validated['razorpay_payment_id'],
                        'razorpay_signature' => $validated['razorpay_signature'],
                        'method' => $razorpayPayment->method ?? null,
                        'bank' => $razorpayPayment->bank ?? null,
                        'wallet' => $razorpayPayment->wallet ?? null,
                        'vpa' => $razorpayPayment->vpa ?? null,
                        'card_id' => $razorpayPayment->card_id ?? null,
                        'paid_at' => now()->toDateTimeString(),
                        'captured' => $razorpayPayment->captured ?? false
                    ])
                ]);
            } catch (\Exception $e) {
                Log::warning('Could not fetch Razorpay payment details, but signature is valid', [
                    'error' => $e->getMessage()
                ]);
                
                // If fetching payment details fails, still mark as completed since signature is valid
                $payment->update([
                    'status' => 'completed',
                    'gateway_payment_id' => $validated['razorpay_payment_id'],
                    'paid_at' => now(),
                    'gateway_response' => json_encode([
                        'razorpay_payment_id' => $validated['razorpay_payment_id'],
                        'razorpay_signature' => $validated['razorpay_signature'],
                        'paid_at' => now()->toDateTimeString(),
                        'note' => 'Payment verified but details fetch failed'
                    ])
                ]);
            }

            // Update order
            $order->update([
                'payment_status' => 'paid',
                'status' => 'processing',
                'paid_at' => now()
            ]);

            DB::commit();

            Log::info('Payment verified and order updated successfully', [
                'order_id' => $order->id,
                'payment_id' => $payment->id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Payment verified successfully',
                'data' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'amount' => $order->total_amount,
                    'payment_id' => $validated['razorpay_payment_id'],
                    'status' => 'paid'
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Payment verification failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Payment verification failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Razorpay webhook handler
     */
    public function razorpayWebhook(Request $request): JsonResponse
    {
        try {
            Log::info('Razorpay webhook received', [
                'event' => $request->input('event'),
                'headers' => $request->headers->all()
            ]);

            // Verify webhook signature if secret is configured
            $webhookSecret = env('RAZORPAY_WEBHOOK_SECRET');
            if ($webhookSecret) {
                $webhookSignature = $request->header('X-Razorpay-Signature');
                $webhookBody = $request->getContent();

                $expectedSignature = hash_hmac('sha256', $webhookBody, $webhookSecret);
                
                if ($webhookSignature !== $expectedSignature) {
                    Log::warning('Razorpay webhook signature mismatch');
                    return response()->json(['status' => 'error'], 400);
                }
            }

            $event = $request->input('event');
            $payload = $request->input('payload.payment.entity');

            Log::info('Razorpay webhook processing', [
                'event' => $event,
                'order_id' => $payload['order_id'] ?? null
            ]);

            if ($event === 'payment.captured') {
                $orderId = $payload['order_id'] ?? null;
                
                if ($orderId) {
                    $payment = Payment::where('gateway_order_id', $orderId)->first();
                    
                    if ($payment && $payment->status !== 'completed') {
                        DB::beginTransaction();

                        $payment->update([
                            'status' => 'completed',
                            'gateway_payment_id' => $payload['id'] ?? null,
                            'paid_at' => now(),
                            'gateway_response' => json_encode([
                                'webhook_received_at' => now()->toDateTimeString(),
                                'webhook_event' => $event,
                                'payment_data' => $payload
                            ])
                        ]);

                        $payment->order->update([
                            'payment_status' => 'paid',
                            'status' => 'processing',
                            'paid_at' => now()
                        ]);

                        DB::commit();
                        
                        Log::info('Payment captured via webhook', [
                            'order_id' => $payment->order_id,
                            'payment_id' => $payment->id
                        ]);
                    }
                }
            } elseif ($event === 'payment.failed') {
                $orderId = $payload['order_id'] ?? null;
                
                if ($orderId) {
                    $payment = Payment::where('gateway_order_id', $orderId)->first();
                    
                    if ($payment) {
                        $payment->update([
                            'status' => 'failed',
                            'failed_at' => now(),
                            'failure_reason' => $payload['error_description'] ?? 'Payment failed',
                            'gateway_response' => json_encode([
                                'webhook_received_at' => now()->toDateTimeString(),
                                'webhook_event' => $event,
                                'error_data' => $payload
                            ])
                        ]);

                        $payment->order->update([
                            'payment_status' => 'failed'
                        ]);
                        
                        Log::info('Payment failed via webhook', [
                            'order_id' => $payment->order_id,
                            'payment_id' => $payment->id,
                            'reason' => $payload['error_description'] ?? 'Unknown'
                        ]);
                    }
                }
            }

            return response()->json(['status' => 'success']);

        } catch (\Exception $e) {
            Log::error('Razorpay webhook processing failed', [
                'error' => $e->getMessage(),
                'request' => $request->all()
            ]);

            return response()->json(['status' => 'error'], 500);
        }
    }

    /**
     * Get payment history for user
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $payments = Payment::where('user_id', auth()->id())
                ->with(['order'])
                ->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $payments
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to retrieve payments', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve payments',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Get specific payment details
     */
    public function show(Payment $payment): JsonResponse
    {
        try {
            // Authorization check
            if ($payment->user_id !== auth()->id() && (!auth()->user() || !in_array(auth()->user()->role, ['admin', 'manager']))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 403);
            }

            $payment->load(['order']);

            return response()->json([
                'success' => true,
                'data' => $payment
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to retrieve payment', [
                'error' => $e->getMessage(),
                'payment_id' => $payment->id ?? null
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve payment',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Initiate refund (Admin only)
     */
    public function initiateRefund(Request $request): JsonResponse
    {
        try {
            // Authorization check
            if (!auth()->user() || !in_array(auth()->user()->role, ['admin', 'manager'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized - Admin access required'
                ], 403);
            }

            $validated = $request->validate([
                'payment_id' => 'required|exists:payments,id',
                'amount' => 'nullable|numeric|min:1',
                'reason' => 'nullable|string|max:500'
            ]);

            $payment = Payment::findOrFail($validated['payment_id']);
            $order = $payment->order;

            if ($payment->gateway !== 'razorpay' || $payment->status !== 'completed') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot refund this payment. Payment must be completed via Razorpay.'
                ], 400);
            }

            if ($payment->status === 'refunded') {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment already refunded'
                ], 400);
            }

            $api = new Api($this->razorpayId, $this->razorpaySecret);
            $razorpayPaymentId = $payment->gateway_payment_id;

            if (!$razorpayPaymentId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Razorpay payment ID not found'
                ], 400);
            }

            // Create refund
            $refundAmount = isset($validated['amount']) ? round($validated['amount'] * 100) : null;
            
            Log::info('Initiating Razorpay refund', [
                'payment_id' => $payment->id,
                'razorpay_payment_id' => $razorpayPaymentId,
                'amount' => $refundAmount
            ]);
            
            $refund = $api->payment->fetch($razorpayPaymentId)->refund([
                'amount' => $refundAmount,
                'speed' => 'normal',
                'notes' => [
                    'reason' => $validated['reason'] ?? 'Customer request',
                    'order_id' => $order->id,
                    'order_number' => $order->order_number
                ]
            ]);

            // Update payment
            $payment->update([
                'status' => 'refunded',
                'refunded_amount' => $refund->amount / 100,
                'refunded_at' => now(),
                'refund_id' => $refund->id,
                'refund_reason' => $validated['reason'] ?? null,
                'gateway_response' => json_encode([
                    'refund_data' => [
                        'refund_id' => $refund->id,
                        'amount' => $refund->amount / 100,
                        'status' => $refund->status,
                        'refunded_at' => now()->toDateTimeString(),
                        'speed' => $refund->speed ?? 'normal'
                    ]
                ])
            ]);

            // Update order
            $order->update([
                'status' => 'refunded',
                'payment_status' => 'refunded'
            ]);

            Log::info('Refund initiated successfully', [
                'payment_id' => $payment->id,
                'refund_id' => $refund->id,
                'amount' => $refund->amount / 100
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Refund initiated successfully',
                'data' => [
                    'refund_id' => $refund->id,
                    'amount' => $refund->amount / 100,
                    'status' => $refund->status,
                    'currency' => $order->currency ?? 'INR'
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Refund initiation failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'payment_id' => $validated['payment_id'] ?? null
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Refund initiation failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Get payment methods (placeholder - can be expanded)
     */
    public function getPaymentMethods(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                ['id' => 'razorpay', 'name' => 'Razorpay', 'enabled' => true],
                ['id' => 'cod', 'name' => 'Cash on Delivery', 'enabled' => true],
            ]
        ]);
    }

    /**
     * Add payment method (placeholder - can be expanded)
     */
    public function addPaymentMethod(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Payment method functionality coming soon'
        ]);
    }

    /**
     * Remove payment method (placeholder - can be expanded)
     */
    public function removePaymentMethod($paymentMethod): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Payment method functionality coming soon'
        ]);
    }

    /**
     * Payment summary for reports (Admin)
     */
    public function paymentSummary(Request $request): JsonResponse
    {
        try {
            if (!auth()->user() || !in_array(auth()->user()->role, ['admin', 'manager'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }

            $summary = [
                'total_payments' => Payment::count(),
                'completed_payments' => Payment::where('status', 'completed')->count(),
                'pending_payments' => Payment::where('status', 'pending')->count(),
                'failed_payments' => Payment::where('status', 'failed')->count(),
                'refunded_payments' => Payment::where('status', 'refunded')->count(),
                'total_amount' => Payment::where('status', 'completed')->sum('amount'),
                'refunded_amount' => Payment::where('status', 'refunded')->sum('refunded_amount'),
            ];

            return response()->json([
                'success' => true,
                'data' => $summary
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to generate payment summary', [
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate payment summary'
            ], 500);
        }
    }
}