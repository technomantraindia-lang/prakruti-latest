<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShiprocketService
{
    private const TOKEN_CACHE_KEY = 'shiprocket_api_token';

    private function baseUrl(): string
    {
        return rtrim((string) config('services.shiprocket.base_url', 'https://apiv2.shiprocket.in/v1/external'), '/');
    }

    public function getToken(bool $forceRefresh = false): string
    {
        if (! $forceRefresh) {
            $cached = Cache::get(self::TOKEN_CACHE_KEY);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $email = (string) config('services.shiprocket.email');
        $password = (string) config('services.shiprocket.password');
        if ($email === '' || $password === '') {
            throw new RuntimeException('Shiprocket credentials are not configured in .env.');
        }

        $response = Http::timeout(15)
            ->acceptJson()
            ->post($this->baseUrl() . '/auth/login', [
                'email' => $email,
                'password' => $password,
            ]);

        if (! $response->successful() || empty($response->json('token'))) {
            throw new RuntimeException('Shiprocket login failed: ' . ($response->json('message') ?? $response->body()));
        }

        $token = (string) $response->json('token');
        Cache::put(self::TOKEN_CACHE_KEY, $token, now()->addDays(9));

        return $token;
    }

    private function request(string $method, string $path, array $payload = []): array
    {
        $token = $this->getToken();
        $response = Http::timeout(20)
            ->acceptJson()
            ->withToken($token)
            ->{$method}($this->baseUrl() . $path, $payload);

        if ($response->status() === 401) {
            $token = $this->getToken(true);
            $response = Http::timeout(20)
                ->acceptJson()
                ->withToken($token)
                ->{$method}($this->baseUrl() . $path, $payload);
        }

        $json = $response->json() ?? [];
        if (! $response->successful()) {
            $msg = $json['message'] ?? $response->body();
            throw new RuntimeException("Shiprocket API error ({$response->status()}): {$msg}");
        }

        return $json;
    }

    public function createOrder(Order $order): array
    {
        $order->loadMissing(['items.product', 'user']);
        $ship = $this->parseAddress($order->ship_addr ?: $order->bill_addr, $order);

        $orderItems = $order->items->map(function ($item) {
            return [
                'name' => (string) ($item->product_name ?? $item->product?->name ?? 'Product'),
                'sku' => (string) ($item->sku ?? $item->product?->sku ?? 'PRK-ITEM-' . $item->id),
                'units' => max(1, (int) ($item->qty ?? 1)),
                'selling_price' => round((float) ($item->price ?? 0), 2),
            ];
        })->values()->all();

        $totalWeight = max(0.5, round((float) $order->items->sum(fn ($i) => ((float) ($i->product?->weight ?: 0.5)) * max(1, (int) $i->qty)), 2));

        $payload = [
            'order_id' => $order->order_num,
            'order_date' => ($order->created_at ?? now())->format('Y-m-d H:i'),
            'pickup_location' => (string) config('services.shiprocket.pickup_location', 'Primary'),
            'billing_customer_name' => $ship['name'],
            'billing_last_name' => '',
            'billing_address' => $ship['address'],
            'billing_city' => $ship['city'],
            'billing_pincode' => $ship['pincode'],
            'billing_state' => $ship['state'],
            'billing_country' => 'India',
            'billing_email' => $ship['email'],
            'billing_phone' => $ship['phone'],
            'shipping_is_billing' => true,
            'order_items' => $orderItems,
            'payment_method' => strtolower((string) $order->payment_method) === 'cod' ? 'COD' : 'Prepaid',
            'sub_total' => round((float) $order->total, 2),
            'length' => 20,
            'breadth' => 15,
            'height' => 10,
            'weight' => $totalWeight,
        ];

        return $this->request('post', '/orders/create/adhoc', $payload);
    }

    public function assignAwb(int $shipmentId): array
    {
        return $this->request('post', '/courier/assign/awb', [
            'shipment_id' => $shipmentId,
        ]);
    }

    public function trackByAwb(string $awb): array
    {
        return $this->request('get', '/courier/track/awb/' . urlencode($awb));
    }

    public function checkServiceability(string $pickupPincode, string $deliveryPincode, float $weight = 0.5, bool $cod = false): array
    {
        return $this->request('get', '/courier/serviceability/', [
            'pickup_postcode' => $pickupPincode,
            'delivery_postcode' => $deliveryPincode,
            'weight' => $weight,
            'cod' => $cod ? 1 : 0,
        ]);
    }

    private function parseAddress($raw, Order $order): array
    {
        $addr = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);

        return [
            'name' => (string) ($addr['name'] ?? $order->user?->name ?? 'Customer'),
            'address' => (string) ($addr['address'] ?? $addr['address_line1'] ?? $addr['line1'] ?? (is_string($raw) ? $raw : 'Address')),
            'city' => (string) ($addr['city'] ?? 'Ahmedabad'),
            'state' => (string) ($addr['state'] ?? $order->customer_state ?? 'Gujarat'),
            'pincode' => (string) ($addr['pincode'] ?? $addr['postal_code'] ?? $addr['zip'] ?? '380001'),
            'email' => (string) ($addr['email'] ?? $order->user?->email ?? 'support@prakruticorp.org'),
            'phone' => preg_replace('/\D+/', '', (string) ($addr['phone'] ?? $order->user?->phone ?? '9999999999')) ?: '9999999999',
        ];
    }
}
