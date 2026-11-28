<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Services\BillDiscountService;
use App\Services\GstService;
use App\Services\ShippingChargeService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CartApiController extends Controller
{
    private function getOrCreateCart(Request $request)
    {
        $user = $request->user() ?: auth()->user();
        $sessionId = $request->header('X-Session-ID') ?: $request->cookie('cart_session');

        if ($user) {
            $cart = Cart::firstOrCreate(
                ['user_id' => $user->id],
                ['session_id' => $sessionId]
            );

            if ($sessionId) {
                $guestCart = Cart::where('session_id', $sessionId)
                    ->where(function ($query) {
                        $query->whereNull('user_id')->orWhere('user_id', 0);
                    })
                    ->where('id', '!=', $cart->id)
                    ->first();

                if ($guestCart) {
                    foreach ($guestCart->items as $item) {
                        $item->loadMissing(['product', 'variation']);
                        $stockItem = $item->variation ?: $item->product;
                        $availableStock = $stockItem ? (int) $stockItem->available_stock : 0;
                        $existing = CartItem::where('cart_id', $cart->id)
                            ->where('product_id', $item->product_id)
                            ->where('var_id', $item->var_id)
                            ->first();

                        if ($availableStock <= 0) {
                            $item->delete();
                            continue;
                        }

                        if ($existing) {
                            $existing->update(['qty' => min($availableStock, $existing->qty + $item->qty)]);
                            $item->delete();
                        } else {
                            $item->update(['qty' => min($availableStock, (int) $item->qty)]);
                            $item->update(['cart_id' => $cart->id]);
                        }
                    }
                    $guestCart->delete();
                }
            }

            return $cart;
        }

        if (! $sessionId) {
            $sessionId = (string) Str::uuid();
        }

        return Cart::firstOrCreate(
            ['session_id' => $sessionId],
            ['user_id' => null]
        );
    }

    /**
     * Authoritative single source of truth for effective unit price calculation.
     * Respects verified sale discounts only when sale_price > 0 and strictly less than regular price.
     */
    public static function resolveEffectivePrice(?float $salePrice, ?float $regularPrice): float
    {
        return \App\Support\PriceRules::effective($salePrice, $regularPrice);
    }

    private function unitPrice($item): float
    {
        if ($item->product || $item->variation) {
            return \App\Support\PriceRules::forItem($item->product, $item->variation);
        }

        return self::resolveEffectivePrice($item->sale_price ?? null, $item->price ?? null);
    }

    private function serializeCart(Cart $cart): array
    {
        $cart->load(['items.product.category', 'items.product.subCategory', 'items.product.subSubCategory', 'items.product.variations', 'items.variation']);

        $offerService = app(\App\Services\ProductOfferService::class);

        $items = $cart->items->map(function ($item) use ($offerService) {
            $product = $item->product;
            $displayVariation = $item->variation ?: $product?->variations?->where('status', 'active')->first();
            $regularUnitPrice = (float) ($displayVariation?->price ?: $product?->price ?: $item->price ?: 0);
            $price = $this->unitPrice($item);
            $gstPct = $product ? app(GstService::class)->productGstPercentage($product) : 0;
            $packageLabel = $displayVariation?->attr_val
                ?: ($displayVariation?->weight ? rtrim(rtrim(number_format((float) $displayVariation->weight, 2, '.', ''), '0'), '.') . ' kg' : null);

            $activeOffer = $offerService->getOfferForProduct($item->product_id);
            $usesRegularBase = $activeOffer && in_array($activeOffer['offer_type'], ['percentage', 'flat'], true) && $regularUnitPrice > 0;
            $offerBasePrice = $usesRegularBase ? $regularUnitPrice : $price;
            $offerResult = $offerService->applyToItem($item->product_id, $offerBasePrice, (int) $item->qty);
            $effectivePrice = $offerResult['effective_unit_price'];
            $lineTotal = round($effectivePrice * $item->qty, 2);

            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'var_id' => $item->var_id ?: $displayVariation?->id,
                'package' => $packageLabel,
                'weight' => $packageLabel ?: ($product?->weight ? rtrim(rtrim(number_format((float) $product->weight, 2, '.', ''), '0'), '.') . ' kg' : null),
                'name' => $product ? $product->name : 'Product',
                'product_name' => $product ? $product->name : 'Product',
                'image' => $product?->image_url,
                'price' => $effectivePrice,
                'original_price' => $offerBasePrice,
                'has_product_offer' => $offerResult['has_offer'],
                'item_discount' => $offerResult['total_discount'],
                'free_qty' => $offerResult['free_qty'],
                'offer_badge' => $offerResult['badge'] ?? null,
                'offer_label' => $offerResult['offer_label'] ?? null,
                'qty' => (int) $item->qty,
                'quantity' => (int) $item->qty,
                'line_total' => $lineTotal,
                'gst_pct' => $gstPct,
                'stock_qty' => $displayVariation ? (int) $displayVariation->available_stock : ($product ? (int) $product->available_stock : 0),
            ];
        })->values();

        $subtotal = round($items->sum('line_total'), 2);
        $productOfferSavings = round($items->sum('item_discount'), 2);
        $discountRule = app(BillDiscountService::class)->calculate($subtotal);
        $discount = round((float) $discountRule['discount'], 2);
        $taxableSubtotal = max(0, $subtotal - $discount);
        $gstAmt = app(GstService::class)->calculateTotal($items->all(), $subtotal, $discount);
        $shipping = app(ShippingChargeService::class)->calculate($subtotal);
        $shipCharge = $shipping['charge'];
        $totalSavings = round($discount + $productOfferSavings, 2);

        return [
            'id' => $cart->id,
            'session_id' => $cart->session_id,
            'items' => $items,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'discount_rule' => $discountRule,
            'product_offer_savings' => $productOfferSavings,
            'total_savings' => $totalSavings,
            'taxable_subtotal' => round($taxableSubtotal, 2),
            'gst_amt' => $gstAmt,
            'ship_charge' => $shipCharge,
            'shipping_rule' => $shipping,
            'free_shipping_min_amount' => $shipping['free_shipping_min_amount'],
            'free_shipping_remaining' => $shipping['free_shipping_remaining'],
            'free_shipping_unlocked' => $shipping['free_shipping_unlocked'],
            'total' => round($taxableSubtotal + $gstAmt + $shipCharge, 2),
        ];
    }

    public function index(Request $request)
    {
        $cart = $this->getOrCreateCart($request);

        return response()->json([
            'success' => true,
            'data' => $this->serializeCart($cart),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'var_id' => 'nullable|exists:product_variations,id',
            'qty' => 'required|integer|min:1',
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $variation = null;
        if (! empty($validated['var_id'])) {
            $variation = ProductVariation::where('id', $validated['var_id'])
                ->where('product_id', $product->id)
                ->first();

            if (! $variation || $variation->status !== 'active') {
                return response()->json([
                    'success' => false,
                    'message' => 'Selected package is not available for this product.',
                ], 422);
            }
        } else {
            $activeVariations = $product->variations()
                ->where('status', 'active')
                ->orderBy('id')
                ->get();

            if ($activeVariations->count() > 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select a package size before adding this product.',
                ], 422);
            }

            $variation = $activeVariations->first();
        }

        $stockQty = $variation ? (int) $variation->available_stock : (int) $product->available_stock;
        if ($stockQty <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'This product is currently out of stock.',
            ], 422);
        }
        if ($stockQty < $validated['qty']) {
            return response()->json([
                'success' => false,
                'message' => "Insufficient stock. Only {$stockQty} items available.",
            ], 422);
        }

        $cart = $this->getOrCreateCart($request);
        $unitPrice = \App\Support\PriceRules::forItem($product, $variation);

        $cartItem = CartItem::where('cart_id', $cart->id)
            ->where('product_id', $product->id)
            ->where('var_id', $variation?->id)
            ->first();

        if ($cartItem) {
            $newQty = $cartItem->qty + $validated['qty'];
            if ($stockQty < $newQty) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot add more. Stock limit of {$stockQty} reached.",
                ], 422);
            }
            $cartItem->update(['qty' => $newQty]);
        } else {
            CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'var_id' => $variation?->id,
                'qty' => $validated['qty'],
                'price' => $unitPrice,
                'sale_price' => $variation?->sale_price ?? $product->sale_price,
            ]);
        }

        return $this->index($request);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'qty' => 'required|integer|min:1',
        ]);

        $cart = $this->getOrCreateCart($request);
        $cartItem = CartItem::where('cart_id', $cart->id)->findOrFail($id);
        $product = $cartItem->product;
        $variation = $cartItem->variation;
        $stockQty = $variation ? (int) $variation->available_stock : ($product ? (int) $product->available_stock : 0);

        if (($product || $variation) && $stockQty < $validated['qty']) {
            return response()->json([
                'success' => false,
                'message' => "Requested quantity exceeds available stock ({$stockQty}).",
            ], 422);
        }

        $cartItem->update(['qty' => $validated['qty']]);

        return $this->index($request);
    }

    public function destroy(Request $request, $id)
    {
        $cart = $this->getOrCreateCart($request);
        $cartItem = CartItem::where('cart_id', $cart->id)->find($id);
        if ($cartItem) {
            $cartItem->delete();
        }

        return $this->index($request);
    }

    public function clear(Request $request)
    {
        $cart = $this->getOrCreateCart($request);
        CartItem::where('cart_id', $cart->id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Cart cleared.',
            'data' => ['items' => [], 'subtotal' => 0, 'session_id' => $cart->session_id],
        ]);
    }
}
