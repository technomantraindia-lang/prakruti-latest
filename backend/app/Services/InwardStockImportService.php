<?php

namespace App\Services;

use App\Models\GoodsReceivedNote;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\User;
use App\Models\Vendor;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class InwardStockImportService
{
    public function __construct(private ProcurementService $procurementService) {}

    /**
     * Read the first worksheet using the CSV/XLSX parser.
     */
    public function readSpreadsheetRows(UploadedFile $file): array
    {
        return $this->readRows($file);
    }

    /**
     * Import inward stock rows from an Excel (.xlsx) or CSV file and create GRNs.
     *
     * @param  array{vendor_id?: int|string|null, payment_status?: string|null}  $defaults
     */
    public function import(UploadedFile $file, ?User $user = null, array $defaults = []): int
    {
        $rows = $this->readRows($file);
        $groups = $this->groupRows($rows);

        if (empty($groups)) {
            throw ValidationException::withMessages([
                'file' => 'No inward stock rows found. Please fill in the product and quantity details in the template.',
            ]);
        }

        $defaultVendor = null;
        if (! empty($defaults['vendor_id'])) {
            $defaultVendor = Vendor::whereKey((int) $defaults['vendor_id'])->where('is_active', true)->first();
        }
        $defaultPaymentStatus = $this->normalizePaymentStatus((string) ($defaults['payment_status'] ?? 'unpaid')) ?? 'unpaid';

        $errors = [];
        $prepared = [];
        $generatedInvoiceSeq = 0;

        foreach ($groups as $groupRows) {
            $firstLine = $groupRows[0]['line'];

            $vendorVal = $this->firstNonEmptyValue($groupRows, ['vendor_name', 'vendor', 'supplier', 'supplier_name', 'vendor_id']);
            $vendor = $vendorVal !== '' ? $this->resolveVendor($vendorVal) : $defaultVendor;

            if (! $vendor) {
                $errors[] = $vendorVal !== ''
                    ? "Row {$firstLine}: Vendor '{$vendorVal}' was not found. Enter an active vendor name from Sheet 2 (Reference Guide) or pick a Default Vendor."
                    : "Row {$firstLine}: Vendor is missing. Enter vendor_name in Excel or select a Default Vendor before uploading.";
                continue;
            }

            $invoiceNo = $this->firstNonEmptyValue($groupRows, ['vendor_invoice_no', 'vendor_invoice_bill_no', 'invoice_no', 'invoice_number', 'bill_no', 'bill_number']);
            if ($invoiceNo === '') {
                $invoiceNo = $this->nextVendorInvoiceNumber($generatedInvoiceSeq);
                $generatedInvoiceSeq++;
            }

            $invoiceDateRaw = $this->firstNonEmptyValue($groupRows, ['invoice_date', 'bill_date']);
            $receivedDateRaw = $this->firstNonEmptyValue($groupRows, ['received_date', 'stock_received_date', 'inward_date', 'date']);
            $invoiceDate = $this->parseDate($invoiceDateRaw) ?: date('Y-m-d');
            $receivedDate = $this->parseDate($receivedDateRaw) ?: date('Y-m-d');

            $freightRaw = $this->firstNonEmptyValue($groupRows, ['inward_freight_charge', 'inward_freight_transport', 'freight_charge', 'freight']);
            $handlingRaw = $this->firstNonEmptyValue($groupRows, ['inward_handling_charge', 'handling_unloading_charge', 'handling_charge', 'handling']);
            $freight = $this->parseDecimal($freightRaw) ?? 0.0;
            $handling = $this->parseDecimal($handlingRaw) ?? 0.0;

            $rawPaymentStatus = $this->firstNonEmptyValue($groupRows, ['payment_status', 'payment', 'paid_status']);
            if ($rawPaymentStatus === '') {
                $paymentStatus = $defaultPaymentStatus;
            } else {
                $paymentStatus = $this->normalizePaymentStatus($rawPaymentStatus);
                if ($paymentStatus === null) {
                    $errors[] = "Row {$firstLine}: Invalid payment_status '{$rawPaymentStatus}'. Use 'paid' or 'unpaid'.";
                    continue;
                }
            }

            $notes = $this->firstNonEmptyValue($groupRows, ['notes', 'notes_delivery_remarks', 'remarks']) ?: "Imported inward stock ({$invoiceNo})";

            $items = [];
            foreach ($groupRows as $row) {
                $item = $this->buildLineItem($row['data'], $row['line'], $errors);
                if ($item !== null) {
                    $items[] = $item;
                }
            }

            if (! empty($items)) {
                $prepared[] = [
                    'vendor_id' => $vendor->id,
                    'vendor_invoice_no' => $invoiceNo,
                    'invoice_date' => $invoiceDate,
                    'received_date' => $receivedDate,
                    'inward_freight_charge' => max($freight, 0.0),
                    'inward_handling_charge' => max($handling, 0.0),
                    'payment_status' => $paymentStatus,
                    'notes' => $notes,
                    'items' => $items,
                ];
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages(['file' => implode("\n", $errors)]);
        }

        DB::transaction(function () use ($prepared, $user) {
            foreach ($prepared as $grnData) {
                $this->procurementService->processGoodsReceivedNote($grnData, $user);
            }
        });

        return count($prepared);
    }

    public function resolveVendor($value): ?Vendor
    {
        $value = $this->collapseSpaces((string) $value);
        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $byId = Vendor::whereKey((int) $value)->where('is_active', true)->first();
            if ($byId) {
                return $byId;
            }
        }

        $needle = strtolower($value);
        $vendors = Vendor::where('is_active', true)->get();

        foreach ($vendors as $vendor) {
            $name = strtolower($this->collapseSpaces((string) $vendor->name));
            $company = strtolower($this->collapseSpaces((string) $vendor->company_name));
            $display = strtolower($this->collapseSpaces((string) $vendor->display_name));

            if ($needle === $name || ($company !== '' && $needle === $company) || $needle === $display) {
                return $vendor;
            }
        }

        return null;
    }

    public function resolveProduct($value): ?Product
    {
        $value = $this->collapseSpaces((string) $value);
        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $byId = Product::whereKey((int) $value)->first();
            if ($byId) {
                return $byId;
            }
        }

        // Exact DB lookup first (fast path)
        $exact = Product::where('sku', $value)
            ->orWhere('name', $value)
            ->orWhereRaw('LOWER(name) = ?', [strtolower($value)])
            ->orWhereRaw('LOWER(sku) = ?', [strtolower($value)])
            ->first();

        if ($exact) {
            return $exact;
        }

        // Normalized comparison supporting collapsed spaces and "Product Name (SKU)" format
        $needle = strtolower($value);
        $extractedSku = null;
        $strippedName = null;
        if (preg_match('/^(.*?)\s*\(([^()]+)\)$/', $value, $matches)) {
            $strippedName = strtolower($this->collapseSpaces($matches[1]));
            $extractedSku = strtolower($this->collapseSpaces($matches[2]));
        }

        $products = Product::all(['id', 'name', 'sku', 'status', 'price', 'gst_percentage']);
        foreach ($products as $product) {
            $pName = strtolower($this->collapseSpaces((string) $product->name));
            $pSku = strtolower($this->collapseSpaces((string) $product->sku));

            if ($needle === $pName || ($pSku !== '' && $needle === $pSku)) {
                return $product;
            }
            if ($extractedSku !== null && $pSku !== '' && $extractedSku === $pSku) {
                return $product;
            }
            if ($strippedName !== null && $strippedName === $pName) {
                return $product;
            }
        }

        return null;
    }

    public function resolveVariation(Product $product, $value): ProductVariation|false|null
    {
        $value = $this->collapseSpaces((string) $value);
        $activeVariations = $product->variations()->where('status', 'active')->orderBy('id')->get();

        if ($value === '') {
            return $activeVariations->count() > 1 ? false : $activeVariations->first();
        }

        $needle = strtolower($value);
        $normalizedNeedle = $this->normalizePackSize($value);
        $numericNeedle = $this->extractNumericPack($normalizedNeedle);

        foreach ($activeVariations as $variation) {
            $vSku = strtolower($this->collapseSpaces((string) $variation->sku));
            $vAttr = strtolower($this->collapseSpaces((string) $variation->attr_val));
            if ($needle === $vSku || $needle === $vAttr) {
                return $variation;
            }
        }

        foreach ($activeVariations as $variation) {
            $attrNormalized = $this->normalizePackSize((string) $variation->attr_val);
            $netNormalized = $variation->net_qty !== null
                ? $this->normalizePackSize(rtrim(rtrim(number_format((float) $variation->net_qty, 3, '.', ''), '0'), '.') . ($variation->net_unit ?: 'g'))
                : '';

            if ($normalizedNeedle !== '' && ($normalizedNeedle === $attrNormalized || ($netNormalized !== '' && $normalizedNeedle === $netNormalized))) {
                return $variation;
            }
        }

        if ($numericNeedle !== null) {
            $numericMatches = $activeVariations->filter(function (ProductVariation $variation) use ($numericNeedle) {
                $attrNum = $this->extractNumericPack($this->normalizePackSize((string) $variation->attr_val));
                return $attrNum !== null && $attrNum === $numericNeedle;
            });

            if ($numericMatches->count() === 1) {
                return $numericMatches->first();
            }
        }

        return false;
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

        $headers = [
            'vendor_name',
            'vendor_invoice_no',
            'invoice_date',
            'received_date',
            'inward_freight_charge',
            'inward_handling_charge',
            'payment_status',
            'notes',
            'product',
            'packaging',
            'batch_number',
            'mfg_date',
            'expiry_date',
            'received_qty',
            'accepted_qty',
            'purchase_rate',
            'mrp',
            'gst_rate',
        ];

        $sampleVendor = Vendor::where('is_active', true)->orderBy('id')->first();
        $vendorName = $sampleVendor ? $sampleVendor->name : 'Organic Farms';

        $activeProducts = Product::where('status', 'active')
            ->with(['variations' => fn ($q) => $q->where('status', 'active')->orderBy('id')])
            ->orderBy('id')
            ->get();

        $p1 = $activeProducts->first();
        $p1Name = $p1 ? $p1->name : 'Basmati Rice';
        $p1Var = $p1 && $p1->variations->isNotEmpty() ? $p1->variations->first()->attr_val : '';
        $p1Mrp = $p1 && $p1->variations->isNotEmpty() ? (float) $p1->variations->first()->price : (float) ($p1->price ?? 150.00);
        $p1Gst = (string) ($p1?->gst_percentage !== null ? rtrim(rtrim(number_format((float) $p1->gst_percentage, 2, '.', ''), '0'), '.') : '5');

        $p2 = $activeProducts->skip(1)->first() ?: $p1;
        $p2Name = $p2 ? $p2->name : 'Tuar Dal';
        $p2Var = $p2 && $p2->variations->isNotEmpty() ? $p2->variations->first()->attr_val : '';
        $p2Mrp = $p2 && $p2->variations->isNotEmpty() ? (float) $p2->variations->first()->price : (float) ($p2->price ?? 180.00);
        $p2Gst = (string) ($p2?->gst_percentage !== null ? rtrim(rtrim(number_format((float) $p2->gst_percentage, 2, '.', ''), '0'), '.') : '5');

        $invNo = GoodsReceivedNote::generateVendorInvoiceNumber();
        $today = date('Y-m-d');
        $nextYear = date('Y-m-d', strtotime('+1 year'));

        $sampleRows = [
            [
                'vendor_name' => $vendorName,
                'vendor_invoice_no' => $invNo,
                'invoice_date' => $today,
                'received_date' => $today,
                'inward_freight_charge' => '0.00',
                'inward_handling_charge' => '0.00',
                'payment_status' => 'unpaid',
                'notes' => 'Received in good condition',
                'product' => $p1Name,
                'packaging' => $p1Var,
                'batch_number' => 'B-' . date('ymd') . '-01',
                'mfg_date' => $today,
                'expiry_date' => $nextYear,
                'received_qty' => '10',
                'accepted_qty' => '10',
                'purchase_rate' => '100.00',
                'mrp' => number_format($p1Mrp, 2, '.', ''),
                'gst_rate' => $p1Gst,
            ],
            [
                'vendor_name' => $vendorName,
                'vendor_invoice_no' => $invNo,
                'invoice_date' => $today,
                'received_date' => $today,
                'inward_freight_charge' => '0.00',
                'inward_handling_charge' => '0.00',
                'payment_status' => 'unpaid',
                'notes' => 'Received in good condition',
                'product' => $p2Name,
                'packaging' => $p2Var,
                'batch_number' => 'B-' . date('ymd') . '-02',
                'mfg_date' => $today,
                'expiry_date' => $nextYear,
                'received_qty' => '15',
                'accepted_qty' => '15',
                'purchase_rate' => '120.00',
                'mrp' => number_format($p2Mrp, 2, '.', ''),
                'gst_rate' => $p2Gst,
            ],
        ];

        $cols = count($headers);
        $lastColLetter = $this->columnLetter($cols - 1);

        $tableXml = '<?xml version="1.0" encoding="utf-8"?><x:table id="1" name="InwardStockTemplate" displayName="InwardStockTemplate" ref="A1:' . $lastColLetter . (count($sampleRows) + 1) . '" headerRowCount="1" totalsRowCount="0" totalsRowShown="0" xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><x:tableColumns count="' . $cols . '">';
        foreach ($headers as $idx => $h) {
            $tableXml .= '<x:tableColumn id="' . ($idx + 1) . '" name="' . htmlspecialchars($h, ENT_QUOTES | ENT_XML1) . '" />';
        }
        $tableXml .= '</x:tableColumns><x:tableStyleInfo name="TableStyleMedium2" showFirstColumn="0" showLastColumn="0" showRowStripes="1" showColumnStripes="0" /></x:table>';

        $sheetXml = $this->buildWorksheetXml($headers, $sampleRows, true);

        $refHeaders = ['Type', 'Vendor Name', 'Company Name', 'Product Name', 'Product SKU', 'Packaging / Size', 'Current MRP', 'GST %'];
        $refRows = [];
        foreach (Vendor::where('is_active', true)->orderBy('name')->get() as $vendor) {
            $refRows[] = [
                'Type' => 'Vendor',
                'Vendor Name' => (string) $vendor->name,
                'Company Name' => (string) ($vendor->company_name ?? ''),
                'Product Name' => '',
                'Product SKU' => '',
                'Packaging / Size' => '',
                'Current MRP' => '',
                'GST %' => '',
            ];
        }
        foreach ($activeProducts as $product) {
            $gst = $product->gst_percentage !== null
                ? rtrim(rtrim(number_format((float) $product->gst_percentage, 2, '.', ''), '0'), '.')
                : '0';

            if ($product->variations->isEmpty()) {
                $refRows[] = [
                    'Type' => 'Product',
                    'Vendor Name' => '',
                    'Company Name' => '',
                    'Product Name' => (string) $product->name,
                    'Product SKU' => (string) ($product->sku ?? ''),
                    'Packaging / Size' => '(Default / leave blank)',
                    'Current MRP' => number_format((float) $product->price, 2, '.', ''),
                    'GST %' => $gst,
                ];
            } else {
                foreach ($product->variations as $variation) {
                    $refRows[] = [
                        'Type' => 'Product',
                        'Vendor Name' => '',
                        'Company Name' => '',
                        'Product Name' => (string) $product->name,
                        'Product SKU' => (string) ($variation->sku ?: $product->sku ?? ''),
                        'Packaging / Size' => (string) $variation->attr_val,
                        'Current MRP' => number_format((float) $variation->price, 2, '.', ''),
                        'GST %' => $gst,
                    ];
                }
            }
        }
        $sheet2Xml = $this->buildWorksheetXml($refHeaders, $refRows, false);

        $sheetRelsXml = '<?xml version="1.0" encoding="utf-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/table" Target="../tables/table1.xml" /></Relationships>';
        $workbookXml = '<?xml version="1.0" encoding="utf-8"?><x:workbook xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><x:sheets><x:sheet name="Inward Stock" sheetId="1" state="visible" r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" /><x:sheet name="Reference Guide" sheetId="2" state="visible" r:id="rId2" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" /></x:sheets></x:workbook>';
        $workbookRelsXml = '<?xml version="1.0" encoding="utf-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml" /><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml" /><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml" /><Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml" /></Relationships>';
        $contentTypesXml = '<?xml version="1.0" encoding="utf-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml" /><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml" /><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml" /><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml" /><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml" /><Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml" /><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml" /><Override PartName="/xl/tables/table1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.table+xml" /></Types>';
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
            $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);
            $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $sheetRelsXml);
            $zip->addFromString('xl/tables/table1.xml', $tableXml);
            $zip->close();
        }

        return $targetPath;
    }

    private function groupRows(array $rows): array
    {
        $groups = [];
        $currentGroup = null;
        $lastVendor = null;
        $groupSeq = 0;

        foreach ($rows as $row) {
            $data = $row['data'];
            $grnGroupCol = $this->pick($data, ['grn_group']);
            if (str_starts_with(strtoupper($grnGroupCol), 'EXAMPLE')) {
                continue;
            }

            $vendorVal = $this->pick($data, ['vendor_name', 'vendor', 'supplier', 'supplier_name', 'vendor_id']);
            $invoiceVal = $this->pick($data, ['vendor_invoice_no', 'vendor_invoice_bill_no', 'invoice_no', 'invoice_number', 'bill_no', 'bill_number']);
            $productVal = $this->pick($data, ['product', 'product_name', 'product_sku', 'sku', 'item', 'item_name']);

            // Ignore completely empty trailing rows
            if ($productVal === '' && $vendorVal === '' && $invoiceVal === '') {
                continue;
            }

            if ($grnGroupCol !== '') {
                $groupKey = 'grp_' . $grnGroupCol;
            } elseif ($invoiceVal !== '') {
                $groupKey = 'inv_' . ($vendorVal !== '' ? strtolower($vendorVal) . '_' : '') . strtolower($invoiceVal);
            } else {
                if ($vendorVal !== '' && $lastVendor !== null && strtolower($vendorVal) !== strtolower($lastVendor)) {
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

        return $groups;
    }

    private function buildLineItem(array $data, int $line, array &$errors): ?array
    {
        $productVal = $this->pick($data, ['product', 'product_name', 'product_sku', 'sku', 'item', 'item_name']);
        if ($productVal === '') {
            $errors[] = "Row {$line}: Product name or SKU is required.";
            return null;
        }

        $product = $this->resolveProduct($productVal);
        if (! $product) {
            $errors[] = "Row {$line}: Product '{$productVal}' was not found. Check Sheet 2 (Reference Guide) for exact product names or SKUs.";
            return null;
        }

        $pkgVal = $this->pick($data, ['packaging', 'packaging_size', 'package', 'package_size', 'pack_size', 'size', 'variation', 'variation_sku', 'variant', 'weight']);
        $variation = $this->resolveVariation($product, $pkgVal);
        if ($variation === false) {
            $activePackages = $product->variations()->where('status', 'active')->pluck('attr_val')->filter()->implode(', ');
            $pkgList = $activePackages ? " (active options: {$activePackages})" : '';
            $errors[] = "Row {$line}: Packaging '{$pkgVal}' did not match '{$product->name}'{$pkgList}.";
            return null;
        }

        $receivedRaw = $this->pick($data, [
            'received_qty', 'recv_qty', 'received_quantity', 'receive_qty',
            'inward_qty', 'total_qty', 'quantity', 'quantity_packets', 'qty', 'units', 'stock', 'pcs', 'count',
        ]);
        $acceptedRaw = $this->pick($data, [
            'accepted_qty', 'accept_qty', 'accepted_quantity', 'accept_quantity',
        ]);

        $receivedQty = $receivedRaw !== '' ? $this->parseInteger($receivedRaw) : null;
        $acceptedQty = $acceptedRaw !== '' ? $this->parseInteger($acceptedRaw) : null;

        if (($receivedQty === null || $receivedQty === 0) && $acceptedQty !== null && $acceptedQty > 0) {
            $receivedQty = $acceptedQty;
        }
        if ($acceptedQty === null && $receivedQty !== null) {
            $acceptedQty = $receivedQty;
        }

        $receivedQty = $receivedQty ?? 0;
        $acceptedQty = $acceptedQty ?? 0;

        if ($receivedQty < 1 || $acceptedQty < 0 || $acceptedQty > $receivedQty) {
            $errors[] = "Row {$line}: Received Qty ({$receivedQty}) must be at least 1 and Accepted Qty ({$acceptedQty}) must be between 0 and Received Qty.";
            return null;
        }

        $batchNumber = $this->pick($data, ['batch_number', 'batch_no', 'batch']);
        if ($batchNumber === '') {
            $batchNumber = 'B-' . date('ymd') . '-' . str_pad((string) $line, 2, '0', STR_PAD_LEFT);
        }

        $rateRaw = $this->pick($data, ['purchase_rate', 'unit_purchase_price', 'purchase_price', 'cost_price', 'rate', 'price']);
        $purchaseRate = $this->parseDecimal($rateRaw);
        if ($purchaseRate === null || $purchaseRate < 0) {
            $errors[] = "Row {$line}: Purchase Rate ('{$rateRaw}') must be a valid non-negative number.";
            return null;
        }

        $mrpRaw = $this->pick($data, ['mrp', 'retail_price', 'selling_price', 'sales_price']);
        $parsedMrp = $this->parseDecimal($mrpRaw);
        if ($parsedMrp !== null && $parsedMrp > 0) {
            $mrp = $parsedMrp;
        } else {
            $mrp = $variation ? (float) $variation->price : (float) $product->price;
        }

        $taxRateRaw = $this->pick($data, ['gst_rate', 'tax_rate', 'cp_gst', 'gst', 'tax']);
        if ($taxRateRaw === '') {
            $taxRate = (float) ($product->gst_percentage ?? 0);
        } else {
            $parsedTax = $this->parseDecimal($taxRateRaw);
            $taxRate = $parsedTax !== null ? max($parsedTax, 0.0) : 0.0;
        }

        $mfgDate = $this->parseDate($this->pick($data, ['mfg_date', 'manufacturing_date', 'mfg'])) ?: date('Y-m-d');
        $expiryDate = $this->parseDate($this->pick($data, ['expiry_date', 'exp_date', 'expiry']))
            ?: date('Y-m-d', strtotime('+1 year', strtotime($mfgDate)));
        $rejectionReason = $this->pick($data, ['rejection_reason']) ?: null;

        return [
            'product_id' => $product->id,
            'product_variation_id' => $variation?->id,
            'received_qty' => $receivedQty,
            'accepted_qty' => $acceptedQty,
            'rejected_qty' => max($receivedQty - $acceptedQty, 0),
            'batch_number' => $batchNumber,
            'mfg_date' => $mfgDate,
            'expiry_date' => $expiryDate,
            'unit_purchase_price' => $purchaseRate,
            'mrp' => $mrp,
            'tax_rate' => $taxRate,
            'rejection_reason' => $rejectionReason,
        ];
    }

    private function buildWorksheetXml(array $headers, array $rows, bool $withTable): string
    {
        $cols = count($headers);
        $sheetXml = '<?xml version="1.0" encoding="utf-8"?><x:worksheet xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $sheetXml .= '<x:sheetViews><x:sheetView showGridLines="1" workbookViewId="0"><x:pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen" /></x:sheetView></x:sheetViews>';
        $sheetXml .= '<x:sheetFormatPr defaultRowHeight="18" />';
        $sheetXml .= '<x:cols>';
        for ($i = 1; $i <= $cols; $i++) {
            $sheetXml .= '<x:col min="' . $i . '" max="' . $i . '" width="22" hidden="0" customWidth="1" />';
        }
        $sheetXml .= '</x:cols>';
        $sheetXml .= '<x:sheetData>';

        $sheetXml .= '<x:row r="1" ht="34" customHeight="1">';
        foreach ($headers as $idx => $h) {
            $colLetter = $this->columnLetter($idx);
            $sheetXml .= '<x:c r="' . $colLetter . '1" s="6" t="str"><x:v>' . htmlspecialchars((string) $h, ENT_QUOTES | ENT_XML1) . '</x:v></x:c>';
        }
        $sheetXml .= '</x:row>';

        $numericCols = [
            'inward_freight_charge',
            'inward_handling_charge',
            'received_qty',
            'accepted_qty',
            'purchase_rate',
            'mrp',
            'gst_rate',
            'Current MRP',
            'GST %',
        ];

        foreach ($rows as $rowIdx => $row) {
            $rNum = $rowIdx + 2;
            $sheetXml .= '<x:row r="' . $rNum . '" ht="22" customHeight="1">';
            foreach ($headers as $colIdx => $h) {
                $colLetter = $this->columnLetter($colIdx);
                $val = (string) ($row[$h] ?? '');
                if ($val !== '' && in_array($h, $numericCols, true) && is_numeric($val)) {
                    $sheetXml .= '<x:c r="' . $colLetter . $rNum . '" s="9"><x:v>' . $val . '</x:v></x:c>';
                } else {
                    $sheetXml .= '<x:c r="' . $colLetter . $rNum . '" s="9" t="str"><x:v>' . htmlspecialchars($val, ENT_QUOTES | ENT_XML1) . '</x:v></x:c>';
                }
            }
            $sheetXml .= '</x:row>';
        }

        $sheetXml .= '</x:sheetData>';
        $sheetXml .= '<x:pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3" />';
        if ($withTable) {
            $sheetXml .= '<x:tableParts count="1"><x:tablePart r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" /></x:tableParts>';
        }
        $sheetXml .= '</x:worksheet>';

        return $sheetXml;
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
            'file' => 'Upload an .xlsx Excel file or a UTF-8 .csv file. Legacy .xls files are not supported.',
        ]);
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'The uploaded CSV file could not be opened.']);
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            return [];
        }

        $delimiter = ',';
        if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        } elseif (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
            $delimiter = "\t";
        }
        rewind($handle);

        $headers = [];
        $rows = [];
        $line = 0;

        while (($values = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if ($values === [null] || empty(array_filter($values, fn ($v) => trim((string) $v) !== ''))) {
                continue;
            }
            if (empty($headers)) {
                $headers = $this->normalizeHeaders($values);
                continue;
            }
            $rows[] = ['line' => $line, 'data' => $this->rowData($headers, $values)];
        }

        fclose($handle);
        return $rows;
    }

    private function readXlsx(string $path): array
    {
        $entries = $this->readZipEntries($path);
        $sharedStrings = isset($entries['xl/sharedStrings.xml'])
            ? $this->parseSharedStrings($entries['xl/sharedStrings.xml'])
            : [];

        $sheetPath = $this->resolveFirstWorksheetPath($entries);
        $sheetXml = $entries[$sheetPath] ?? null;
        if ($sheetXml === null) {
            throw ValidationException::withMessages(['file' => 'The uploaded XLSX does not contain a readable worksheet.']);
        }

        $dom = new DOMDocument();
        if (! @$dom->loadXML($sheetXml)) {
            throw ValidationException::withMessages(['file' => 'The uploaded XLSX worksheet XML is invalid.']);
        }

        $xpath = new DOMXPath($dom);
        $rowNodes = $xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]');
        if ($rowNodes === false) {
            return [];
        }

        $rows = [];
        $headers = [];
        $seqRow = 0;

        foreach ($rowNodes as $rowNode) {
            if (! $rowNode instanceof DOMElement) {
                continue;
            }
            $seqRow++;
            $rAttr = $rowNode->getAttribute('r');
            $rowNumber = is_numeric($rAttr) ? (int) $rAttr : $seqRow;

            $values = [];
            $seqCol = 0;
            foreach ($rowNode->childNodes as $cellNode) {
                if (! $cellNode instanceof DOMElement || $cellNode->localName !== 'c') {
                    continue;
                }

                $ref = $cellNode->getAttribute('r');
                $colIndex = $ref !== ''
                    ? $this->columnNumber(preg_replace('/\d+/', '', strtoupper($ref)))
                    : $seqCol;
                $seqCol = $colIndex + 1;

                $values[$colIndex] = $this->extractCellValue($cellNode, $sharedStrings);
            }

            if (empty(array_filter($values, fn ($v) => trim((string) $v) !== ''))) {
                continue;
            }

            if (empty($headers)) {
                $lastHeaderColumn = max(array_keys($values));
                $headers = $this->normalizeHeaders($this->orderedValues($values, $lastHeaderColumn));
                continue;
            }

            $rows[] = [
                'line' => $rowNumber,
                'data' => $this->rowData($headers, $this->orderedValues($values, count($headers) - 1)),
            ];
        }

        return $rows;
    }

    private function resolveFirstWorksheetPath(array $entries): string
    {
        if (isset($entries['xl/workbook.xml'], $entries['xl/_rels/workbook.xml.rels'])) {
            $wbDom = new DOMDocument();
            $relsDom = new DOMDocument();

            if (@$wbDom->loadXML($entries['xl/workbook.xml']) && @$relsDom->loadXML($entries['xl/_rels/workbook.xml.rels'])) {
                $wbXpath = new DOMXPath($wbDom);
                $sheetNode = $wbXpath->query('//*[local-name()="sheets"]/*[local-name()="sheet"]')->item(0);

                if ($sheetNode instanceof DOMElement) {
                    $rId = $sheetNode->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')
                        ?: $sheetNode->getAttribute('r:id');

                    if ($rId !== '') {
                        $relsXpath = new DOMXPath($relsDom);
                        foreach ($relsXpath->query('//*[local-name()="Relationship"]') as $relNode) {
                            if ($relNode instanceof DOMElement && $relNode->getAttribute('Id') === $rId) {
                                $target = ltrim($relNode->getAttribute('Target'), '/');
                                $candidate = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                                if (isset($entries[$candidate])) {
                                    return $candidate;
                                }
                            }
                        }
                    }
                }
            }
        }

        if (isset($entries['xl/worksheets/sheet1.xml'])) {
            return 'xl/worksheets/sheet1.xml';
        }

        foreach (array_keys($entries) as $name) {
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                return $name;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function parseSharedStrings(string $xml): array
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml)) {
            return [];
        }

        $xpath = new DOMXPath($dom);
        $strings = [];

        foreach ($xpath->query('//*[local-name()="si"]') as $siNode) {
            if (! $siNode instanceof DOMElement) {
                continue;
            }
            $parts = [];
            foreach ($siNode->childNodes as $child) {
                if (! $child instanceof DOMElement) {
                    continue;
                }
                if ($child->localName === 't') {
                    $parts[] = $child->textContent;
                } elseif ($child->localName === 'r') {
                    foreach ($child->childNodes as $rChild) {
                        if ($rChild instanceof DOMElement && $rChild->localName === 't') {
                            $parts[] = $rChild->textContent;
                        }
                    }
                }
            }
            $strings[] = implode('', $parts);
        }

        return $strings;
    }

    private function extractCellValue(DOMElement $cellNode, array $sharedStrings): string
    {
        $type = $cellNode->getAttribute('t');

        if ($type === 'inlineStr') {
            $parts = [];
            foreach ($cellNode->getElementsByTagName('*') as $el) {
                if ($el->localName === 't') {
                    $parts[] = $el->textContent;
                }
            }
            return implode('', $parts);
        }

        $raw = '';
        foreach ($cellNode->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'v') {
                $raw = $child->textContent;
                break;
            }
        }

        if ($type === 's') {
            $idx = is_numeric($raw) ? (int) $raw : -1;
            return $sharedStrings[$idx] ?? '';
        }

        if ($type === 'b') {
            return $raw === '1' ? 'true' : 'false';
        }

        return $raw;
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

    private function normalizeHeaders(array $rawHeaders): array
    {
        $headers = array_map(fn ($h) => $this->header($h), $rawHeaders);
        while (! empty($headers) && end($headers) === '') {
            array_pop($headers);
        }
        return $headers;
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
            if ($header === '') {
                continue;
            }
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

    private function columnLetter(int $index): string
    {
        $letter = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $num = intdiv($num - 1, 26);
        }
        return $letter;
    }

    private function pick(array $data, array $keys, string $default = ''): string
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                $val = trim((string) $data[$key]);
                if ($val !== '') {
                    return $val;
                }
            }
        }
        return $default;
    }

    private function firstNonEmptyValue(array $groupRows, array $keys): string
    {
        foreach ($groupRows as $row) {
            $val = $this->pick($row['data'], $keys);
            if ($val !== '') {
                return $val;
            }
        }
        return '';
    }

    private function normalizePaymentStatus(string $value): ?string
    {
        $normalized = strtolower($this->collapseSpaces(str_replace(['_', '-'], ' ', $value)));
        return match ($normalized) {
            '', 'unpaid', 'not paid', 'pending', 'due', 'no', '0', 'false' => 'unpaid',
            'paid', 'settled', 'yes', '1', 'true' => 'paid',
            default => null,
        };
    }

    private function nextVendorInvoiceNumber(int $offset): string
    {
        $base = GoodsReceivedNote::generateVendorInvoiceNumber();
        if ($offset === 0) {
            return $base;
        }
        $lastDash = strrpos($base, '-');
        if ($lastDash === false) {
            return $base . '-' . ($offset + 1);
        }
        $prefix = substr($base, 0, $lastDash + 1);
        $seq = (int) substr($base, $lastDash + 1) + $offset;
        return $prefix . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
    }

    private function collapseSpaces(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }

    private function normalizePackSize(string $value): string
    {
        $s = strtolower((string) preg_replace('/\s+/', '', $value));
        $s = str_replace(['grams', 'gram', 'gms', 'gm'], 'g', $s);
        $s = str_replace(['kilograms', 'kilogram', 'kgs'], 'kg', $s);
        $s = str_replace(['milliliters', 'millilitres', 'ml'], 'ml', $s);
        $s = str_replace(['liters', 'litres', 'ltrs', 'ltr'], 'l', $s);
        return $s;
    }

    private function extractNumericPack(string $normalized): ?string
    {
        return preg_match('/^(\d+(?:\.\d+)?)(?:g|kg|ml|l|pcs|pc|pack)?$/', $normalized, $m) ? $m[1] : null;
    }

    private function parseInteger(string $value): ?int
    {
        $clean = str_replace([','], '', trim($value));
        if (is_numeric($clean)) {
            return (int) round((float) $clean);
        }
        if (preg_match('/^(\d+(?:\.\d+)?)\s*(?:pcs|pc|units|unit|nos|no|qty|pkt|pkts|packs|pack)?$/i', $clean, $m)) {
            return (int) round((float) $m[1]);
        }
        return null;
    }

    private function parseDecimal(string $value): ?float
    {
        $clean = trim(str_replace(['₹', '$', '%', ',', ' '], '', $value));
        $clean = preg_replace('/^(?:rs\.?|inr)\s*/i', '', $clean);
        return is_numeric($clean) ? (float) $clean : null;
    }

    private function parseDate($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (is_numeric($value) && (float) $value > 20000) {
            return date('Y-m-d', strtotime('1899-12-30 +' . (int) $value . ' days'));
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d', 'm/d/Y'] as $format) {
            $dt = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($dt !== false && $dt->format($format) === $value) {
                return $dt->format('Y-m-d');
            }
        }

        $timestamp = strtotime($value);
        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }
}
