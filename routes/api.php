<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\TeamMemberController;
use App\Http\Controllers\Api\DonationController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\DocumentRequestController;
use App\Http\Controllers\PdfController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// ===========================================
// PUBLIC ROUTES (No Authentication Required)
// ===========================================

// Document Requests - PUBLIC (Users can submit without auth)
Route::post('document-requests', [DocumentRequestController::class, 'store'])->name('document-requests.store');

// PDF Routes
Route::get('get-pdf', [PdfController::class, 'getPdf'])->name('api.get-pdf');
Route::get('pdf-info', [PdfController::class, 'getPdfInfo'])->name('api.pdf-info');

// Authentication routes
Route::post('register', [AuthController::class, 'register']);
Route::post('login', [AuthController::class, 'login']);

// Public product routes (accessible without authentication)
Route::get('products', [ProductController::class, 'index']);
Route::get('products/{product}', [ProductController::class, 'show']);
Route::get('products-on-sale', [ProductController::class, 'onSaleProducts']);

// Public coupon validation (for checking availability)
Route::post('coupons/check', [CouponController::class, 'checkAvailability']);

// ===========================================
// PAYMENT GATEWAY WEBHOOKS (PUBLIC ROUTES)
// ===========================================
// These routes must be public for payment gateway callbacks

// Razorpay Webhook (CRITICAL: Must be public)
Route::post('webhooks/razorpay', [PaymentController::class, 'razorpayWebhook'])->name('webhooks.razorpay');

// EasyBuzz Payment Webhooks (if still using EasyBuzz)
Route::post('payments/easybuzz/webhook', [PaymentController::class, 'easybuzzWebhook']);
Route::post('payments/easybuzz/success', [PaymentController::class, 'paymentSuccess']);
Route::post('payments/easybuzz/failure', [PaymentController::class, 'paymentFailure']);

// Coupon API Resource (consider removing if redundant with /coupons routes)
Route::apiResource('coupons', CouponController::class);

// Order Tracking by Order Number (Public)
Route::get('orders/track/{order_number}', [OrderController::class, 'trackByOrderNumber']);
Route::get('orders/{order}/tracking', [OrderController::class, 'track']);

// Public Invoice Download
Route::get('invoices/{invoice}/download', [InvoiceController::class, 'download']);

// Image Upload
Route::post('upload-image', [\App\Http\Controllers\Api\UploadController::class, 'uploadImage']);

// Team Members (Public)
Route::get('team-members', [TeamMemberController::class, 'index']);
Route::get('team-members/{id}', [TeamMemberController::class, 'show']);

// Donations (Public)
Route::prefix('donations')->group(function () {
    Route::post('create-order', [DonationController::class, 'createOrder']);
    Route::post('create-subscription', [DonationController::class, 'createSubscription']);
    Route::post('verify-payment', [DonationController::class, 'verifyPayment']);
    Route::post('verify-subscription', [DonationController::class, 'verifySubscription']);
    Route::post('webhook', [DonationController::class, 'webhook']);
    Route::get('/', [DonationController::class, 'index']);
    Route::get('donors/{donorId}/certificates', [DonationController::class, 'getDonorCertificates']);
    Route::get('certificates/{donationId}/download', [DonationController::class, 'downloadCertificate']);
});

// Slides
Route::get('slides', [\App\Http\Controllers\Api\SlideController::class, 'index']);

// Contact Form
Route::post('contact', [ContactController::class, 'send']);

// Document Verification
Route::get('verify-documents', [DocumentRequestController::class, 'verifyDocuments']);

// Test route for API connectivity
Route::get('test', function () {
    return response()->json([
        'success' => true,
        'message' => 'API is working',
        'timestamp' => now(),
        'version' => '2.1.0',
        'payment_system' => 'Razorpay + COD',
    ]);
});

// Health check route
Route::get('health', function () {
    try {
        \DB::connection()->getPdo();
        $dbStatus = 'connected';
    } catch (\Exception $e) {
        $dbStatus = 'disconnected';
    }

    return response()->json([
        'status' => 'healthy',
        'services' => [
            'database' => $dbStatus,
            'cache' => 'active',
            'storage' => 'accessible',
            'razorpay' => env('RAZORPAY_KEY_ID') ? 'configured' : 'not configured',
        ],
        'timestamp' => now(),
        'php_version' => PHP_VERSION,
        'laravel_version' => app()->version(),
    ]);
});

// ===========================================
// PROTECTED ROUTES (Require Authentication)
// ===========================================
Route::middleware('auth:sanctum')->group(function () {
    
    // User Authentication & Profile
    Route::get('user', function (Request $request) {
        return $request->user();
    });
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
    Route::put('profile', [AuthController::class, 'updateProfile']);


// Document Request Routes
    Route::prefix('document-requests')->group(function () {
        // // Public route - submit document request
        // Route::post('/', [DocumentRequestController::class, 'store']);
        
        // Admin routes
        Route::get('/stats', [DocumentRequestController::class, 'stats']); // MUST be before /{id}
        Route::get('/', [DocumentRequestController::class, 'index']);
        Route::get('/{id}', [DocumentRequestController::class, 'show']);
        Route::post('/{id}/approve', [DocumentRequestController::class, 'approve']);
        Route::post('/{id}/decline', [DocumentRequestController::class, 'decline']);
        Route::delete('/{id}', [DocumentRequestController::class, 'destroy']);
    });
    
    // ===========================================
    // CART MANAGEMENT
    // ===========================================
    Route::prefix('cart')->group(function () {
        Route::get('/', [CartController::class, 'index']);
        Route::post('add', [CartController::class, 'addItem']);
        Route::put('update/{cartItem}', [CartController::class, 'updateItem']);
        Route::delete('remove/{cartItem}', [CartController::class, 'removeItem']);
        Route::delete('clear', [CartController::class, 'clearCart']);
        Route::get('count', [CartController::class, 'getItemCount']);
        Route::get('total', [CartController::class, 'getCartTotal']);
    });
    
    // ===========================================
    // ORDER MANAGEMENT
    // ===========================================
    Route::prefix('orders')->group(function () {
        Route::get('/', [OrderController::class, 'index']);
        Route::post('/', [OrderController::class, 'store']);
        Route::get('{order}', [OrderController::class, 'show']);
        Route::post('{order}/confirm', [OrderController::class, 'confirmOrder']);
        Route::put('{order}/cancel', [OrderController::class, 'cancel']);
        Route::get('{order}/track', [OrderController::class, 'track']);
        Route::post('{order}/review', [OrderController::class, 'addReview']);
        Route::put('{order}/status', [OrderController::class, 'updateStatus']);
        Route::post('{order}/ship', [OrderController::class, 'markAsShipped']);
        Route::post('{order}/deliver', [OrderController::class, 'markAsDelivered']);
        Route::post('{order}/refund', [OrderController::class, 'processRefund']);
        Route::post('{order}/print-invoice', [InvoiceController::class, 'generateFromOrder']);
    });
    
    // ===========================================
    // COUPON & DISCOUNT MANAGEMENT
    // ===========================================
    Route::prefix('coupons')->group(function () {
        Route::get('/', [CouponController::class, 'index']);
        Route::post('validate', [CouponController::class, 'validateCoupon']);
        Route::post('apply', [CouponController::class, 'applyCoupon']);
        Route::delete('remove', [CouponController::class, 'removeCoupon']);
        Route::get('my-usage', [CouponController::class, 'userCouponUsage']);
        Route::post('create', [CouponController::class, 'store']);
        Route::put('{coupon}', [CouponController::class, 'update']);
        Route::delete('{coupon}', [CouponController::class, 'destroy']);
        Route::get('{coupon}/usage-history', [CouponController::class, 'usageHistory']);
        Route::put('{coupon}/toggle-status', [CouponController::class, 'toggleStatus']);
    });
    
    // ===========================================
    // INVOICE MANAGEMENT
    // ===========================================
    Route::prefix('invoices')->group(function () {
        Route::get('/', [InvoiceController::class, 'index']);
        Route::get('{invoice}', [InvoiceController::class, 'show']);
        Route::get('{invoice}/download', [InvoiceController::class, 'download']);
        Route::post('{invoice}/email', [InvoiceController::class, 'sendByEmail']);
        Route::post('generate/{order}', [InvoiceController::class, 'generateFromOrder']);
        Route::put('{invoice}/update', [InvoiceController::class, 'update']);
        Route::post('{invoice}/void', [InvoiceController::class, 'voidInvoice']);
        Route::get('reports/monthly', [InvoiceController::class, 'monthlyReport']);
        Route::get('reports/yearly', [InvoiceController::class, 'yearlyReport']);
    });
    
    // ===========================================
    // ORDER TRACKING
    // ===========================================
    Route::prefix('tracking')->group(function () {
        Route::get('order/{order}', [OrderController::class, 'getTrackingInfo']);
        Route::post('order/{order}/update', [OrderController::class, 'updateTrackingInfo']);
        Route::get('order/{order}/timeline', [OrderController::class, 'getOrderTimeline']);
        Route::post('order/{order}/notification', [OrderController::class, 'sendTrackingNotification']);
    });
    
    // ===========================================
    // DISCOUNT MANAGEMENT (Admin)
    // ===========================================
    Route::prefix('discounts')->group(function () {
        Route::get('/', [CouponController::class, 'getActiveDiscounts']);
        Route::post('bulk-apply', [CouponController::class, 'bulkApplyDiscount']);
        Route::post('category-discount', [CouponController::class, 'applyCategoryDiscount']);
        Route::delete('remove-expired', [CouponController::class, 'removeExpiredDiscounts']);
    });
    
    // ===========================================
    // PRODUCT MANAGEMENT (CRUD)
    // ===========================================
    Route::post('products', [ProductController::class, 'store']);
    Route::put('products/{product}', [ProductController::class, 'update']);
    Route::delete('products/{product}', [ProductController::class, 'destroy']);
    Route::put('products/{product}/status', [ProductController::class, 'updateStatus']);
    Route::post('products/bulk-delete', [ProductController::class, 'bulkDelete']);
    Route::post('products/bulk-status', [ProductController::class, 'bulkUpdateStatus']);
    
    // ===========================================
    // AUDIT LOGS (Admin/Manager)
    // ===========================================
    Route::prefix('audit-logs')->group(function () {
        Route::get('/', [AuditLogController::class, 'index']);
        Route::get('stats', [AuditLogController::class, 'stats']);
        Route::get('user/{userId}', [AuditLogController::class, 'userActivity']);
        Route::get('orders', [AuditLogController::class, 'orderActivity']);
        Route::get('payments', [AuditLogController::class, 'paymentActivity']);
    });
    
    // ===========================================
    // REPORTS & ANALYTICS (Admin)
    // ===========================================
    Route::prefix('reports')->group(function () {
        Route::get('sales', [OrderController::class, 'salesReport']);
        Route::get('orders/status', [OrderController::class, 'orderStatusReport']);
        Route::get('payments/summary', [PaymentController::class, 'paymentSummary']);
        Route::get('coupons/usage', [CouponController::class, 'couponUsageReport']);
        Route::get('revenue/monthly', [OrderController::class, 'monthlyRevenue']);
        Route::get('revenue/yearly', [OrderController::class, 'yearlyRevenue']);
    });
    
    // ===========================================
    // PAYMENT ROUTES
    // ===========================================
    Route::prefix('payments')->group(function () {
        Route::post('initiate', [PaymentController::class, 'initiatePayment'])->name('payments.initiate');
        Route::post('razorpay/verify', [PaymentController::class, 'verifyRazorpayPayment'])->name('payments.razorpay.verify');
        Route::get('/', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('{payment}', [PaymentController::class, 'show'])->name('payments.show');
        Route::post('{payment}/verify', [PaymentController::class, 'verifyPayment'])->name('payments.verify');
        Route::post('refund', [PaymentController::class, 'initiateRefund'])->name('payments.refund');
        
        Route::prefix('easybuzz')->group(function () {
            Route::post('create-order', [PaymentController::class, 'createEasyBuzzOrder']);
            Route::post('verify-payment', [PaymentController::class, 'verifyEasyBuzzPayment']);
            Route::get('payment-status/{transactionId}', [PaymentController::class, 'getEasyBuzzPaymentStatus']);
            Route::post('refund', [PaymentController::class, 'initiateEasyBuzzRefund']);
            Route::get('refund-status/{refundId}', [PaymentController::class, 'getEasyBuzzRefundStatus']);
        });
        
        Route::get('methods', [PaymentController::class, 'getPaymentMethods']);
        Route::post('methods/add', [PaymentController::class, 'addPaymentMethod']);
        Route::delete('methods/{paymentMethod}', [PaymentController::class, 'removePaymentMethod']);
    });
    
    // ===========================================
    // ADMIN ROUTES
    // ===========================================
    Route::get('admin/orders', [OrderController::class, 'adminIndex']);
    
    // Team Members Management (Admin)
    Route::put('team-members/{id}', [TeamMemberController::class, 'update']);
    Route::delete('team-members/{id}', [TeamMemberController::class, 'destroy']);
    
    // Slides Management (Admin)
    Route::post('slides', [\App\Http\Controllers\Api\SlideController::class, 'store']);
    
    // Donations Management (Admin)
    Route::post('donations/{id}/certificate', [DonationController::class, 'uploadCertificate']);
});
