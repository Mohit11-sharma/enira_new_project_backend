<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Product;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class CouponController extends Controller
{
    /**
     * Display a listing of coupons
     */
    public function index(Request $request)
    {
        try {
            $query = Coupon::query();

            // Load creator relationship
            $query->with('creator:id,name');

            // Apply search filter
            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'LIKE', "%{$search}%")
                      ->orWhere('name', 'LIKE', "%{$search}%")
                      ->orWhere('description', 'LIKE', "%{$search}%");
                });
            }

            // Apply type filter
            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }

            // Apply status filter
            if ($request->filled('status')) {
                switch ($request->status) {
                    case 'active':
                        $query->where('is_active', true)
                              ->where(function ($q) {
                                  $q->whereNull('expires_at')
                                    ->orWhere('expires_at', '>', now());
                              });
                        break;
                    case 'inactive':
                        $query->where('is_active', false);
                        break;
                    case 'expired':
                        $query->where('expires_at', '<', now());
                        break;
                }
            }

            // Apply sorting
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Paginate results
            $perPage = $request->get('per_page', 20);
            $coupons = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $coupons,
                'message' => 'Coupons retrieved successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve coupons',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created coupon
     */
    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'code' => 'nullable|string|max:50|unique:coupons',
                'name' => 'required|string|max:255',
                'description' => 'nullable|string|max:1000',
                'type' => 'required|in:percentage,fixed,free_shipping',
                'value' => 'required|numeric|min:0',
                'minimum_amount' => 'nullable|numeric|min:0',
                'maximum_discount' => 'nullable|numeric|min:0',
                'usage_limit' => 'nullable|integer|min:1',
                'usage_limit_per_user' => 'nullable|integer|min:1',
                'starts_at' => 'nullable|date|after_or_equal:today',
                'expires_at' => 'nullable|date|after:starts_at',
                'applicable_products' => 'nullable|array',
                'applicable_products.*' => 'exists:products,id',
                'applicable_categories' => 'nullable|array',
                'applicable_categories.*' => 'string|max:100',
                'is_active' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation errors',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Generate unique code if not provided
            $code = $request->code;
            if (!$code) {
                do {
                    $code = 'COUP' . strtoupper(Str::random(6));
                } while (Coupon::where('code', $code)->exists());
            }

            // Validate percentage value
            if ($request->type === 'percentage' && $request->value > 100) {
                return response()->json([
                    'success' => false,
                    'message' => 'Percentage discount cannot exceed 100%',
                    'errors' => ['value' => ['Percentage discount cannot exceed 100%']]
                ], 422);
            }

            $createdBy = Auth::id() ?? $request->created_by ?? null;

            if (!$createdBy) {
                return response()->json([
                    'success' => false,
                    'message' => 'created_by is required (user must be authenticated or provided in request)'
                ], 422);
            }

            $coupon = Coupon::create([
                'code' => $code,
                'name' => $request->name,
                'description' => $request->description,
                'type' => $request->type,
                'value' => $request->value,
                'minimum_amount' => $request->minimum_amount,
                'maximum_discount' => $request->maximum_discount,
                'usage_limit' => $request->usage_limit,
                'usage_limit_per_user' => $request->usage_limit_per_user,
                'starts_at' => $request->starts_at,
                'expires_at' => $request->expires_at,
                'applicable_products' => $request->applicable_products,
                'applicable_categories' => $request->applicable_categories,
                'is_active' => $request->get('is_active', true),
                'created_by' => $createdBy,
            ]);

            // Log coupon creation
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'coupon_created',
                'model_type' => 'Coupon',
                'model_id' => $coupon->id,
                'new_values' => $coupon->toArray(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Coupon created successfully',
                'data' => $coupon->load('creator:id,name')
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create coupon',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified coupon
     */
    public function show(Coupon $coupon)
    {
        try {
            $coupon->load(['creator:id,name']);
            
            // Add computed fields
            $coupon->usage_count = $coupon->usages()->count();
            $coupon->is_expired = $coupon->expires_at && $coupon->expires_at < now();
            $coupon->days_until_expiry = $coupon->expires_at ? 
                now()->diffInDays($coupon->expires_at, false) : null;

            return response()->json([
                'success' => true,
                'data' => $coupon,
                'message' => 'Coupon retrieved successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve coupon',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the specified coupon
     */
    public function update(Request $request, Coupon $coupon)
    {
        try {
            $validator = Validator::make($request->all(), [
                'code' => 'string|max:50|unique:coupons,code,' . $coupon->id,
                'name' => 'string|max:255',
                'description' => 'nullable|string|max:1000',
                'type' => 'in:percentage,fixed,free_shipping',
                'value' => 'numeric|min:0',
                'minimum_amount' => 'nullable|numeric|min:0',
                'maximum_discount' => 'nullable|numeric|min:0',
                'usage_limit' => 'nullable|integer|min:1',
                'usage_limit_per_user' => 'nullable|integer|min:1',
                'starts_at' => 'nullable|date',
                'expires_at' => 'nullable|date|after:starts_at',
                'applicable_products' => 'nullable|array',
                'applicable_products.*' => 'exists:products,id',
                'applicable_categories' => 'nullable|array',
                'applicable_categories.*' => 'string|max:100',
                'is_active' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation errors',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Validate percentage value
            if ($request->type === 'percentage' && $request->value > 100) {
                return response()->json([
                    'success' => false,
                    'message' => 'Percentage discount cannot exceed 100%',
                    'errors' => ['value' => ['Percentage discount cannot exceed 100%']]
                ], 422);
            }

            $oldValues = $coupon->toArray();

            $coupon->update($request->only([
                'code', 'name', 'description', 'type', 'value', 'minimum_amount',
                'maximum_discount', 'usage_limit', 'usage_limit_per_user',
                'starts_at', 'expires_at', 'applicable_products', 'applicable_categories', 'is_active'
            ]));

            // Log coupon update
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'coupon_updated',
                'model_type' => 'Coupon',
                'model_id' => $coupon->id,
                'old_values' => $oldValues,
                'new_values' => $coupon->toArray(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Coupon updated successfully',
                'data' => $coupon->load('creator:id,name')
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update coupon',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified coupon
     */
    public function destroy(Request $request, Coupon $coupon)
    {
        try {
            $oldValues = $coupon->toArray();

            // Check if coupon has been used
            $usageCount = $coupon->usages()->count();
            if ($usageCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot delete coupon. It has been used {$usageCount} time(s)."
                ], 422);
            }

            $coupon->delete();

            // Log coupon deletion
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'coupon_deleted',
                'model_type' => 'Coupon',
                'model_id' => $coupon->id,
                'old_values' => $oldValues,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Coupon deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete coupon',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Validate a coupon code
     */
    public function validateCoupon(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'code' => 'required|string',
                'order_amount' => 'required|numeric|min:0',
                'products' => 'nullable|array',
                'products.*.id' => 'exists:products,id',
                'products.*.quantity' => 'integer|min:1',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation errors',
                    'errors' => $validator->errors()
                ], 422);
            }

            $coupon = Coupon::where('code', $request->code)->first();

            if (!$coupon) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid coupon code'
                ], 404);
            }

            // Load products if provided
            $products = collect();
            if ($request->products) {
                $productIds = collect($request->products)->pluck('id');
                $products = Product::whereIn('id', $productIds)->get();
            }

            // Validate coupon
            $validation = $this->validateCouponRules($coupon, $request->order_amount, $products, Auth::id());

            if (!$validation['valid']) {
                return response()->json([
                    'success' => false,
                    'message' => $validation['message']
                ], 422);
            }

            $discountAmount = $this->calculateDiscountAmount($coupon, $request->order_amount, $products);

            // Log coupon validation (only if user is authenticated)
            if (Auth::check()) {
                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'coupon_validated',
                    'model_type' => 'Coupon',
                    'model_id' => $coupon->id,
                    'new_values' => [
                        'order_amount' => $request->order_amount,
                        'discount_amount' => $discountAmount
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Coupon is valid',
                'data' => [
                    'coupon' => $coupon,
                    'discount_amount' => $discountAmount,
                    'final_amount' => max(0, $request->order_amount - $discountAmount)
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to validate coupon',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Apply a coupon to an order
     */
    public function applyCoupon(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'code' => 'required|string',
                'order_amount' => 'required|numeric|min:0',
                'products' => 'nullable|array',
                'order_details' => 'nullable|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation errors',
                    'errors' => $validator->errors()
                ], 422);
            }

            $coupon = Coupon::where('code', $request->code)->first();

            if (!$coupon) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid coupon code'
                ], 404);
            }

            // Load products if provided
            $products = collect();
            if ($request->products) {
                $productIds = collect($request->products)->pluck('id');
                $products = Product::whereIn('id', $productIds)->get();
            }

            // Validate coupon
            $validation = $this->validateCouponRules($coupon, $request->order_amount, $products, Auth::id());

            if (!$validation['valid']) {
                return response()->json([
                    'success' => false,
                    'message' => $validation['message']
                ], 422);
            }

            $discountAmount = $this->calculateDiscountAmount($coupon, $request->order_amount, $products);

            // Record coupon usage
            $usage = CouponUsage::create([
                'coupon_id' => $coupon->id,
                'user_id' => Auth::id(),
                'order_amount' => $request->order_amount,
                'discount_amount' => $discountAmount,
                'order_details' => $request->order_details,
            ]);

            // Increment usage count
            $coupon->increment('usage_count');

            // Log coupon application
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'coupon_applied',
                'model_type' => 'Coupon',
                'model_id' => $coupon->id,
                'new_values' => [
                    'usage_id' => $usage->id,
                    'order_amount' => $request->order_amount,
                    'discount_amount' => $discountAmount
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Coupon applied successfully',
                'data' => [
                    'usage' => $usage,
                    'discount_amount' => $discountAmount,
                    'final_amount' => max(0, $request->order_amount - $discountAmount)
                ]
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to apply coupon',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get usage history for a coupon
     */
    public function usageHistory(Coupon $coupon)
    {
        try {
            $usages = $coupon->usages()
                ->with('user:id,name,email')
                ->orderBy('created_at', 'desc')
                ->paginate(20);

            return response()->json([
                'success' => true,
                'data' => $usages,
                'message' => 'Usage history retrieved successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve usage history',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Validate coupon rules
     */
    private function validateCouponRules($coupon, $orderAmount, $products, $userId)
    {
        // Check if coupon is active
        if (!$coupon->is_active) {
            return ['valid' => false, 'message' => 'This coupon is not active'];
        }

        // Check if coupon has started
        if ($coupon->starts_at && $coupon->starts_at > now()) {
            return ['valid' => false, 'message' => 'This coupon is not yet active'];
        }

        // Check if coupon has expired
        if ($coupon->expires_at && $coupon->expires_at < now()) {
            return ['valid' => false, 'message' => 'This coupon has expired'];
        }

        // Check minimum amount
        if ($coupon->minimum_amount && $orderAmount < $coupon->minimum_amount) {
            return ['valid' => false, 'message' => "Minimum order amount of \${$coupon->minimum_amount} required"];
        }

        // Check usage limit
        if ($coupon->usage_limit && $coupon->usages()->count() >= $coupon->usage_limit) {
            return ['valid' => false, 'message' => 'This coupon has reached its usage limit'];
        }

        // Check per-user usage limit
        if ($coupon->usage_limit_per_user && $userId) {
            $userUsageCount = $coupon->usages()->where('user_id', $userId)->count();
            if ($userUsageCount >= $coupon->usage_limit_per_user) {
                return ['valid' => false, 'message' => 'You have reached the usage limit for this coupon'];
            }
        }

        // Check applicable products
        if ($coupon->applicable_products && $products->isNotEmpty()) {
            $applicableProductIds = $coupon->applicable_products;
            $orderProductIds = $products->pluck('id')->toArray();
            
            if (!array_intersect($applicableProductIds, $orderProductIds)) {
                return ['valid' => false, 'message' => 'This coupon is not applicable to the products in your cart'];
            }
        }

        // Check applicable categories
        if ($coupon->applicable_categories && $products->isNotEmpty()) {
            $applicableCategories = $coupon->applicable_categories;
            $orderCategories = $products->pluck('category')->unique()->toArray();
            
            if (!array_intersect($applicableCategories, $orderCategories)) {
                return ['valid' => false, 'message' => 'This coupon is not applicable to the product categories in your cart'];
            }
        }

        return ['valid' => true, 'message' => 'Coupon is valid'];
    }

    /**
     * Calculate discount amount
     */
    private function calculateDiscountAmount($coupon, $orderAmount, $products = null)
    {
        $discountAmount = 0;

        switch ($coupon->type) {
            case 'percentage':
                $discountAmount = ($orderAmount * $coupon->value) / 100;
                break;
            case 'fixed':
                $discountAmount = $coupon->value;
                break;
            case 'free_shipping':
                // For free shipping, we'd need to calculate shipping cost
                // For now, return 0 as placeholder
                $discountAmount = 0;
                break;
        }

        // Apply maximum discount limit
        if ($coupon->maximum_discount) {
            $discountAmount = min($discountAmount, $coupon->maximum_discount);
        }

        // Discount cannot exceed order amount
        $discountAmount = min($discountAmount, $orderAmount);

        return round($discountAmount, 2);
    }
}