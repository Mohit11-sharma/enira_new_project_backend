<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function index(): JsonResponse
    {
        try {
            $cart = $this->getOrCreateCart();
            $cart->items()->whereDoesntHave('product')->delete();
            $cart->load(['items.product']);

            return response()->json([
                'success' => true,
                'data' => [
                    'cart' => $cart,
                    'total_amount' => $cart->total_amount,
                    'total_items' => $cart->total_items,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve cart',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function addItem(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'product_id' => 'required|exists:products,id',
                'quantity' => 'required|integer|min:1',
            ]);

            $product = Product::findOrFail($validated['product_id']);
            
            // Check stock availability
            if ($product->stock < $validated['quantity']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Insufficient stock available',
                    'available_stock' => $product->stock
                ], 400);
            }

            $cart = $this->getOrCreateCart();
            $cartItem = $cart->addItem($product, $validated['quantity']);

            return response()->json([
                'success' => true,
                'message' => 'Item added to cart successfully',
                'data' => [
                    'cart_item' => $cartItem->load('product'),
                    'cart_total' => $cart->total_amount,
                    'cart_items_count' => $cart->total_items,
                ]
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add item to cart',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function updateItem(Request $request, CartItem $cartItem): JsonResponse
    {
        try {
            // Ensure the cart item belongs to the authenticated user
            if ($cartItem->cart->user_id !== auth()->id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to cart item'
                ], 403);
            }

            $validated = $request->validate([
                'quantity' => 'required|integer|min:0',
            ]);

            if ($validated['quantity'] == 0) {
                $cartItem->delete();
                $message = 'Item removed from cart';
            } else {
                if (! $cartItem->product) {
                    $cartItem->delete();

                    return response()->json([
                        'success' => false,
                        'message' => 'This product is no longer available'
                    ], 410);
                }

                // Check stock availability
                if ($cartItem->product->stock < $validated['quantity']) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Insufficient stock available',
                        'available_stock' => $cartItem->product->stock
                    ], 400);
                }

                $cartItem->update([
                    'quantity' => $validated['quantity'],
                    'total_price' => $cartItem->price * $validated['quantity'], // <-- add this line
                ]);
                $message = 'Cart item updated successfully';
            }

            $cart = $cartItem->cart;

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'cart_total' => $cart->total_amount,
                    'cart_items_count' => $cart->total_items,
                ]
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update cart item',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function removeItem(CartItem $cartItem): JsonResponse
    {
        try {
            // Ensure the cart item belongs to the authenticated user
            if ($cartItem->cart->user_id !== auth()->id()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to cart item'
                ], 403);
            }

            $cart = $cartItem->cart;
            $cartItem->delete();

            return response()->json([
                'success' => true,
                'message' => 'Item removed from cart successfully',
                'data' => [
                    'cart_total' => $cart->total_amount,
                    'cart_items_count' => $cart->total_items,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to remove item from cart',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function clearCart(): JsonResponse
    {
        try {
            $cart = $this->getOrCreateCart();
            $cart->clear();

            return response()->json([
                'success' => true,
                'message' => 'Cart cleared successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to clear cart',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getItemCount(): JsonResponse
    {
        try {
            $cart = $this->getOrCreateCart();

            return response()->json([
                'success' => true,
                'data' => [
                    'items_count' => $cart->total_items
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get cart item count',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getCartTotal(): JsonResponse
    {
        try {
            $cart = $this->getOrCreateCart();

            return response()->json([
                'success' => true,
                'data' => [
                    'total_amount' => $cart->total_amount,
                    'items_count' => $cart->total_items
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get cart total',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    private function getOrCreateCart(): Cart
    {
        return Cart::firstOrCreate(
            ['user_id' => auth()->id()]
        );
    }
}
