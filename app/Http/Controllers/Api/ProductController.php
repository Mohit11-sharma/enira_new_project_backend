<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class ProductController extends Controller
{
    public function __construct()
    {
        // Middleware will be handled in routes
    }

    public function index(Request $request)
    {
        try {
            Log::info('ProductController index called', [
                'params' => $request->all(),
                'user' => auth()->check() ? auth()->id() : 'guest'
            ]);

            // Log product viewing (only if user is authenticated)
            if (auth()->check()) {
                try {
                    AuditLog::create([
                        'user_id' => auth()->id(),
                        'action' => 'products_viewed',
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);
                } catch (\Exception $e) {
                    Log::warning('Failed to create audit log: ' . $e->getMessage());
                }
            }

            $query = Product::query();

            // Only load creator relationship if we need it and AuditLog exists
            if (auth()->check() && auth()->user() && auth()->user()->hasAnyRole(['admin', 'manager'])) {
                $query->with('creator:id,name');
            }

            // Apply filters
            if ($request->filled('category')) {
                $query->where('category', $request->category);
                Log::info('Applied category filter', ['category' => $request->category]);
            }

            if ($request->filled('search')) {
                $query->where(function ($q) use ($request) {
                    $q->where('name', 'LIKE', "%{$request->search}%")
                      ->orWhere('description', 'LIKE', "%{$request->search}%");
                });
                Log::info('Applied search filter', ['search' => $request->search]);
            }

            if ($request->filled('status')) {
                if ($request->status === 'active') {
                    $query->where('is_active', true);
                } elseif ($request->status === 'inactive') {
                    $query->where('is_active', false);
                }
                Log::info('Applied status filter', ['status' => $request->status]);
            } else {
                // Default to active products for public view
                if (!auth()->check() || !auth()->user()?->hasAnyRole(['admin', 'manager'])) {
                    $query->where('is_active', true);
                }
            }

            if ($request->filled('on_sale')) {
                $query->where('is_on_sale', true);
            }

            // Apply sorting
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            
            // Validate sort fields
            $allowedSortFields = ['name', 'price', 'stock', 'created_at', 'updated_at'];
            if (in_array($sortBy, $allowedSortFields)) {
                $query->orderBy($sortBy, $sortOrder);
            } else {
                $query->orderBy('created_at', 'desc');
            }

            Log::info('Applied sorting', ['sort_by' => $sortBy, 'sort_order' => $sortOrder]);

            // Get pagination parameters
            $perPage = min($request->get('per_page', 10), 100); // Max 100 items per page
            
            Log::info('About to paginate', ['per_page' => $perPage]);
            
            $products = $query->paginate($perPage);

            Log::info('Products fetched successfully', [
                'count' => $products->count(),
                'total' => $products->total()
            ]);

            return response()->json([
                'success' => true,
                'data' => $products->items(),
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
                'from' => $products->firstItem(),
                'to' => $products->lastItem()
            ]);

        } catch (\Exception $e) {
            Log::error('Products index error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'line' => $e->getLine(),
                'file' => $e->getFile()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch products',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            Log::info('ProductController store called', [
                'data' => $request->all(),
                'user' => auth()->check() ? auth()->id() : 'guest',
                'headers' => $request->headers->all(),
                'content_type' => $request->header('Content-Type')
            ]);

            // Check if user is authenticated
            if (!auth()->check()) {
                Log::warning('Unauthenticated user trying to create product');
                return response()->json([
                    'success' => false,
                    'message' => 'Authentication required'
                ], 401);
            }

            // Log what we received
            Log::info('Request validation data:', [
                'name' => $request->get('name'),
                'description' => $request->get('description'),
                'category' => $request->get('category'),
                'price' => $request->get('price'),
                'stock_quantity' => $request->get('stock_quantity'),
                'sku' => $request->get('sku'),
                'image' => $request->get('image'),
                'status' => $request->get('status'),
                'all_input' => $request->all()
            ]);

            // Handle both file uploads and URL strings for image
            $imageValidationRule = 'nullable';
            
            if ($request->hasFile('image')) {
                $imageValidationRule = 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048';
            } elseif ($request->filled('image')) {
                $imageValidationRule = 'nullable|string';
            }

            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'description' => 'nullable|string',
                'category' => 'required|string|max:100',
                'price' => 'required|numeric|min:0',
                'stock_quantity' => 'required|integer|min:0',
                'sku' => 'nullable|string|max:100|unique:products,sku',
                'image' => $imageValidationRule,
                'images' => 'nullable|array',
                'images.*' => 'nullable|string',
                'status' => 'nullable|in:active,inactive'
            ]);

            if ($validator->fails()) {
                Log::warning('Product validation failed', [
                    'errors' => $validator->errors()->toArray(),
                    'input' => $request->all()
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'Validation errors',
                    'errors' => $validator->errors(),
                    'debug_info' => [
                        'received_fields' => array_keys($request->all()),
                        'required_fields' => ['name', 'category', 'price', 'stock_quantity'],
                        'input_data' => $request->all()
                    ]
                ], 422);
            }

            $imagePath = null;
            
            if ($request->hasFile('image')) {
                // Handle file upload
                $imagePath = $request->file('image')->store('products', 'public');
                Log::info('Image uploaded', ['path' => $imagePath]);
            } elseif ($request->filled('image')) {
                // Handle URL string (from ImageBB or other external services)
                $imagePath = $request->image;
                Log::info('Image URL provided', ['url' => $imagePath]);
            }

            // Fix the status logic - this was the issue
            $status = $request->get('status', 'active'); // Default to 'active' if not provided
            $isActive = true; // Default to active
            
            if ($status === 'inactive') {
                $isActive = false;
            } else if ($status === 'active') {
                $isActive = true;
            }
            
            Log::info('Status processing', [
                'received_status' => $status,
                'calculated_is_active' => $isActive
            ]);

            // Prepare product data
            // Determine images array: prefer `images` field, fall back to single uploaded/URL image
            $images = [];
            if ($request->filled('images') && is_array($request->images)) {
                $images = $request->images;
            } elseif ($imagePath) {
                $images = [$imagePath];
            } elseif ($request->filled('image')) {
                $images = [$request->image];
            }

            $productData = [
                'name' => $request->name,
                'description' => $request->description,
                'category' => $request->category,
                'price' => $request->price,
                'stock' => $request->stock_quantity, // Map to the correct field
                'sku' => $request->sku,
                // Keep single image for backwards compatibility
                'image' => $imagePath,
                // Save images array (Product model casts `images` -> array)
                'images' => $images,
                'is_active' => $isActive, // Use the calculated value
                'created_by' => auth()->id(),
            ];

            Log::info('Creating product with data', $productData);

            $product = Product::create($productData);

            Log::info('Product created successfully', ['product_id' => $product->id]);

            // Load creator relationship if available
            try {
                $product->load('creator:id,name');
            } catch (\Exception $e) {
                Log::warning('Failed to load creator relationship: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Product created successfully',
                'data' => $product
            ], 201);

        } catch (\Exception $e) {
            Log::error('Product creation error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
                'request_data' => $request->all()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to create product',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
                'debug_info' => config('app.debug') ? [
                    'line' => $e->getLine(),
                    'file' => basename($e->getFile()),
                    'trace' => $e->getTraceAsString()
                ] : null
            ], 500);
        }
    }

    public function show(Request $request, Product $product)
    {
        try {
            // Log individual product viewing (only if user is authenticated)
            if (auth()->check()) {
                try {
                    AuditLog::create([
                        'user_id' => auth()->id(),
                        'action' => 'product_viewed',
                        'model_type' => 'Product',
                        'model_id' => $product->id,
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);
                } catch (\Exception $e) {
                    Log::warning('Failed to create audit log: ' . $e->getMessage());
                }
            }

            // Load creator relationship if available
            try {
                $product->load('creator:id,name');
            } catch (\Exception $e) {
                Log::warning('Failed to load creator relationship: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'data' => $product
            ]);

        } catch (\Exception $e) {
            Log::error('Product show error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch product',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    public function update(Request $request, Product $product)
    {
        try {
            // Check if user is authenticated
            if (!auth()->check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Authentication required'
                ], 401);
            }

            // Handle both file uploads and URL strings for image
            $imageValidationRule = 'nullable';
            
            if ($request->hasFile('image')) {
                $imageValidationRule = 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048';
            } elseif ($request->filled('image')) {
                $imageValidationRule = 'nullable|string';
            }

            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|string|max:255',
                'description' => 'nullable|string',
                'category' => 'sometimes|string|max:100',
                'price' => 'sometimes|numeric|min:0',
                'stock_quantity' => 'sometimes|integer|min:0',
                'sku' => 'nullable|string|max:100|unique:products,sku,' . $product->id,
                'image' => $imageValidationRule,
                'images' => 'nullable|array',
                'images.*' => 'nullable|string',
                'status' => 'nullable|in:active,inactive'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation errors',
                    'errors' => $validator->errors()
                ], 422);
            }

            $updateData = $request->only(['name', 'description', 'category', 'price', 'sku']);
            
            if ($request->filled('stock_quantity')) {
                $updateData['stock'] = $request->stock_quantity;
            }
            
            // Fix status update logic
            if ($request->filled('status')) {
                $updateData['is_active'] = $request->status === 'active';
            }

            // Handle image update
            if ($request->hasFile('image')) {
                // Delete old image if it's a local file
                if ($product->image && !str_starts_with($product->image, 'http')) {
                    Storage::disk('public')->delete($product->image);
                }
                $updateData['image'] = $request->file('image')->store('products', 'public');
                // Also ensure images array contains the new uploaded image URL
                $updateData['images'] = array_merge($product->images ?? [], [$updateData['image']]);
            } elseif ($request->filled('image')) {
                // Handle URL string
                $updateData['image'] = $request->image;
                // If images array is provided, we'll prefer that; otherwise ensure images includes the provided image
                if (empty($request->images)) {
                    $updateData['images'] = array_merge($product->images ?? [], [$request->image]);
                }
            }

            // If images array is provided explicitly in the request, use it (could be removing/adding images)
            if ($request->filled('images') && is_array($request->images)) {
                // If existing stored local images are being removed, attempt to delete them
                $existing = $product->images ?? [];
                $toDelete = array_values(array_diff($existing, $request->images));
                foreach ($toDelete as $maybeLocal) {
                    if ($maybeLocal && !str_starts_with($maybeLocal, 'http')) {
                        Storage::disk('public')->delete($maybeLocal);
                    }
                }

                $updateData['images'] = $request->images;
                // Ensure `image` single fallback points to first image or null
                $updateData['image'] = $request->images[0] ?? null;
            }

            $product->update($updateData);

            // Load creator relationship if available
            try {
                $product->load('creator:id,name');
            } catch (\Exception $e) {
                Log::warning('Failed to load creator relationship: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Product updated successfully',
                'data' => $product
            ]);

        } catch (\Exception $e) {
            Log::error('Product update error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update product',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    public function destroy(Product $product)
    {
        try {
            // Check if user is authenticated
            if (!auth()->check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Authentication required'
                ], 401);
            }

            // Delete image file if it's stored locally
            // Delete any locally stored images referenced in `images` or `image`
            $allImages = array_filter(array_merge($product->images ?? [], [$product->image]));
            foreach ($allImages as $img) {
                if ($img && !str_starts_with($img, 'http')) {
                    Storage::disk('public')->delete($img);
                }
            }

            $product->delete();

            return response()->json([
                'success' => true,
                'message' => 'Product deleted successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Product deletion error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete product',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    public function updateStatus(Request $request, Product $product)
    {
        try {
            // Check if user is authenticated
            if (!auth()->check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Authentication required'
                ], 401);
            }

            $validator = Validator::make($request->all(), [
                'status' => 'required|in:active,inactive'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation errors',
                    'errors' => $validator->errors()
                ], 422);
            }

            $product->update([
                'is_active' => $request->status === 'active'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Product status updated successfully',
                'data' => $product
            ]);

        } catch (\Exception $e) {
            Log::error('Product status update error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update product status',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    public function bulkDelete(Request $request)
    {
        try {
            // Check if user is authenticated
            if (!auth()->check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Authentication required'
                ], 401);
            }

            $validator = Validator::make($request->all(), [
                'ids' => 'required|array',
                'ids.*' => 'integer|exists:products,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation errors',
                    'errors' => $validator->errors()
                ], 422);
            }

            $products = Product::whereIn('id', $request->ids)->get();
            
            foreach ($products as $product) {
                // Delete any locally stored images referenced in `images` or `image`
                $allImages = array_filter(array_merge($product->images ?? [], [$product->image]));
                foreach ($allImages as $img) {
                    if ($img && !str_starts_with($img, 'http')) {
                        Storage::disk('public')->delete($img);
                    }
                }
                $product->delete();
            }

            return response()->json([
                'success' => true,
                'message' => count($request->ids) . ' products deleted successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Bulk delete error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete products',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    public function bulkUpdateStatus(Request $request)
    {
        try {
            // Check if user is authenticated
            if (!auth()->check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Authentication required'
                ], 401);
            }

            $validator = Validator::make($request->all(), [
                'ids' => 'required|array',
                'ids.*' => 'integer|exists:products,id',
                'status' => 'required|in:active,inactive'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation errors',
                    'errors' => $validator->errors()
                ], 422);
            }

            Product::whereIn('id', $request->ids)->update([
                'is_active' => $request->status === 'active'
            ]);

            return response()->json([
                'success' => true,
                'message' => count($request->ids) . ' products status updated successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Bulk status update error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update products status',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    public function onSaleProducts(Request $request)
    {
        try {
            $products = Product::with('creator:id,name')
                ->where('is_on_sale', true)
                ->where('is_active', true)
                ->whereNotNull('discount_percentage')
                ->where(function ($query) {
                    $query->whereNull('discount_starts_at')
                          ->orWhere('discount_starts_at', '<=', now());
                })
                ->where(function ($query) {
                    $query->whereNull('discount_ends_at')
                          ->orWhere('discount_ends_at', '>=', now());
                })
                ->orderBy('discount_percentage', 'desc')
                ->paginate(20);

            return response()->json([
                'success' => true,
                'data' => $products
            ]);

        } catch (\Exception $e) {
            Log::error('On sale products error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch on sale products',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }
}