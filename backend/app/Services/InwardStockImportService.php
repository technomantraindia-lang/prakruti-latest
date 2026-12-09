<?php

namespace App\Services;

use App\Models\Category;
use App\Models\GoodsReceivedNote;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductVariation;
use App\Models\User;
use App\Models\Vendor;
use App\Support\PackSize;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class InwardStockImportService
{
    public const TEMPLATE_HEADERS = [
        'Product Name',
        'Category',
        'Vendor Name',
        'HSN Code',
        'Packaging Size',
        'SKU',
        'Quantity [Packets]',
        'Cost Price',
        'CP_GST %',
        'CP_GST Amount',
        'Total Cost Price',
        'Sales Price',
        'SP_GST%',
        'SP_GST Amount',
        'Total Sales Price',
        'Shelf Life',
        'Packaging Type',
    ];

    public function __construct(
        private ProcurementService $procurementService,
        private ?ProductNutritionService $nutritionService = null,
    ) {
        $this->nutritionService ??= app(ProductNutritionService::class);
    }

    /**
     * Read the first worksheet using the CSV/XLSX parser.
     */
    public function readSpreadsheetRows(UploadedFile $file): array
    {
        return $this->readRows($file);
    }

    public function import(UploadedFile $file, ?User $user = null): int
    {
        $rows = $this->readRows($file);
        $groups = [];
        $errors = [];

        $currentGroup = null;
        $lastVendor = null;
        $groupSeq = 0;

        foreach ($rows as $row) {
            $data = $row['data'];

            // Skip example rows
            $grnGroupCol = trim((string) ($data['grn_group'] ?? ''));
            if (str_starts_with(strtoupper($grnGroupCol), 'EXAMPLE')) {
                continue;
            }

            $vendorVal = trim((string) ($data['vendor_name'] ?? $data['vendor'] ?? $data['supplier'] ?? $data['vendor_id'] ?? ''));
            $invoiceVal = trim((string) ($data['vendor_invoice_no'] ?? $data['vendor_invoice_bill_no'] ?? $data['invoice_no'] ?? $data['bill_no'] ?? ''));
            $productVal = trim((string) ($data['product_name'] ?? $data['product'] ?? $data['product_sku'] ?? $data['item'] ?? ''));
            $skuVal = trim((string) ($data['sku'] ?? $data['variation_sku'] ?? $data['package_sku'] ?? ''));

            // Ignore blank empty rows
            if ($productVal === '' && $skuVal === '' && $vendorVal === '' && $invoiceVal === '') {
                continue;
            }

            // Grouping logic:
            if ($grnGroupCol !== '') {
                $groupKey = 'grp_' . $grnGroupCol;
            } elseif ($invoiceVal !== '') {
                $groupKey = 'inv_' . ($vendorVal !== '' ? $vendorVal . '_' : '') . $invoiceVal;
            } else {
                if ($vendorVal !== '' && $vendorVal !== $lastVendor) {
                    $groupSeq++;
                    $groupKey = 'auto_' . $groupSeq;
                } elseif ($currentGroup !== null) {
                    $groupKey = $currentGroup;
                } else {
                    $groupSeq++;
                    $groupKey = 'auto_' . $groupSeq;
                }
            }

            $currentGroup = $groupKey;
            if ($vendorVal !== '') {
                $lastVendor = $vendorVal;
            }

            $groups[$groupKey][] = $row;
        }

        if (empty($groups)) {
            throw ValidationException::withMessages([
                'file' => 'No inward stock rows found. Please fill in the product and vendor details in the template.',
            ]);
        }

        // Pre-validate rows before mutating database records
        foreach ($groups as $groupRows) {
            $vendorVal = '';
            foreach ($groupRows as $gr) {
                $v = trim((string) ($gr['data']['vendor_name'] ?? $gr['data']['vendor'] ?? $gr['data']['supplier'] ?? $gr['data']['vendor_id'] ?? ''));
                if ($v !== '') {
                    $vendorVal = $v;
                    break;
                }
            }
            if ($vendorVal === '') {
                $firstLine = $groupRows[0]['line'];
                $errors[] = "Row {$firstLine}: Vendor Name is required.";
            }

            foreach ($groupRows as $row) {
                $data = $row['data'];
                $line = $row['line'];

                $productVal = trim((string) ($data['product_name'] ?? $data['product'] ?? $data['product_sku'] ?? $data['item'] ?? ''));
                $skuVal = trim((string) ($data['sku'] ?? $data['variation_sku'] ?? $data['package_sku'] ?? ''));
                if ($productVal === '' && $skuVal === '') {
                    $errors[] = "Row {$line}: Product Name or SKU is required.";
                    continue;
                }

                $qtyRaw = $data['quantity_packets'] ?? $data['received_qty'] ?? $data['recv_qty'] ?? $data['quantity'] ?? $data['qty'] ?? null;
                $receivedQty = $this->integer($qtyRaw);
                $acceptedQtyRaw = $data['accepted_qty'] ?? $data['accept_qty'] ?? null;
                $acceptedQty = ($acceptedQtyRaw !== null && $acceptedQtyRaw !== '') ? $this->integer($acceptedQtyRaw) : $receivedQty;

                if ($receivedQty < 1 || $acceptedQty < 0 || $acceptedQty > $receivedQty) {
                    $errors[] = "Row {$line}: Quantity [Packets] must be at least 1 (Accepted Qty {$acceptedQty} / Received Qty {$receivedQty}).";
                }

                $costRaw = $data['cost_price'] ?? $data['purchase_rate'] ?? $data['unit_purchase_price'] ?? $data['purchase_price'] ?? $data['rate'] ?? null;
                $costPrice = $this->parseNumber($costRaw);
                if ($costPrice === null || $costPrice < 0) {
                    $errors[] = "Row {$line}: Cost Price must be a valid non-negative number.";
                }
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages(['file' => implode(' ', $errors)]);
        }

        $importedCount = 0;

        DB::transaction(function () use ($groups, $user, &$importedCount) {
            $productCache = [];

            foreach ($groups as $groupRows) {
                $vendorVal = '';
                foreach ($groupRows as $gr) {
                    $v = trim((string) ($gr['data']['vendor_name'] ?? $gr['data']['vendor'] ?? $gr['data']['supplier'] ?? $gr['data']['vendor_id'] ?? ''));
                    if ($v !== '') {
                        $vendorVal = $v;
                        break;
                    }
                }

                $vendor = $this->resolveOrCreateVendor($vendorVal);

                $invoiceNo = '';
                foreach ($groupRows as $gr) {
                    $inv = trim((string) ($gr['data']['vendor_invoice_no'] ?? $gr['data']['vendor_invoice_bill_no'] ?? $gr['data']['invoice_no'] ?? $gr['data']['bill_no'] ?? ''));
                    if ($inv !== '') {
                        $invoiceNo = $inv;
                        break;
                    }
                }
                if ($invoiceNo === '') {
                    $invoiceNo = GoodsReceivedNote::generateVendorInvoiceNumber();
                }

                $firstData = $groupRows[0]['data'];
                $invoiceDate = $this->date($firstData['invoice_date'] ?? null) ?: date('Y-m-d');
                $receivedDate = $this->date($firstData['received_date'] ?? $firstData['stock_received_date'] ?? null) ?: date('Y-m-d');
                $freight = $this->parseNumber($firstData['inward_freight_charge'] ?? $firstData['inward_freight_transport'] ?? null) ?? 0.0;
                $handling = $this->parseNumber($firstData['inward_handling_charge'] ?? $firstData['handling_unloading_charge'] ?? null) ?? 0.0;
                $rawPaymentStatus = strtolower(trim((string) ($firstData['payment_status'] ?? 'unpaid')));
                $paymentStatus = in_array($rawPaymentStatus, ['paid', 'unpaid'], true)
                    ? $rawPaymentStatus
                    : 'unpaid';
                $notes = trim((string) ($firstData['notes'] ?? $firstData['notes_delivery_remarks'] ?? '')) ?: "Imported inward stock ({$invoiceNo})";

                $items = [];
                foreach ($groupRows as $row) {
                    $data = $row['data'];
                    $line = $row['line'];

                    $productVal = trim((string) ($data['product_name'] ?? $data['product'] ?? $data['product_sku'] ?? $data['item'] ?? ''));
                    $categoryVal = trim((string) ($data['category'] ?? $data['category_name'] ?? ''));
                    $hsnCode = trim((string) ($data['hsn_code'] ?? $data['hsn'] ?? ''));
                    $pkgVal = trim((string) ($data['packaging_size'] ?? $data['packaging'] ?? $data['package'] ?? $data['size'] ?? $data['variation'] ?? ''));
                    $skuVal = trim((string) ($data['sku'] ?? $data['variation_sku'] ?? $data['package_sku'] ?? ''));

                    $receivedQty = $this->integer($data['quantity_packets'] ?? $data['received_qty'] ?? $data['recv_qty'] ?? $data['quantity'] ?? $data['qty'] ?? null);
                    $acceptedQtyRaw = $data['accepted_qty'] ?? $data['accept_qty'] ?? null;
                    $acceptedQty = ($acceptedQtyRaw !== null && $acceptedQtyRaw !== '') ? $this->integer($acceptedQtyRaw) : $receivedQty;

                    $costPrice = $this->parseNumber($data['cost_price'] ?? $data['purchase_rate'] ?? $data['unit_purchase_price'] ?? $data['purchase_price'] ?? $data['rate'] ?? null) ?? 0.0;
                    $salesPrice = $this->parseNumber($data['sales_price'] ?? $data['mrp'] ?? $data['retail_price'] ?? $data['selling_price'] ?? $data['price'] ?? null);

                    $cpGst = $this->parseNumber($data['cp_gst'] ?? $data['cp_gst_percent'] ?? $data['gst_rate'] ?? $data['tax_rate'] ?? $data['gst'] ?? $data['tax'] ?? null);
                    $cpGstAmt = $this->parseNumber($data['cp_gst_amount'] ?? null);
                    if ($cpGst === null && $cpGstAmt !== null && $cpGstAmt > 0 && ($acceptedQty * $costPrice) > 0) {
                        $cpGst = round(($cpGstAmt / ($acceptedQty * $costPrice)) * 100, 2);
                    }
                    $taxRate = $cpGst ?? 0.0;

                    $spGst = $this->parseNumber($data['sp_gst'] ?? $data['sp_gst_percent'] ?? null);
                    $shelfLife = trim((string) ($data['shelf_life'] ?? ''));
                    $packagingType = trim((string) ($data['packaging_type'] ?? ''));

                    [$product, $variation] = $this->resolveOrCreateProductAndVariation(
                        $productVal,
                        $categoryVal,
                        $hsnCode,
                        $pkgVal,
                        $skuVal,
                        $costPrice,
                        $salesPrice,
                        $spGst ?? $cpGst,
                        $shelfLife,
                        $packagingType,
                        $productCache
                    );

                    $mrp = ($salesPrice !== null && $salesPrice > 0)
                        ? $salesPrice
                        : ($variation ? (float) $variation->price : (float) $product->price);

                    $batchNumber = trim((string) ($data['batch_number'] ?? $data['batch_no'] ?? $data['batch'] ?? ''));
                    if ($batchNumber === '') {
                        $batchNumber = 'B-' . date('ymd') . '-' . str_pad((string) $line, 2, '0', STR_PAD_LEFT);
                    }

                    $mfgDate = $this->date($data['mfg_date'] ?? $data['manufacturing_date'] ?? null) ?: date('Y-m-d');
                    $expiryDate = $this->date($data['expiry_date'] ?? $data['exp_date'] ?? null);
                    if (! $expiryDate) {
                        $expiryDate = $this->computeExpiryFromShelfLife($shelfLife, $mfgDate);
                    }

                    $rejectionReason = trim((string) ($data['rejection_reason'] ?? '')) ?: null;

                    $items[] = [
                        'product_id' => $product->id,
                        'product_variation_id' => $variation?->id,
                        'received_qty' => $receivedQty,
                        'accepted_qty' => $acceptedQty,
                        'rejected_qty' => max($receivedQty - $acceptedQty, 0),
                        'batch_number' => $batchNumber,
                        'mfg_date' => $mfgDate,
                        'expiry_date' => $expiryDate,
                        'unit_purchase_price' => $costPrice,
                        'mrp' => $mrp,
                        'tax_rate' => $taxRate,
                        'rejection_reason' => $rejectionReason,
                    ];
                }

                if (! empty($items)) {
                    $this->procurementService->processGoodsReceivedNote([
                        'vendor_id' => $vendor->id,
                        'vendor_invoice_no' => $invoiceNo,
                        'invoice_date' => $invoiceDate,
                        'received_date' => $receivedDate,
                        'inward_freight_charge' => $freight,
                        'inward_handling_charge' => $handling,
                        'payment_status' => $paymentStatus,
                        'notes' => $notes,
                        'items' => $items,
                    ], $user);

                    $importedCount++;
                }
            }
        });

        return $importedCount;
    }

    public function resolveVendor($value): ?Vendor
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $byId = Vendor::whereKey((int) $value)->where('is_active', true)->first();
            if ($byId) {
                return $byId;
            }
        }

        return Vendor::where('is_active', true)
            ->where(function ($query) use ($value) {
                $query->whereRaw('LOWER(name) = ?', [strtolower($value)])
                    ->orWhereRaw('LOWER(company_name) = ?', [strtolower($value)]);
            })
            ->first();
    }

    private function resolveOrCreateVendor(string $value): Vendor
    {
        $existing = $this->resolveVendor($value);
        if ($existing) {
            return $existing;
        }

        $inactive = Vendor::where(function ($query) use ($value) {
            $query->whereRaw('LOWER(name) = ?', [strtolower($value)])
                ->orWhereRaw('LOWER(company_name) = ?', [strtolower($value)]);
        })->first();

        if ($inactive) {
            $inactive->update(['is_active' => true]);
            return $inactive->fresh();
        }

        return Vendor::create([
            'name' => $value,
            'company_name' => $value,
            'is_active' => true,
        ]);
    }

    public function resolveProduct($value): ?Product
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return Product::where('sku', $value)
            ->orWhere('name', $value)
            ->orWhereRaw('LOWER(name) = ?', [strtolower($value)])
            ->orWhereRaw('LOWER(sku) = ?', [strtolower($value)])
            ->first();
    }

    public function resolveVariation(Product $product, $value): ProductVariation|false|null
    {
        $value = trim((string) $value);
        if ($value !== '') {
            $matched = $product->variations()
                ->where('status', 'active')
                ->where(function ($query) use ($value) {
                    $query->where('sku', $value)
                        ->orWhere('attr_val', $value)
                        ->orWhereRaw('LOWER(attr_val) = ?', [strtolower($value)])
                        ->orWhereRaw('LOWER(sku) = ?', [strtolower($value)]);
                })
                ->first();

            return $matched ?: false;
        }

        $active = $product->variations()->where('status', 'active')->get();
        return $active->count() > 1 ? false : $active->first();
    }

    private function resolveOrCreateCategory(string $categoryName): ?Category
    {
        $categoryName = trim($categoryName);
        if ($categoryName === '') {
            return Category::first();
        }

        $category = is_numeric($categoryName)
            ? Category::find((int) $categoryName)
            : Category::whereRaw('LOWER(name) = ?', [Str::lower($categoryName)])
                ->orWhere('slug', Str::slug($categoryName))
                ->first();

        if ($category) {
            return $category;
        }

        return Category::create([
            'name' => $categoryName,
            'slug' => $this->uniqueSlug($categoryName, 'categories', 'slug'),
            'status' => 'active',
        ]);
    }

    /**
     * Match an existing Product & Variation (by variation SKU, product name, or pack size)
     * or create them cleanly from the Excel row so inward stock + product catalog stay in sync.
     */
    private function resolveOrCreateProductAndVariation(
        string $productName,
        string $categoryName,
        string $hsnCode,
        string $pkgVal,
        string $skuVal,
        float $costPrice,
        ?float $salesPrice,
        ?float $gstPercentage,
        string $shelfLife,
        string $packagingType,
        array &$productCache
    ): array {
        $variation = null;
        $product = null;

        // 1. Exact variation SKU match takes precedence
        if ($skuVal !== '') {
            $variation = ProductVariation::whereRaw('LOWER(sku) = ?', [Str::lower($skuVal)])->first();
            if ($variation) {
                $product = $variation->product;
            }
        }

        // 2. Otherwise match product in cache or DB by name or SKU
        $nameKey = Str::lower($productName);
        if (! $product && $nameKey !== '' && isset($productCache[$nameKey])) {
            $product = $productCache[$nameKey];
        }

        if (! $product && $productName !== '') {
            $product = Product::whereRaw('LOWER(name) = ?', [$nameKey])->first();
        }

        if (! $product && $skuVal !== '') {
            $product = Product::whereRaw('LOWER(sku) = ?', [Str::lower($skuVal)])->first();
        }

        $category = $this->resolveOrCreateCategory($categoryName);

        if (! $product) {
            $resolvedName = $productName !== '' ? $productName : $skuVal;
            $baseProductSku = $this->deriveProductSku($resolvedName, $skuVal);

            $productInfo = [
                'product_type' => $category?->name ?? 'Organic',
                'shelf_life' => $shelfLife !== '' ? $shelfLife : '12 Months',
                'ingredient' => $resolvedName,
                'packaging_type' => $packagingType !== '' ? $packagingType : 'Food Grade Standing Pouch',
                'storage' => 'Store in dry, airtight container',
            ];

            $nutritionalInfo = $this->nutritionService->buildStructuredPayload(
                null,
                $resolvedName,
                $category?->name,
                $resolvedName,
                'label_unreviewed'
            );

            $product = Product::create([
                'name' => $resolvedName,
                'slug' => $this->uniqueSlug($resolvedName, 'products', 'slug'),
                'sku' => $baseProductSku,
                'hsn_code' => $hsnCode !== '' ? $hsnCode : null,
                'category_id' => $category?->id,
                'price' => ($salesPrice !== null && $salesPrice > 0) ? $salesPrice : 0,
                'cost_price' => $costPrice,
                'gst_percentage' => $gstPercentage ?? 0,
                'stock_qty' => 0,
                'low_stock_qty' => 5,
                'unit' => 'packet',
                'min_order_qty' => 1,
                'product_information' => $productInfo,
                'nutritional_info' => $nutritionalInfo,
                'status' => 'active',
            ]);
        } else {
            $updates = [];
            if ($hsnCode !== '' && $product->hsn_code !== $hsnCode) {
                $updates['hsn_code'] = $hsnCode;
            }
            if ($category && $categoryName !== '' && (int) $product->category_id !== (int) $category->id) {
                $updates['category_id'] = $category->id;
            }
            if ($costPrice > 0) {
                $updates['cost_price'] = $costPrice;
            }
            if ($gstPercentage !== null) {
                $updates['gst_percentage'] = $gstPercentage;
            }
            if ($product->status !== 'active') {
                $updates['status'] = 'active';
            }

            $info = is_array($product->product_information) ? $product->product_information : [];
            $infoChanged = false;
            if ($shelfLife !== '' && ($info['shelf_life'] ?? '') !== $shelfLife) {
                $info['shelf_life'] = $shelfLife;
                $infoChanged = true;
            }
            if ($packagingType !== '' && ($info['packaging_type'] ?? '') !== $packagingType) {
                $info['packaging_type'] = $packagingType;
                $infoChanged = true;
            }
            if ($infoChanged) {
                $updates['product_information'] = $info;
            }

            if (! empty($updates)) {
                $product->update($updates);
                $product = $product->fresh();
            }
        }

        if ($nameKey !== '') {
            $productCache[$nameKey] = $product;
        }

        // 3. Resolve or create variation for Packaging Size / SKU
        if (! $variation && ($pkgVal !== '' || $skuVal !== '')) {
            $variation = $this->findMatchingVariation($product, $pkgVal, $skuVal);
        }

        $parsedSize = PackSize::parse($pkgVal);
        $weightInKg = null;
        $netQty = null;
        $netUnit = null;
        if ($parsedSize) {
            if ($parsedSize['grams'] !== null) {
                $weightInKg = round($parsedSize['grams'] / 1000, 3);
                $netQty = $parsedSize['grams'] >= 1000 ? round($parsedSize['grams'] / 1000, 3) : $parsedSize['grams'];
                $netUnit = $parsedSize['grams'] >= 1000 ? 'kg' : 'g';
            } elseif ($parsedSize['ml'] !== null) {
                $weightInKg = round($parsedSize['ml'] / 1000, 3);
                $netQty = $parsedSize['ml'] >= 1000 ? round($parsedSize['ml'] / 1000, 3) : $parsedSize['ml'];
                $netUnit = $parsedSize['ml'] >= 1000 ? 'L' : 'ml';
            }
        }

        if ($variation) {
            $varUpdates = [
                'status' => 'active',
                'cost_price' => $costPrice,
            ];
            if ($pkgVal !== '') {
                $varUpdates['attr_val'] = $pkgVal;
            }
            if ($salesPrice !== null && $salesPrice > 0) {
                $varUpdates['price'] = $salesPrice;
            }
            if ($skuVal !== '' && Str::lower((string) $variation->sku) !== Str::lower($skuVal)) {
                $skuTaken = ProductVariation::whereRaw('LOWER(sku) = ?', [Str::lower($skuVal)])
                    ->where('id', '!=', $variation->id)
                    ->exists();
                if (! $skuTaken) {
                    $varUpdates['sku'] = $skuVal;
                }
            }
            if ($weightInKg !== null) {
                $varUpdates['weight'] = $weightInKg;
                $varUpdates['net_qty'] = $netQty;
                $varUpdates['net_unit'] = $netUnit;
            }
            $variation->update($varUpdates);
            $variation = $variation->fresh();
        } elseif ($pkgVal !== '' || $skuVal !== '') {
            $weightAttribute = ProductAttribute::firstOrCreate(
                ['name' => 'Weight'],
                ['status' => 'active']
            );
            $label = $pkgVal !== '' ? $pkgVal : 'Standard';
            $varSku = $skuVal !== '' ? $skuVal : $this->generateVariationSku($product, $label);

            $variation = ProductVariation::create([
                'product_id' => $product->id,
                'attr_id' => $weightAttribute->id,
                'attr_val' => $label,
                'sku' => $varSku,
                'price' => ($salesPrice !== null && $salesPrice > 0) ? $salesPrice : (float) $product->price,
                'cost_price' => $costPrice,
                'stock_qty' => 0,
                'status' => 'active',
                'weight' => $weightInKg,
                'net_qty' => $netQty,
                'net_unit' => $netUnit,
            ]);
        }

        return [$product, $variation];
    }

    private function findMatchingVariation(Product $product, string $pkgVal, string $skuVal): ?ProductVariation
    {
        if ($skuVal !== '') {
            $bySku = $product->variations()
                ->whereRaw('LOWER(sku) = ?', [Str::lower($skuVal)])
                ->first();
            if ($bySku) {
                return $bySku;
            }
        }

        if ($pkgVal !== '') {
            $byLabel = $product->variations()
                ->whereRaw('LOWER(attr_val) = ?', [Str::lower($pkgVal)])
                ->first();
            if ($byLabel) {
                return $byLabel;
            }

            $targetParsed = PackSize::parse($pkgVal);
            if ($targetParsed) {
                foreach ($product->variations()->get() as $existingVar) {
                    $existingParsed = PackSize::parse($existingVar->attr_val, $existingVar->net_qty, $existingVar->net_unit);
                    if (! $existingParsed) {
                        continue;
                    }
                    if ($targetParsed['grams'] !== null && $existingParsed['grams'] !== null
                        && abs($targetParsed['grams'] - $existingParsed['grams']) < 0.01) {
                        return $existingVar;
                    }
                    if ($targetParsed['ml'] !== null && $existingParsed['ml'] !== null
                        && abs($targetParsed['ml'] - $existingParsed['ml']) < 0.01) {
                        return $existingVar;
                    }
                }
            }
        }

        return null;
    }

    private function deriveProductSku(string $productName, string $variationSku): string
    {
        if ($variationSku !== '') {
            $stripped = preg_replace('/-(?:\d+(?:\.\d+)?\s*(?:G|GM|GMS|KG|KGS|ML|L|LT|LTR)|STD)$/i', '', $variationSku);
            if ($stripped && ! Product::whereRaw('LOWER(sku) = ?', [Str::lower($stripped)])->exists()) {
                return $stripped;
            }
        }

        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $productName), 0, 3)) ?: 'PRK';
        do {
            $sku = 'PRK-' . $prefix . '-' . random_int(1000, 9999);
        } while (Product::where('sku', $sku)->exists());

        return $sku;
    }

    private function generateVariationSku(Product $product, string $label): string
    {
        $base = trim($product->sku . '-' . strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $label)), '-');
        $base = $base ?: 'PRK-PACKAGE';
        $sku = $base;
        $counter = 2;

        while (ProductVariation::where('sku', $sku)->exists()) {
            $sku = $base . '-' . $counter++;
        }

        return $sku;
    }

    private function uniqueSlug(string $value, string $table, string $column): string
    {
        $base = Str::slug($value) ?: 'item';
        $slug = $base;
        $counter = 2;

        while (DB::table($table)->where($column, $slug)->exists()) {
            $slug = $base . '-' . $counter++;
        }

        return $slug;
    }

    private function computeExpiryFromShelfLife(string $shelfLife, string $mfgDate): string
    {
        $shelfLife = trim($shelfLife);
        if ($shelfLife !== '') {
            $baseTs = strtotime($mfgDate) ?: time();
            $parsed = strtotime('+' . $shelfLife, $baseTs);
            if ($parsed !== false && $parsed > $baseTs) {
                return date('Y-m-d', $parsed);
            }
        }

        return date('Y-m-d', strtotime('+1 year', strtotime($mfgDate) ?: time()));
    }

    public function ensureTemplateExists(): string
    {
        $path = storage_path('app/templates/inward-stock-import-template.xlsx');
        return $this->generateTemplateFile($path);
    }

    public function generateTemplateFile(?string $targetPath = null): string
    {
        $targetPath = $targetPath ?: storage_path('app/templates/inward-stock-import-template.xlsx');
        $dir = dirname($targetPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $headers = self::TEMPLATE_HEADERS;

        $sampleRows = [
            [
                'Product Name' => '(Black Chickpea)/ Kala Chana',
                'Category' => 'Cereal & Pulses',
                'Vendor Name' => 'OFB',
                'HSN Code' => '',
                'Packaging Size' => '500 Gms',
                'SKU' => 'PRK-CRP-DEC-500G',
                'Quantity [Packets]' => '100',
                'Cost Price' => '81.50',
                'CP_GST %' => '',
                'CP_GST Amount' => '',
                'Total Cost Price' => '8150',
                'Sales Price' => '125',
                'SP_GST%' => '',
                'SP_GST Amount' => '',
                'Total Sales Price' => '12500',
                'Shelf Life' => '',
                'Packaging Type' => 'Vaccuum',
            ],
            [
                'Product Name' => '(Black Chickpea)/ Kala Chana',
                'Category' => 'Cereal & Pulses',
                'Vendor Name' => 'OFB',
                'HSN Code' => '',
                'Packaging Size' => '1Kg',
                'SKU' => 'PRK-CRP-DEC-1KG',
                'Quantity [Packets]' => '50',
                'Cost Price' => '146.75',
                'CP_GST %' => '',
                'CP_GST Amount' => '',
                'Total Cost Price' => '7337.5',
                'Sales Price' => '245',
                'SP_GST%' => '',
                'SP_GST Amount' => '',
                'Total Sales Price' => '12250',
                'Shelf Life' => '',
                'Packaging Type' => 'Vaccuum',
            ],
        ];

        return $this->writeXlsx($targetPath, $headers, $sampleRows);
    }

    /**
     * Build a clean .xlsx spreadsheet with the given headers and rows.
     */
    public function writeXlsx(string $targetPath, array $headers, array $rows): string
    {
        $dir = dirname($targetPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $getCol = function (int $n): string {
            $name = '';
            while ($n > 0) {
                $rem = ($n - 1) % 26;
                $name = chr(65 + $rem) . $name;
                $n = (int) (($n - $rem) / 26);
            }
            return $name;
        };

        $cols = count($headers);
        $lastColLetter = $getCol($cols);
        $totalRows = max(count($rows) + 1, 2);

        $tableXml = '<?xml version="1.0" encoding="utf-8"?><x:table id="1" name="InwardStockTemplate" displayName="InwardStockTemplate" ref="A1:' . $lastColLetter . $totalRows . '" headerRowCount="1" totalsRowCount="0" totalsRowShown="0" xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><x:tableColumns count="' . $cols . '">';
        foreach ($headers as $idx => $h) {
            $tableXml .= '<x:tableColumn id="' . ($idx + 1) . '" name="' . htmlspecialchars((string) $h, ENT_QUOTES | ENT_XML1) . '" />';
        }
        $tableXml .= '</x:tableColumns><x:tableStyleInfo name="TableStyleMedium2" showFirstColumn="0" showLastColumn="0" showRowStripes="1" showColumnStripes="0" /></x:table>';

        $sheetXml = '<?xml version="1.0" encoding="utf-8"?><x:worksheet xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $sheetXml .= '<x:sheetViews><x:sheetView showGridLines="1" workbookViewId="0"><x:pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen" /></x:sheetView></x:sheetViews>';
        $sheetXml .= '<x:sheetFormatPr defaultRowHeight="18" />';
        $sheetXml .= '<x:cols>';
        for ($i = 1; $i <= $cols; $i++) {
            $width = $i === 1 ? 34 : ($i === 6 ? 22 : 18);
            $sheetXml .= '<x:col min="' . $i . '" max="' . $i . '" width="' . $width . '" hidden="0" customWidth="1" />';
        }
        $sheetXml .= '</x:cols>';
        $sheetXml .= '<x:sheetData>';

        $sheetXml .= '<x:row r="1" ht="30" customHeight="1">';
        foreach ($headers as $idx => $h) {
            $colLetter = $getCol($idx + 1);
            $sheetXml .= '<x:c r="' . $colLetter . '1" s="6" t="str"><x:v>' . htmlspecialchars((string) $h, ENT_QUOTES | ENT_XML1) . '</x:v></x:c>';
        }
        $sheetXml .= '</x:row>';

        foreach ($rows as $rowIdx => $row) {
            $rNum = $rowIdx + 2;
            $sheetXml .= '<x:row r="' . $rNum . '" ht="20" customHeight="1">';
            foreach ($headers as $colIdx => $h) {
                $colLetter = $getCol($colIdx + 1);
                $val = (string) ($row[$h] ?? '');
                $sheetXml .= '<x:c r="' . $colLetter . $rNum . '" s="9" t="str"><x:v>' . htmlspecialchars($val, ENT_QUOTES | ENT_XML1) . '</x:v></x:c>';
            }
            $sheetXml .= '</x:row>';
        }
        $sheetXml .= '</x:sheetData>';
        $sheetXml .= '<x:pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3" />';
        $sheetXml .= '<x:tableParts count="1"><x:tablePart r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" /></x:tableParts>';
        $sheetXml .= '</x:worksheet>';

        $sheetRelsXml = '<?xml version="1.0" encoding="utf-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/table" Target="../tables/table1.xml" /></Relationships>';
        $workbookXml = '<?xml version="1.0" encoding="utf-8"?><x:workbook xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><x:sheets><x:sheet name="Inward Stock" sheetId="1" state="visible" r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" /></x:sheets></x:workbook>';
        $workbookRelsXml = '<?xml version="1.0" encoding="utf-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml" /><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml" /><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml" /></Relationships>';
        $contentTypesXml = '<?xml version="1.0" encoding="utf-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml" /><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml" /><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml" /><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml" /><Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml" /><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml" /><Override PartName="/xl/tables/table1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.table+xml" /></Types>';
        $rootRelsXml = '<?xml version="1.0" encoding="utf-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml" /></Relationships>';

        $stylesXml = '<?xml version="1.0" encoding="utf-8"?><x:styleSheet xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><x:fonts count="3"><x:font><x:sz val="11" /><x:name val="Arial" /></x:font><x:font><x:b /><x:sz val="10" /><x:color rgb="FFFFFFFF" /><x:name val="Arial" /></x:font><x:font><x:sz val="10" /><x:color rgb="FF1F2937" /><x:name val="Arial" /></x:font></x:fonts><x:fills count="3"><x:fill><x:patternFill patternType="none" /></x:fill><x:fill><x:patternFill patternType="gray125" /></x:fill><x:fill><x:patternFill patternType="solid"><x:fgColor rgb="FF1F5D36" /></x:patternFill></x:fill></x:fills><x:borders count="3"><x:border><x:left /><x:right /><x:top /><x:bottom /><x:diagonal /></x:border><x:border><x:left style="thin"><x:color rgb="FFFFFFFF" /></x:left><x:right style="thin"><x:color rgb="FFFFFFFF" /></x:right><x:top style="thin"><x:color rgb="FFFFFFFF" /></x:top><x:bottom style="thin"><x:color rgb="FFFFFFFF" /></x:bottom><x:diagonal /></x:border><x:border><x:left style="thin"><x:color rgb="FFD9E4DA" /></x:left><x:right style="thin"><x:color rgb="FFD9E4DA" /></x:right><x:top style="thin"><x:color rgb="FFD9E4DA" /></x:top><x:bottom style="thin"><x:color rgb="FFD9E4DA" /></x:bottom><x:diagonal /></x:border></x:borders><x:cellStyleXfs count="1"><x:xf numFmtId="0" fontId="0" fillId="0" borderId="0" /></x:cellStyleXfs><x:cellXfs count="10"><x:xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" /><x:xf numFmtId="0" fontId="0" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" /><x:xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" /><x:xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" /><x:xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><x:alignment wrapText="1" /></x:xf><x:xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><x:alignment horizontal="center" wrapText="1" /></x:xf><x:xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><x:alignment horizontal="center" vertical="center" wrapText="1" /></x:xf><x:xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" /><x:xf numFmtId="0" fontId="2" fillId="0" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" /><x:xf numFmtId="0" fontId="2" fillId="0" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><x:alignment vertical="center" /></x:xf></x:cellXfs><x:cellStyles count="1"><x:cellStyle name="Normal" xfId="0" /></x:cellStyles></x:styleSheet>';
        $themeXml = '<?xml version="1.0" encoding="utf-8"?><a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Office Theme"><a:themeElements><a:clrScheme name="Office"><a:dk1><a:sysClr val="windowText" lastClr="000000" /></a:dk1><a:lt1><a:sysClr val="window" lastClr="FFFFFF" /></a:lt1><a:dk2><a:srgbClr val="1F497D" /></a:dk2><a:lt2><a:srgbClr val="EEECE1" /></a:lt2><a:accent1><a:srgbClr val="1F5D36" /></a:accent1><a:accent2><a:srgbClr val="4BACC6" /></a:accent2><a:accent3><a:srgbClr val="F79646" /></a:accent3><a:accent4><a:srgbClr val="8064A2" /></a:accent4><a:accent5><a:srgbClr val="4BACC6" /></a:accent5><a:accent6><a:srgbClr val="F79646" /></a:accent6><a:hlink><a:srgbClr val="0000FF" /></a:hlink><a:folHlink><a:srgbClr val="800080" /></a:folHlink></a:clrScheme><a:fontScheme name="Office"><a:majorFont><a:latin typeface="Arial" /></a:majorFont><a:minorFont><a:latin typeface="Arial" /></a:minorFont></a:fontScheme><a:fmtScheme name="Office"><a:fillStyleLst><a:solidFill><a:schemeClr val="phClr" /></a:solidFill></a:fillStyleLst><a:lnStyleLst><a:ln w="9525" cap="flat" cmpd="s" algn="ctr"><a:solidFill><a:schemeClr val="phClr" /></a:solidFill></a:ln></a:lnStyleLst><a:effectStyleLst><a:effectStyle><a:effectLst /></a:effectStyle></a:effectStyleLst><a:bgFillStyleLst><a:solidFill><a:schemeClr val="phClr" /></a:solidFill></a:bgFillStyleLst></a:fmtScheme></a:themeElements></a:theme>';

        @unlink($targetPath);

        $zip = new ZipArchive();
        if ($zip->open($targetPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $zip->addFromString('[Content_Types].xml', $contentTypesXml);
            $zip->addFromString('_rels/.rels', $rootRelsXml);
            $zip->addFromString('xl/workbook.xml', $workbookXml);
            $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
            $zip->addFromString('xl/styles.xml', $stylesXml);
            $zip->addFromString('xl/theme/theme1.xml', $themeXml);
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
            $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $sheetRelsXml);
            $zip->addFromString('xl/tables/table1.xml', $tableXml);
            $zip->close();
        }

        return $targetPath;
    }

    private function readRows(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'csv' || $extension === 'txt') {
            return $this->readCsv($file->getRealPath());
        }
        if ($extension === 'xlsx') {
            return $this->readXlsx($file->getRealPath());
        }

        throw ValidationException::withMessages([
            'file' => 'Upload the provided .xlsx template or a UTF-8 .csv file. Legacy .xls files are not supported.',
        ]);
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        $headers = fgetcsv($handle);
        if (! $headers) {
            return [];
        }
        $headers = array_map(fn ($header) => $this->header($header), $headers);
        $rows = [];
        $line = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            $rows[] = ['line' => $line, 'data' => $this->rowData($headers, $values)];
        }
        fclose($handle);
        return $rows;
    }

    private function readXlsx(string $path): array
    {
        $entries = $this->readZipEntries($path);
        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            preg_match_all('/<(?:[A-Za-z0-9_]+:)?si\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?si>/s', $entries['xl/sharedStrings.xml'], $matches);
            foreach ($matches[1] ?? [] as $item) {
                preg_match_all('/<(?:[A-Za-z0-9_]+:)?t\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?t>/s', $item, $textMatches);
                $sharedStrings[] = html_entity_decode(implode('', $textMatches[1] ?? []), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }

        $sheetXml = $entries['xl/worksheets/sheet1.xml'] ?? null;
        if ($sheetXml === null) {
            throw ValidationException::withMessages(['file' => 'The uploaded XLSX does not contain a first worksheet.']);
        }

        $rows = [];
        $headers = [];
        preg_match_all('/<(?:[A-Za-z0-9_]+:)?row\b[^>]*r="(\d+)"[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?row>/s', $sheetXml, $rowMatches, PREG_SET_ORDER);
        foreach ($rowMatches as $rowMatch) {
            $rowNumber = (int) $rowMatch[1];
            $rowXml = $rowMatch[2];
            $values = [];
            preg_match_all('/<(?:[A-Za-z0-9_]+:)?c\b([^>]*?)(?:\/>|>(.*?)<\/(?:[A-Za-z0-9_]+:)?c>)/s', $rowXml, $cellMatches, PREG_SET_ORDER);
            foreach ($cellMatches as $cellMatch) {
                $attributes = $cellMatch[1] ?? '';
                $content = $cellMatch[2] ?? '';
                preg_match('/\br="([A-Z]+\d+)"/', $attributes, $refMatch);
                preg_match('/\bt="([^"]+)"/', $attributes, $typeMatch);
                preg_match('/<(?:[A-Za-z0-9_]+:)?v\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?v>/s', $content, $valueMatch);
                preg_match_all('/<(?:[A-Za-z0-9_]+:)?t\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?t>/s', $content, $inlineMatches);
                $column = $this->columnNumber(preg_replace('/\d+/', '', $refMatch[1] ?? 'A'));
                $type = $typeMatch[1] ?? '';
                $value = $type === 'inlineStr'
                    ? html_entity_decode(implode('', $inlineMatches[1] ?? []), ENT_QUOTES | ENT_XML1, 'UTF-8')
                    : html_entity_decode($valueMatch[1] ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8');
                if ($type === 's' && isset($sharedStrings[(int) $value])) {
                    $value = $sharedStrings[(int) $value];
                }
                $values[$column] = $value;
            }

            if (! $headers) {
                $lastHeaderColumn = empty($values) ? 0 : max(array_keys($values));
                $headers = array_map(fn ($header) => $this->header($header), $this->orderedValues($values, $lastHeaderColumn));
                continue;
            }
            $rows[] = ['line' => $rowNumber, 'data' => $this->rowData($headers, $this->orderedValues($values, count($headers) - 1))];
        }
        return $rows;
    }

    private function readZipEntries(string $path): array
    {
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                throw ValidationException::withMessages(['file' => 'The uploaded XLSX file could not be opened.']);
            }
            $entries = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if ($name) {
                    $entries[$name] = $zip->getFromIndex($index);
                }
            }
            $zip->close();
            return $entries;
        }

        $data = file_get_contents($path);
        $end = $data === false ? false : strrpos($data, "\x50\x4b\x05\x06");
        if ($data === false || $end === false) {
            throw ValidationException::withMessages(['file' => 'The uploaded XLSX file could not be opened.']);
        }
        $endHeader = unpack('vdisk/vstart/ventriesDisk/ventries/Vsize/Voffset/vcomment', substr($data, $end + 4, 18));
        $entries = [];
        $offset = $endHeader['offset'];
        for ($index = 0; $index < $endHeader['entries']; $index++) {
            if (substr($data, $offset, 4) !== "\x50\x4b\x01\x02") {
                break;
            }
            $header = unpack('vmade/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vuncompressed/vname/vextra/vcomment/vdisk/vinternal/Vexternal/Vlocal', substr($data, $offset + 4, 42));
            $name = substr($data, $offset + 46, $header['name']);
            $local = $header['local'];
            $localHeader = unpack('vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vuncompressed/vname/vextra', substr($data, $local + 4, 26));
            $payload = substr($data, $local + 30 + $localHeader['name'] + $localHeader['extra'], $header['compressed']);
            $entries[$name] = $header['method'] === 0 ? $payload : @gzinflate($payload);
            $offset += 46 + $header['name'] + $header['extra'] + $header['comment'];
        }
        return $entries;
    }

    private function orderedValues(array $values, int $lastColumn): array
    {
        $ordered = [];
        for ($index = 0; $index <= $lastColumn; $index++) {
            $ordered[] = $values[$index] ?? '';
        }
        return $ordered;
    }

    private function rowData(array $headers, array $values): array
    {
        $data = [];
        foreach ($headers as $index => $header) {
            $data[$header] = trim((string) ($values[$index] ?? ''));
        }
        return $data;
    }

    private function header($value): string
    {
        $value = preg_replace('/^\xEF\xBB\xBF/', '', (string) $value);
        return trim((string) preg_replace('/[^a-z0-9]+/i', '_', strtolower($value)), '_');
    }

    private function columnNumber(string $letters): int
    {
        $number = 0;
        foreach (str_split($letters) as $letter) {
            $number = ($number * 26) + (ord($letter) - 64);
        }
        return max($number - 1, 0);
    }

    private function parseNumber($value): ?float
    {
        if ($value === null) {
            return null;
        }
        $cleaned = trim(str_replace(['₹', ',', ' ', '%', 'Rs.', 'Rs'], '', (string) $value));
        if ($cleaned === '' || ! is_numeric($cleaned)) {
            return null;
        }
        return (float) $cleaned;
    }

    private function integer($value): int
    {
        $num = $this->parseNumber($value);
        return $num !== null ? (int) round($num) : 0;
    }

    private function date($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (is_numeric($value) && (float) $value > 20000) {
            return date('Y-m-d', strtotime('1899-12-30 +' . (int) $value . ' days'));
        }
        $timestamp = strtotime($value);
        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }
}
