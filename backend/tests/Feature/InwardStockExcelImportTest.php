<?php

namespace Tests\Feature;

use App\Models\GoodsReceivedItem;
use App\Models\GoodsReceivedNote;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductVariation;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Services\InwardStockImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class InwardStockExcelImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::create(['name' => 'Super Admin', 'slug' => 'super-admin']);
        $this->admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin-inward-import@example.com',
            'password' => bcrypt('password123'),
            'role_id' => $adminRole->id,
            'status' => 'active',
        ]);
    }

    public function test_inward_template_download_contains_exact_seventeen_columns(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.inward.importTemplate'));
        $response->assertOk();

        $path = $response->getFile()->getPathname();
        $uploaded = new UploadedFile(
            $path,
            'template.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $rows = app(InwardStockImportService::class)->readSpreadsheetRows($uploaded);
        $this->assertNotEmpty($rows);

        $expectedHeaders = [
            'product_name',
            'category',
            'vendor_name',
            'hsn_code',
            'packaging_size',
            'sku',
            'quantity_packets',
            'cost_price',
            'cp_gst',
            'cp_gst_amount',
            'total_cost_price',
            'sales_price',
            'sp_gst',
            'sp_gst_amount',
            'total_sales_price',
            'shelf_life',
            'packaging_type',
        ];

        $this->assertSame($expectedHeaders, array_keys($rows[0]['data']));
    }

    public function test_importing_original_excel_format_creates_grn_products_and_exact_quantities(): void
    {
        $xlsxPath = base_path('../prakruti-original-inward-stock.xlsx');
        $this->assertFileExists($xlsxPath);

        $uploaded = new UploadedFile(
            $xlsxPath,
            'prakruti-original-inward-stock.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $res = $this->actingAs($this->admin)->post(route('admin.inward.importStore'), [
            'file' => $uploaded,
        ]);

        $res->assertRedirect(route('admin.inward.index'));
        $res->assertSessionHas('success');

        $this->assertSame(1, GoodsReceivedNote::count());
        $this->assertSame(58, GoodsReceivedItem::count());
        $this->assertSame(58, ProductBatch::count());
        $this->assertSame(37, Product::count());
        $this->assertSame(58, ProductVariation::count());

        $vendor = Vendor::where('name', 'OFB')->first();
        $this->assertNotNull($vendor);

        $kala500 = ProductVariation::where('sku', 'PRK-CRP-DEC-500G')->first();
        $kala1kg = ProductVariation::where('sku', 'PRK-CRP-DEC-1KG')->first();
        $this->assertNotNull($kala500);
        $this->assertNotNull($kala1kg);
        $this->assertSame($kala500->product_id, $kala1kg->product_id);
        $this->assertSame(100, (int) $kala500->stock_qty);
        $this->assertSame(50, (int) $kala1kg->stock_qty);
        $this->assertSame(125.0, (float) $kala500->price);
        $this->assertSame(245.0, (float) $kala1kg->price);
        $this->assertSame(150, (int) $kala500->product->stock_qty);

        $chilli500 = ProductVariation::where('sku', 'PRK-SPC-RCP-500G')->first();
        $this->assertNotNull($chilli500);
        $this->assertSame(100, (int) $chilli500->stock_qty);
        $this->assertSame(372.5, (float) $chilli500->price);

        $ragi500 = ProductVariation::where('sku', 'PRK-MLT-RAG-500G')->first();
        $this->assertNotNull($ragi500);
        $this->assertSame(200, (int) $ragi500->stock_qty);
        $this->assertSame(92.5, (float) $ragi500->price);

        $grn = GoodsReceivedNote::first();
        $this->assertSame(58, $grn->items()->count());
        $this->assertSame(12400, (int) $grn->items()->sum('accepted_qty'));
        $this->assertEqualsWithDelta(1536675.00, (float) $grn->total_items_taxable, 0.01);
    }
}
