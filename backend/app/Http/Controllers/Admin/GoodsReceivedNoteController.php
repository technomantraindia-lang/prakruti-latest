<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceivedItem;
use App\Models\GoodsReceivedNote;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Vendor;
use App\Services\ProcurementService;
use App\Services\InwardStockImportService;
use App\Support\ExportPeriod;
use App\Support\XlsxExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GoodsReceivedNoteController extends Controller
{
    protected ProcurementService $procurementService;
    protected InwardStockImportService $importService;

    public function __construct(ProcurementService $procurementService, InwardStockImportService $importService)
    {
        $this->procurementService = $procurementService;
        $this->importService = $importService;
    }

    public function index(Request $request)
    {
        $query = GoodsReceivedNote::with(['vendor', 'receiver', 'items.product', 'purchaseBill']);

        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->vendor_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('grn_number', 'like', "%{$search}%")
                  ->orWhere('vendor_invoice_no', 'like', "%{$search}%")
                  ->orWhereHas('vendor', function ($vq) use ($search) {
                      $vq->where('name', 'like', "%{$search}%")
                         ->orWhere('company_name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('received_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('received_date', '<=', $request->date_to);
        }

        $grns = $query->latest('received_date')->latest('id')->paginate(15)->withQueryString();
        $vendors = Vendor::where('is_active', true)->orderBy('name')->get();
        $products = Product::orderBy('name')->get(['id', 'name', 'sku']);

        return view('admin.inward.index', compact('grns', 'vendors', 'products'));
    }

    public function export(Request $request)
    {
        $resolved = ExportPeriod::resolve($request, 'monthly');
        $productIds = collect((array) $request->input('product_ids', []))
            ->push($request->input('product_id'))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $query = GoodsReceivedItem::with(['grn.vendor', 'grn.receiver', 'product', 'variation'])
            ->whereHas('grn', function ($gq) use ($request, $resolved) {
                if ($resolved['from'] && $resolved['to']) {
                    $gq->whereDate('received_date', '>=', $resolved['from']->toDateString())
                        ->whereDate('received_date', '<=', $resolved['to']->toDateString());
                }
                if ($request->filled('vendor_id')) {
                    $gq->where('vendor_id', $request->vendor_id);
                }
                if ($request->filled('search')) {
                    $search = trim((string) $request->search);
                    $gq->where(function ($sq) use ($search) {
                        $sq->where('grn_number', 'like', "%{$search}%")
                            ->orWhere('vendor_invoice_no', 'like', "%{$search}%")
                            ->orWhereHas('vendor', function ($vq) use ($search) {
                                $vq->where('name', 'like', "%{$search}%")
                                    ->orWhere('company_name', 'like', "%{$search}%");
                            });
                    });
                }
            });

        if (! empty($productIds)) {
            $query->whereIn('product_id', $productIds);
        }

        $items = $query->get()
            ->sortByDesc(fn (GoodsReceivedItem $item) => ($item->grn?->received_date?->format('Ymd') ?? '00000000')
                . str_pad((string) $item->grn_id, 8, '0', STR_PAD_LEFT)
                . str_pad((string) $item->id, 8, '0', STR_PAD_LEFT))
            ->values();

        $headers = [
            'GRN Number',
            'Received Date',
            'Vendor Name',
            'Vendor GSTIN',
            'Vendor Invoice No',
            'Invoice Date',
            'Payment Status',
            'Received By',
            'Product Name',
            'Product SKU',
            'Packaging / Size',
            'Batch Number',
            'Mfg Date',
            'Expiry Date',
            'Received Qty',
            'Accepted Qty',
            'Rejected Qty',
            'Purchase Rate (Rs)',
            'Taxable Value (Rs)',
            'GST Rate (%)',
            'GST Amount (Rs)',
            'Allocated Landed Charge (Rs)',
            'Effective Unit Cost (Rs)',
            'Line Total (Rs)',
            'GRN Freight & Landed Charges (Rs)',
            'GRN Total Landed Cost (Rs)',
            'Notes',
        ];

        $rows = [];
        foreach ($items as $item) {
            $grn = $item->grn;
            $taxable = (float) $item->accepted_qty * (float) $item->unit_purchase_price;

            $rows[] = [
                'GRN Number' => $grn?->grn_number ?? '-',
                'Received Date' => $grn?->received_date?->format('Y-m-d') ?? '-',
                'Vendor Name' => $grn?->vendor?->display_name ?? '-',
                'Vendor GSTIN' => $grn?->vendor?->gstin ?? '-',
                'Vendor Invoice No' => $grn?->vendor_invoice_no ?? '-',
                'Invoice Date' => $grn?->invoice_date?->format('Y-m-d') ?? '-',
                'Payment Status' => ucfirst((string) ($grn?->payment_status ?? 'unpaid')),
                'Received By' => $grn?->receiver?->name ?? '-',
                'Product Name' => $item->product?->name ?? '-',
                'Product SKU' => $item->variation?->sku ?: ($item->product?->sku ?? '-'),
                'Packaging / Size' => $item->variation?->attr_val ?: 'Default',
                'Batch Number' => $item->batch_number ?: '-',
                'Mfg Date' => $item->mfg_date?->format('Y-m-d') ?? '-',
                'Expiry Date' => $item->expiry_date?->format('Y-m-d') ?? '-',
                'Received Qty' => (string) $item->received_qty,
                'Accepted Qty' => (string) $item->accepted_qty,
                'Rejected Qty' => (string) $item->rejected_qty,
                'Purchase Rate (Rs)' => number_format((float) $item->unit_purchase_price, 2, '.', ''),
                'Taxable Value (Rs)' => number_format($taxable, 2, '.', ''),
                'GST Rate (%)' => number_format((float) $item->tax_rate, 2, '.', ''),
                'GST Amount (Rs)' => number_format((float) $item->tax_amount, 2, '.', ''),
                'Allocated Landed Charge (Rs)' => number_format((float) $item->allocated_landed_cost, 2, '.', ''),
                'Effective Unit Cost (Rs)' => number_format((float) $item->effective_unit_cost, 2, '.', ''),
                'Line Total (Rs)' => number_format((float) $item->total_amount, 2, '.', ''),
                'GRN Freight & Landed Charges (Rs)' => number_format((float) ($grn?->total_landed_expenses ?? 0), 2, '.', ''),
                'GRN Total Landed Cost (Rs)' => number_format((float) ($grn?->total_landed_cost ?? 0), 2, '.', ''),
                'Notes' => (string) ($grn?->notes ?? ''),
            ];
        }

        if (count($productIds) === 1) {
            $product = Product::find($productIds[0]);
            $scopeSlug = $product ? Str::slug($product->name, '_') : 'product_' . $productIds[0];
        } elseif (count($productIds) > 1) {
            $scopeSlug = count($productIds) . '_selected_products';
        } else {
            $scopeSlug = 'all_products';
        }

        $fileName = "prakruti_inward_grn_{$resolved['slug']}_{$scopeSlug}.xlsx";

        return XlsxExporter::download('Inward Stock GRN', $headers, $rows, $fileName);
    }

    public function downloadImportTemplate()
    {
        $path = $this->importService->ensureTemplateExists();
        abort_unless(is_file($path), 404, 'Import template is not available.');

        return response()->download($path, 'prakruti-inward-stock-import-template.xlsx');
    }

    public function importStore(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:10240|extensions:xlsx,csv,txt',
            'default_vendor_id' => 'nullable|exists:vendors,id',
            'default_payment_status' => 'nullable|in:paid,unpaid',
        ]);

        try {
            $count = $this->importService->import(
                $request->file('file'),
                Auth::user(),
                [
                    'vendor_id' => $request->input('default_vendor_id'),
                    'payment_status' => $request->input('default_payment_status'),
                ]
            );

            return redirect()->route('admin.inward.index')
                ->with('success', "{$count} inward GRN group(s) imported successfully. Stock, MRP, batches and expiry dates are now reflected in Products.");
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->with('error', 'Excel import failed: ' . $e->getMessage());
        }
    }

    public function create(Request $request)
    {
        $vendors = Vendor::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('status', 'active')
            ->with(['variations' => fn ($query) => $query->where('status', 'active')->orderBy('id')])
            ->orderBy('name')
            ->get();
        $productOptions = $products->mapWithKeys(fn (Product $product) => [(string) $product->id => [
            'mrp' => (float) $product->price,
            'variations' => $product->variations->map(fn (ProductVariation $variation) => [
                'id' => $variation->id,
                'label' => $variation->attr_val,
                'sku' => $variation->sku,
                'weight' => $this->variationWeight($variation),
                'mrp' => (float) $variation->price,
            ])->values()->all(),
        ]])->all();
        $selectedVendorId = $request->vendor_id;

        return view('admin.inward.create', compact('vendors', 'products', 'productOptions', 'selectedVendorId'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'vendor_id' => 'required|exists:vendors,id',
            'vendor_invoice_no' => 'nullable|string|max:100',
            'invoice_date' => 'nullable|date',
            'received_date' => 'required|date',
            'inward_freight_charge' => 'nullable|numeric|min:0',
            'inward_handling_charge' => 'nullable|numeric|min:0',
            'marketing_charge' => 'nullable|numeric|min:0',
            'storage_charge' => 'nullable|numeric|min:0',
            'monogram_charge' => 'nullable|numeric|min:0',
            'local_charge' => 'nullable|numeric|min:0',
            'other_charge' => 'nullable|numeric|min:0',
            'extra_charges' => 'nullable|array',
            'extra_charges.*.label' => 'nullable|string|max:100',
            'extra_charges.*.amount' => 'nullable|numeric|min:0',
            'payment_status' => 'nullable|in:paid,unpaid',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.product_variation_id' => 'nullable|exists:product_variations,id',
            'items.*.mrp' => 'required|numeric|min:0',
            'items.*.received_qty' => 'required|integer|min:1',
            'items.*.accepted_qty' => 'required|integer|min:0',
            'items.*.rejected_qty' => 'nullable|integer|min:0',
            'items.*.batch_number' => 'required|string|max:100',
            'items.*.mfg_date' => 'nullable|date',
            'items.*.expiry_date' => 'nullable|date',
            'items.*.unit_purchase_price' => 'required|numeric|min:0',
            'items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'items.*.rejection_reason' => 'nullable|string|max:255',
        ], [], [
            'vendor_id' => 'Vendor / Supplier',
            'received_date' => 'Stock Received Date',
            'inward_freight_charge' => 'Inward Freight / Transport Charge',
            'inward_handling_charge' => 'Handling / Unloading Charge',
            'marketing_charge' => 'Marketing Charge',
            'storage_charge' => 'Storage Area Charge',
            'monogram_charge' => 'Monogram / Packaging Charge',
            'local_charge' => 'Local Charge',
            'other_charge' => 'Other Cost',
            'extra_charges.*.label' => 'Extra Charge Name',
            'extra_charges.*.amount' => 'Extra Charge Amount',
            'items.*.product_id' => 'Product',
            'items.*.mrp' => 'MRP',
            'items.*.received_qty' => 'Received Quantity',
            'items.*.accepted_qty' => 'Accepted Quantity',
            'items.*.batch_number' => 'Batch Number',
            'items.*.unit_purchase_price' => 'Purchase Rate',
        ]);

        foreach ($validated['extra_charges'] ?? [] as $cIdx => $extra) {
            $label = trim((string) ($extra['label'] ?? ''));
            $amount = (float) ($extra['amount'] ?? 0);
            if ($amount > 0 && $label === '') {
                throw ValidationException::withMessages([
                    "extra_charges.{$cIdx}.label" => 'Please enter a charge name for every extra cost amount greater than 0.',
                ]);
            }
        }

        foreach ($validated['items'] as $index => $item) {
            $product = Product::with('variations')->findOrFail($item['product_id']);
            $hasActivePackaging = $product->variations->where('status', 'active')->isNotEmpty();

            if ($hasActivePackaging && empty($item['product_variation_id'])) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_variation_id" => 'Select the packaging size received for this product.',
                ]);
            }

            if (! empty($item['product_variation_id']) && ! ProductVariation::whereKey($item['product_variation_id'])
                ->where('product_id', $product->id)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_variation_id" => 'The selected packaging does not belong to the selected product.',
                ]);
            }
        }

        if (empty($validated['vendor_invoice_no'])) {
            $validated['vendor_invoice_no'] = GoodsReceivedNote::generateVendorInvoiceNumber();
        }

        try {
            $grn = $this->procurementService->processGoodsReceivedNote($validated, Auth::user());

            return redirect()->route('admin.inward.show', $grn)
                ->with('success', "Stock Inward GRN #{$grn->grn_number} processed successfully! Physical inventory and batches have been updated.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Error processing inward stock: ' . $e->getMessage());
        }
    }

    public function show(GoodsReceivedNote $grn)
    {
        $grn->load([
            'vendor',
            'receiver',
            'items.product',
            'items.variation',
            'items.batch',
            'purchaseBill',
        ]);

        return view('admin.inward.show', compact('grn'));
    }

    public function edit(GoodsReceivedNote $grn)
    {
        $grn->load(['vendor', 'receiver', 'items.product', 'items.variation', 'items.batch', 'purchaseBill']);

        return view('admin.inward.edit', compact('grn'));
    }

    public function update(Request $request, GoodsReceivedNote $grn)
    {
        $validated = $request->validate([
            'vendor_invoice_no' => 'nullable|string|max:100',
            'invoice_date' => 'nullable|date',
            'received_date' => 'required|date',
            'payment_status' => 'required|in:paid,unpaid',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer',
            'items.*.batch_number' => 'required|string|max:100',
            'items.*.mfg_date' => 'nullable|date',
            'items.*.expiry_date' => 'nullable|date',
            'items.*.rejection_reason' => 'nullable|string|max:255',
        ]);

        $grn->load(['items.batch', 'purchaseBill']);
        $existingItems = $grn->items->keyBy('id');
        $submittedIds = collect($validated['items'])->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $existingIds = $existingItems->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($submittedIds !== $existingIds) {
            throw ValidationException::withMessages([
                'items' => 'All existing inward stock lines must be submitted. Quantities and packages remain locked after stock is inwarded.',
            ]);
        }

        DB::transaction(function () use ($validated, $grn, $existingItems) {
            $grn->update([
                'vendor_invoice_no' => $validated['vendor_invoice_no'] ?? null,
                'invoice_date' => $validated['invoice_date'] ?? null,
                'received_date' => $validated['received_date'],
                'payment_status' => $validated['payment_status'],
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['items'] as $row) {
                $item = $existingItems->get((int) $row['id']);
                $item->update([
                    'batch_number' => $row['batch_number'],
                    'mfg_date' => $row['mfg_date'] ?? null,
                    'expiry_date' => $row['expiry_date'] ?? null,
                    'rejection_reason' => $row['rejection_reason'] ?? null,
                ]);

                if ($item->batch) {
                    $item->batch->update([
                        'batch_number' => $row['batch_number'],
                        'mfg_date' => $row['mfg_date'] ?? null,
                        'expiry_date' => $row['expiry_date'] ?? null,
                    ]);
                }
            }

            if ($grn->purchaseBill) {
                $grn->purchaseBill->update([
                    'vendor_invoice_no' => $validated['vendor_invoice_no'] ?? null,
                    'invoice_date' => $validated['invoice_date'] ?? null,
                    'payment_status' => $validated['payment_status'],
                    'paid_amount' => $validated['payment_status'] === 'paid'
                        ? $grn->purchaseBill->total_amount
                        : 0,
                ]);
            }
        });

        return redirect()->route('admin.inward.show', $grn)
            ->with('success', "GRN #{$grn->grn_number} updated successfully. Stock quantities and package assignments were kept unchanged.");
    }

    public function print(GoodsReceivedNote $grn)
    {
        $grn->load([
            'vendor',
            'receiver',
            'items.product',
            'items.variation',
            'items.batch',
            'purchaseBill',
        ]);

        return view('admin.inward.print', compact('grn'));
    }

    public function updatePaymentStatus(Request $request, GoodsReceivedNote $grn)
    {
        $validated = $request->validate([
            'payment_status' => 'required|in:paid,unpaid',
        ]);

        $status = $validated['payment_status'];
        $grn->update(['payment_status' => $status]);

        if ($grn->purchaseBill) {
            $billTotal = (float) $grn->purchaseBill->total_amount;
            $grn->purchaseBill->update([
                'payment_status' => $status,
                'paid_amount' => $status === 'paid' ? $billTotal : 0.0,
            ]);
        }

        return back()->with('success', 'GRN #' . $grn->grn_number . ' payment status marked as ' . strtoupper($status) . ' successfully.');
    }

    public function getVendorProducts(Vendor $vendor)
    {
        $vendorProducts = $vendor->vendorProducts()->with('product')->get();
        return response()->json($vendorProducts);
    }

    private function variationWeight(ProductVariation $variation): ?string
    {
        if ($variation->net_qty !== null) {
            $quantity = rtrim(rtrim(number_format((float) $variation->net_qty, 3, '.', ''), '0'), '.');
            return trim($quantity . ' ' . ($variation->net_unit ?: 'g'));
        }

        return $variation->attr_val ?: null;
    }
}
