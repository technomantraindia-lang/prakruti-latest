<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\GoodsReceivedNote;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Services\InwardStockImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class InwardStockImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Vendor $vendor;

    private Product $product;

    private ProductVariation $variation;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'Super Admin'], ['guard_name' => 'web']);
        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@prakruti.test',
            'password' => bcrypt('password123'),
            'role_id' => $role->id,
            'status' => 'active',
        ]);

        $this->vendor = Vendor::create([
            'name' => 'dhruv  parekh',
            'company_name' => 'abcd masala',
            'state' => 'Gujarat',
            'state_code' => '24',
            'payment_terms_days' => 30,
            'is_active' => true,
        ]);

        $category = Category::create([
            'name' => 'Cereal & Pulses',
            'slug' => 'cereal-pulses',
            'status' => 'active',
        ]);

        $this->product = Product::create([
            'name' => 'Masoor Dal / Pink Lentil Split',
            'slug' => 'masoor-dal',
            'sku' => 'PRK-001',
            'category_id' => $category->id,
            'price' => 120.00,
            'gst_percentage' => 5.00,
            'stock_qty' => 10,
            'status' => 'active',
        ]);

        $this->variation = ProductVariation::create([
            'product_id' => $this->product->id,
            'sku' => 'PRK-001-500',
            'attr_name' => 'Weight',
            'attr_val' => '500',
            'price' => 120.00,
            'stock_qty' => 10,
            'status' => 'active',
        ]);
    }

    public function test_import_succeeds_when_payment_status_column_is_missing(): void
    {
        $xlsxPath = $this->createXlsxFile([
            ['vendor_name', 'product', 'packaging', 'received_qty', 'purchase_rate'],
            ['dhruv parekh', 'Masoor Dal / Pink Lentil Split', '500g', '25', '₹95.50'],
        ]);

        $file = new UploadedFile($xlsxPath, 'inward.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        /** @var InwardStockImportService $service */
        $service = app(InwardStockImportService::class);
        $count = $service->import($file, $this->admin);

        $this->assertSame(1, $count);
        $grn = GoodsReceivedNote::first();
        $this->assertNotNull($grn);
        $this->assertSame('unpaid', $grn->payment_status);
        $this->assertSame(35, $this->variation->fresh()->stock_qty);
        @unlink($xlsxPath);
    }

    public function test_import_controller_supports_minimal_excel_with_default_vendor_and_payment_status(): void
    {
        $csvContent = implode("\n", [
            'Product,Packaging,Received Quantity,Purchase Rate,GST %,Mfg Date,Expiry Date',
            '"Masoor Dal / Pink Lentil Split (PRK-001)",500 gms,12 pcs,"1,05.00",5%,07/12/2026,07/12/2027',
        ]);

        $file = UploadedFile::fake()->createWithContent('simple-inward.csv', $csvContent);

        $response = $this->actingAs($this->admin)->post(route('admin.inward.importStore'), [
            'file' => $file,
            'default_vendor_id' => $this->vendor->id,
            'default_payment_status' => 'paid',
        ]);

        $response->assertRedirect(route('admin.inward.index'));
        $response->assertSessionHas('success');

        $grn = GoodsReceivedNote::first();
        $this->assertNotNull($grn);
        $this->assertSame($this->vendor->id, $grn->vendor_id);
        $this->assertSame('paid', $grn->payment_status);
        $this->assertSame('2026-12-07', $grn->items()->first()->mfg_date->format('Y-m-d'));
        $this->assertSame(22, $this->variation->fresh()->stock_qty);
    }

    public function test_generated_template_has_reference_sheet_and_imports_cleanly(): void
    {
        /** @var InwardStockImportService $service */
        $service = app(InwardStockImportService::class);
        $templatePath = $service->generateTemplateFile(storage_path('app/templates/test-inward-template.xlsx'));

        $this->assertFileExists($templatePath);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($templatePath) === true);
        $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet1.xml'));
        $sheet2 = $zip->getFromName('xl/worksheets/sheet2.xml');
        $this->assertNotFalse($sheet2);
        $this->assertStringContainsString('Masoor Dal', $sheet2);
        $this->assertStringContainsString('dhruv  parekh', $sheet2);
        $zip->close();

        $file = new UploadedFile($templatePath, 'prakruti-inward-stock-import-template.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $count = $service->import($file, $this->admin);

        $this->assertSame(1, $count);
        $this->assertSame(35, $this->variation->fresh()->stock_qty);
        @unlink($templatePath);
    }

    public function test_multiple_groups_without_invoice_number_get_unique_invoice_numbers(): void
    {
        $vendor2 = Vendor::create([
            'name' => 'Second Vendor',
            'company_name' => 'Second Co',
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'vendor_name,product,packaging,received_qty,purchase_rate',
            'dhruv parekh,PRK-001,500,5,100',
            'Second Vendor,PRK-001,500,8,105',
        ]);

        $file = UploadedFile::fake()->createWithContent('multi-vendor.csv', $csvContent);

        /** @var InwardStockImportService $service */
        $service = app(InwardStockImportService::class);
        $count = $service->import($file, $this->admin);

        $this->assertSame(2, $count);
        $invoices = GoodsReceivedNote::orderBy('id')->pluck('vendor_invoice_no')->all();
        $this->assertCount(2, array_unique($invoices));
        $this->assertSame(23, $this->variation->fresh()->stock_qty);
    }

    public function test_inward_index_and_template_download_endpoints_work(): void
    {
        $indexResponse = $this->actingAs($this->admin)->get(route('admin.inward.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Bulk Inward Excel Upload');
        $indexResponse->assertSee('default_vendor_id');
        $indexResponse->assertSee('default_payment_status');

        $downloadResponse = $this->actingAs($this->admin)->get(route('admin.inward.importTemplate'));
        $downloadResponse->assertOk();
    }

    public function test_inward_import_updates_per_packaging_stock_parent_stock_and_per_packaging_mrp(): void
    {
        $secondVariation = ProductVariation::create([
            'product_id' => $this->product->id,
            'sku' => 'PRK-001-1KG',
            'attr_name' => 'Weight',
            'attr_val' => '1Kg',
            'price' => 230.00,
            'stock_qty' => 5,
            'status' => 'active',
        ]);

        $csvContent = implode("\n", [
            'vendor_name,product,packaging,received_qty,accepted_qty,purchase_rate,mrp',
            'Dhruv Parekh,Masoor Dal / Pink Lentil Split,500,15,15,95,135.00',
            'Dhruv Parekh,Masoor Dal / Pink Lentil Split,1Kg,10,10,185,255.00',
        ]);

        $file = UploadedFile::fake()->createWithContent('multi-pack-mrp.csv', $csvContent);

        /** @var InwardStockImportService $service */
        $service = app(InwardStockImportService::class);
        $count = $service->import($file, $this->admin);

        $this->assertSame(1, $count);

        // First package (500): stock 10 + 15 = 25, MRP 120 -> 135
        $this->assertSame(25, $this->variation->fresh()->stock_qty);
        $this->assertSame('135.00', (string) $this->variation->fresh()->price);

        // Second package (1Kg): stock 5 + 10 = 15, MRP 230 -> 255
        $this->assertSame(15, $secondVariation->fresh()->stock_qty);
        $this->assertSame('255.00', (string) $secondVariation->fresh()->price);

        // Parent product: total stock = 25 + 15 = 40, price synced to first package MRP (135.00)
        $this->assertSame(40, $this->product->fresh()->stock_qty);
        $this->assertSame('135.00', (string) $this->product->fresh()->price);
    }

    public function test_invalid_rows_return_clear_line_numbered_validation_errors(): void
    {
        $csvContent = implode("\n", [
            'vendor_name,product,received_qty,purchase_rate',
            'dhruv parekh,Nonexistent Product,5,100',
        ]);

        $file = UploadedFile::fake()->createWithContent('bad.csv', $csvContent);

        /** @var InwardStockImportService $service */
        $service = app(InwardStockImportService::class);

        $this->expectException(ValidationException::class);
        $service->import($file, $this->admin);
    }

    private function createXlsxFile(array $rows): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inward-test-' . uniqid() . '.xlsx';

        $sheetXml = '<?xml version="1.0" encoding="utf-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $rIdx => $cells) {
            $rNum = $rIdx + 1;
            $sheetXml .= '<row r="' . $rNum . '">';
            foreach ($cells as $cIdx => $val) {
                $col = chr(65 + $cIdx);
                $sheetXml .= '<c r="' . $col . $rNum . '" t="inlineStr"><is><t>' . htmlspecialchars((string) $val, ENT_QUOTES | ENT_XML1) . '</t></is></c>';
            }
            $sheetXml .= '</row>';
        }
        $sheetXml .= '</sheetData></worksheet>';

        $workbookXml = '<?xml version="1.0" encoding="utf-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/></sheets></workbook>';
        $workbookRels = '<?xml version="1.0" encoding="utf-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';
        $rootRels = '<?xml version="1.0" encoding="utf-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        $contentTypes = '<?xml version="1.0" encoding="utf-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        return $path;
    }
}
