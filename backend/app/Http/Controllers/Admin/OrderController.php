<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Support\ExportPeriod;
use App\Support\XlsxExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $this->markMenuSeen('orders');

        $query = $this->buildFilteredQuery($request)->withCount('items')->latest();

        $orders = $query->paginate(15)->withQueryString();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'data' => \App\Http\Resources\OrderResource::collection($orders),
                'pagination' => [
                    'total' => $orders->total(),
                    'current_page' => $orders->currentPage(),
                ],
            ]);
        }

        return view('admin.orders.index', compact('orders'));
    }

    public function export(Request $request)
    {
        $resolved = ExportPeriod::resolve($request, 'monthly');

        $query = $this->buildFilteredQuery($request, includeRequestDates: false)
            ->with(['user', 'items.product', 'items.variation', 'payment', 'shippingMethod'])
            ->latest();

        if ($resolved['from'] && $resolved['to']) {
            $query->whereBetween('created_at', [$resolved['from'], $resolved['to']]);
        }

        $orders = $query->get();

        $headers = [
            'Order Number',
            'Order Date',
            'Order Type',
            'Order Status',
            'Payment Status',
            'Payment Method',
            'Transaction ID',
            'Customer Name',
            'Customer Email',
            'Customer Phone',
            'Billing Name',
            'Billing Phone',
            'Billing Address',
            'Shipping Name',
            'Shipping Phone',
            'Shipping Address',
            'Customer State',
            'Business Name',
            'Customer GSTIN',
            'Shipping Method / Courier',
            'Tracking Number',
            'Item Lines',
            'Total Units',
            'Items Details',
            'Subtotal (Rs)',
            'Discount (Rs)',
            'GST Amount (Rs)',
            'CGST (Rs)',
            'SGST (Rs)',
            'IGST (Rs)',
            'Shipping Charge (Rs)',
            'Grand Total (Rs)',
            'Invoice Number',
            'Admin Note',
        ];

        $parseAddress = function (?string $raw): array {
            $parts = array_values(array_filter(array_map('trim', explode(',', (string) $raw))));
            return [
                'name' => $parts[0] ?? '',
                'phone' => $parts[1] ?? '',
                'address' => count($parts) > 2 ? implode(', ', array_slice($parts, 2)) : (string) $raw,
            ];
        };

        $rows = [];
        foreach ($orders as $order) {
            $bill = $parseAddress($order->bill_addr);
            $ship = $parseAddress($order->ship_addr);

            $itemSummary = $order->items->map(function ($item) {
                $name = $item->product_name ?: ($item->product?->name ?? 'Product');
                $pack = $item->variation?->attr_val ? ' (' . $item->variation->attr_val . ')' : '';
                $lineTotal = number_format((float) $item->total, 2, '.', '');
                return "{$name}{$pack} x {$item->qty} [Rs {$lineTotal}]";
            })->implode(' | ');

            $rows[] = [
                'Order Number' => '#' . $order->order_num,
                'Order Date' => $order->created_at?->format('Y-m-d H:i') ?? '-',
                'Order Type' => ucfirst(str_replace('_', ' ', (string) ($order->order_type ?? 'standard'))),
                'Order Status' => ucfirst((string) $order->status),
                'Payment Status' => ucfirst((string) $order->pay_status),
                'Payment Method' => strtoupper(str_replace('_', ' ', (string) ($order->payment?->method ?: $order->payment_method ?: '-'))),
                'Transaction ID' => (string) ($order->payment?->txn_id ?: $order->txn_id ?: '-'),
                'Customer Name' => (string) ($order->user?->name ?: ($ship['name'] ?: 'Guest')),
                'Customer Email' => (string) ($order->user?->email ?? '-'),
                'Customer Phone' => (string) ($order->user?->phone ?: ($ship['phone'] ?: ($bill['phone'] ?: '-'))),
                'Billing Name' => $bill['name'] ?: ($order->user?->name ?? '-'),
                'Billing Phone' => $bill['phone'] ?: ($order->user?->phone ?? '-'),
                'Billing Address' => $bill['address'] ?: '-',
                'Shipping Name' => $ship['name'] ?: ($order->user?->name ?? '-'),
                'Shipping Phone' => $ship['phone'] ?: ($order->user?->phone ?? '-'),
                'Shipping Address' => $ship['address'] ?: '-',
                'Customer State' => (string) ($order->customer_state ?? '-'),
                'Business Name' => (string) ($order->business_name ?? '-'),
                'Customer GSTIN' => (string) ($order->customer_gstin ?? '-'),
                'Shipping Method / Courier' => (string) ($order->shippingMethod?->name ?: ($order->courier ?: '-')),
                'Tracking Number' => (string) ($order->tracking_num ?? '-'),
                'Item Lines' => (string) $order->items->count(),
                'Total Units' => (string) $order->items->sum('qty'),
                'Items Details' => $itemSummary ?: '-',
                'Subtotal (Rs)' => number_format((float) $order->subtotal, 2, '.', ''),
                'Discount (Rs)' => number_format((float) $order->discount, 2, '.', ''),
                'GST Amount (Rs)' => number_format((float) $order->gst_amt, 2, '.', ''),
                'CGST (Rs)' => number_format((float) ($order->cgst_amt ?? 0), 2, '.', ''),
                'SGST (Rs)' => number_format((float) ($order->sgst_amt ?? 0), 2, '.', ''),
                'IGST (Rs)' => number_format((float) ($order->igst_amt ?? 0), 2, '.', ''),
                'Shipping Charge (Rs)' => number_format((float) $order->ship_charge, 2, '.', ''),
                'Grand Total (Rs)' => number_format((float) $order->total, 2, '.', ''),
                'Invoice Number' => (string) ($order->invoice_number ?? '-'),
                'Admin Note' => (string) ($order->admin_note ?? ''),
            ];
        }

        $fileName = "prakruti_orders_export_{$resolved['slug']}.xlsx";

        return XlsxExporter::download('Orders Report', $headers, $rows, $fileName);
    }

    private function buildFilteredQuery(Request $request, bool $includeRequestDates = true)
    {
        $query = Order::with(['user', 'items.product', 'payment']);

        // 1. Order Number / Tracking / Search
        if ($request->filled('order_num')) {
            $query->where('order_num', 'like', '%' . trim($request->order_num) . '%');
        }
        if ($request->filled('tracking_num')) {
            $query->where('tracking_num', 'like', '%' . trim($request->tracking_num) . '%');
        }
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('order_num', 'like', "%{$search}%")
                    ->orWhere('tracking_num', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        // 2. Customer Name / Email / Phone
        if ($request->filled('customer_name') || $request->filled('email') || $request->filled('phone')) {
            $query->whereHas('user', function ($uq) use ($request) {
                if ($request->filled('customer_name')) {
                    $uq->where('name', 'like', '%' . trim($request->customer_name) . '%');
                }
                if ($request->filled('email')) {
                    $uq->where('email', 'like', '%' . trim($request->email) . '%');
                }
                if ($request->filled('phone')) {
                    $uq->where('phone', 'like', '%' . trim($request->phone) . '%');
                }
            });
        }

        // 3. Status & Payment Filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('pay_status')) {
            $query->where('pay_status', $request->pay_status);
        }
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }
        if ($request->filled('courier')) {
            $query->where('courier', 'like', '%' . trim($request->courier) . '%');
        }

        // 4. Date Range Filters (used by paginated index)
        if ($includeRequestDates) {
            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }
        }

        // 5. Amount Range Filters
        if ($request->filled('min_amount')) {
            $query->where('total', '>=', (float) $request->min_amount);
        }
        if ($request->filled('max_amount')) {
            $query->where('total', '<=', (float) $request->max_amount);
        }

        // 6. Product / SKU Filters
        if ($request->filled('product') || $request->filled('sku')) {
            $query->whereHas('items', function ($iq) use ($request) {
                if ($request->filled('product')) {
                    $iq->where('product_name', 'like', '%' . trim($request->product) . '%')
                       ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', '%' . trim($request->product) . '%'));
                }
                if ($request->filled('sku')) {
                    $iq->where('sku', 'like', '%' . trim($request->sku) . '%')
                       ->orWhereHas('product', fn ($pq) => $pq->where('sku', 'like', '%' . trim($request->sku) . '%'));
                }
            });
        }

        return $query;
    }

    public function show(Order $order)
    {
        $this->markMenuSeen('orders');

        $order->load([
            'user',
            'items.product.images',
            'items.product.variations',
            'items.variation',
            'payment',
            'statusHistory' => fn ($q) => $q->latest(),
            'shippingMethod',
        ]);

        return view('admin.orders.show', compact('order'));
    }


    public function update(Request $request, Order $order, \App\Services\OrderService $orderService)
    {
        $data = $request->validate([
            'status' => 'required|in:pending,processing,packed,shipped,delivered,cancelled,failed,refunded',
            'pay_status' => 'required|in:pending,paid,failed,refunded',
            'tracking_num' => 'nullable|string|max:255',
            'courier' => 'nullable|string|max:255',
            'admin_note' => 'nullable|string',
            'status_note' => 'nullable|string|max:500',
            'override_reason' => 'nullable|string|max:500',
        ]);

        $order->update($request->only(['pay_status', 'tracking_num', 'courier', 'admin_note']));

        $this->applyAdminStatusUpdate(
            $order,
            $orderService,
            $data['status'],
            $data['status_note'] ?? null
        );

        return redirect()->route('admin.orders.show', $order)->with('success', 'Order updated successfully.');
    }

    public function verifyPaymentManually(Request $request, Order $order, \App\Services\OrderService $orderService)
    {
        $request->validate([
            'reason' => 'required|string|min:5|max:500',
            'txn_id' => 'nullable|string|max:255',
        ]);

        $orderService->markPaymentVerifiedManually(
            $order,
            $request->input('reason'),
            $request->input('txn_id')
        );

        return redirect()->back()->with('success', 'Payment marked as verified manually.');
    }

    public function bulkAction(Request $request, \App\Services\OrderService $orderService)
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'exists:orders,id',
            'action' => 'required|string|in:change_status,export',
            'target_status' => 'required_if:action,change_status|string|in:processing,packed,shipped,delivered,cancelled,failed,refunded',
        ]);

        $orderIds = $request->order_ids;
        $action = $request->action;
        $targetStatus = $request->target_status;

        $updatedCount = 0;
        $skipped = [];

        foreach ($orderIds as $id) {
            $order = Order::find($id);
            if (! $order) {
                $skipped[] = ['id' => $id, 'reason' => 'Order not found'];
                continue;
            }

            if ($action === 'change_status') {
                try {
                    $orderService->updateOrderStatus($order, $targetStatus, 'Bulk status update', false, null, 'bulk_update_order_status');
                    $updatedCount++;
                } catch (\InvalidArgumentException $e) {
                    $skipped[] = [
                        'id' => $order->id,
                        'order_num' => $order->order_num,
                        'reason' => $e->getMessage(),
                    ];
                }
            }
        }

        $message = "{$updatedCount} orders updated successfully.";
        if (count($skipped) > 0) {
            $message .= " " . count($skipped) . " orders skipped due to invalid state transitions.";
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'updated_count' => $updatedCount,
                'skipped_count' => count($skipped),
                'skipped' => $skipped,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function applyAdminStatusUpdate(
        Order $order,
        \App\Services\OrderService $orderService,
        string $targetStatus,
        ?string $note = null
    ): void {
        if ($order->status === $targetStatus) {
            return;
        }

        if ($orderService->canTransition($order->status, $targetStatus)) {
            $orderService->updateOrderStatus($order, $targetStatus, $note);
            return;
        }

        $steps = Order::statusSteps();
        $currentIndex = array_search($order->status, $steps, true);
        $targetIndex = array_search($targetStatus, $steps, true);

        if ($currentIndex !== false && $targetIndex !== false && $targetIndex > $currentIndex) {
            foreach (array_slice($steps, $currentIndex + 1, $targetIndex - $currentIndex) as $step) {
                $orderService->updateOrderStatus(
                    $order->fresh(),
                    $step,
                    $step === $targetStatus ? $note : 'Auto-updated by admin manage order flow'
                );
            }

            return;
        }

        $orderService->updateOrderStatus(
            $order->fresh(),
            $targetStatus,
            $note,
            true,
            'Admin manage order status update'
        );
    }

    public function invoice(Order $order, \App\Services\InvoiceService $invoiceService)
    {
        if ($order->pay_status !== 'paid') {
            return redirect()->route('admin.orders.show', $order)
                ->with('error', 'Tax invoice cannot be generated until payment has been received.');
        }

        $data = $invoiceService->prepareInvoiceData($order);
        return view('invoices.gst_tax_invoice', $data);
    }

    public function downloadInvoice(Order $order, \App\Services\InvoiceService $invoiceService)
    {
        if ($order->pay_status !== 'paid') {
            return redirect()->route('admin.orders.show', $order)
                ->with('error', 'Tax invoice cannot be generated until payment has been received.');
        }

        return $invoiceService->downloadPdf($order);
    }

    public function pushToShiprocket(Order $order, \App\Services\ShiprocketService $shiprocket)
    {
        try {
            $res = $shiprocket->createOrder($order);
            $shipmentId = $res['shipment_id'] ?? null;
            $awb = $res['awb_code'] ?? null;
            $courier = $res['courier_name'] ?? 'Shiprocket';

            if (empty($shipmentId) && empty($awb)) {
                return back()->with('error', 'Shiprocket error: ' . ($res['message'] ?? 'Could not create shipment.'));
            }

            if ($shipmentId && empty($awb)) {
                try {
                    $awbRes = $shiprocket->assignAwb((int) $shipmentId);
                    $awb = $awbRes['response']['data']['awb_code'] ?? $awb;
                    $courier = $awbRes['response']['data']['courier_name'] ?? $courier;
                } catch (\Throwable $e) {
                    // Order created in Shiprocket; AWB can be assigned from Shiprocket panel if wallet/courier needs selection
                }
            }

            $order->update([
                'courier' => $courier,
                'tracking_num' => $awb ?: ($shipmentId ? 'SR-' . $shipmentId : $order->tracking_num),
            ]);

            $msg = $awb
                ? "Order pushed to Shiprocket! AWB: {$awb} ({$courier})."
                : "Order created in Shiprocket (Shipment #{$shipmentId}).";

            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            return back()->with('error', 'Shiprocket error: ' . $e->getMessage());
        }
    }

    public function trackShiprocket(Order $order, \App\Services\ShiprocketService $shiprocket)
    {
        if (empty($order->tracking_num) || str_starts_with($order->tracking_num, 'SR-')) {
            return back()->with('error', 'No AWB tracking number assigned yet for this order.');
        }

        try {
            $res = $shiprocket->trackByAwb($order->tracking_num);
            $status = $res['tracking_data']['shipment_track'][0]['current_status']
                ?? $res['tracking_data']['track_status']
                ?? 'Tracking fetched';

            return back()->with('success', "Shiprocket status for {$order->tracking_num}: {$status}");
        } catch (\Throwable $e) {
            return back()->with('error', 'Shiprocket tracking failed: ' . $e->getMessage());
        }
    }

    private function markMenuSeen(string $section): void
    {
        if (auth()->check()) {
            Cache::forever('admin_menu_seen_' . $section . '_' . auth()->id(), now()->toDateTimeString());
        }
    }
}
