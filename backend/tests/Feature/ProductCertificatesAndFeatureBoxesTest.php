<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\GoodsReceivedNote;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductCertificatesAndFeatureBoxesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['name' => 'Super Admin', 'slug' => 'super-admin']);
        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin-cert@example.com',
            'password' => bcrypt('password123'),
            'role_id' => $role->id,
            'status' => 'active',
        ]);

        $this->category = Category::create([
            'name' => 'Ghee & Oils',
            'slug' => 'ghee-and-oils',
            'status' => 'active',
        ]);
    }

    private function fakePng(string $name): UploadedFile
    {
        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent($name, $pngBinary);
    }

    public function test_admin_can_save_per_pack_certificates_and_custom_feature_boxes_and_api_returns_them(): void
    {
        Storage::fake('public');

        $createResponse = $this->actingAs($this->admin)->get(route('admin.products.create'));
        $createResponse->assertOk()
            ->assertSee('Storefront Feature Highlight Boxes (3 Boxes)')
            ->assertSee('Certificate &amp; Lab Reports (Per Pack Size)', false)
            ->assertDontSee('][sale_price]', false);

        $response = $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'name' => 'Bilona A2 Gir Cow Ghee',
            'category_id' => $this->category->id,
            'status' => 'active',
            'promotional_offer' => [
                'enabled' => '0',
                'is_active' => '0',
            ],
            'packages' => [
                [
                    'label' => '500g pack',
                    'price' => 950,
                    'sale_price' => 500, // Should be ignored when no discount is active
                    'stock_qty' => 20,
                    'status' => 'active',
                ],
                [
                    'label' => '1kg pack',
                    'price' => 1800,
                    'stock_qty' => 15,
                    'status' => 'active',
                ],
            ],
            'gallery' => [
                $this->fakePng('ghee.png'),
            ],
            'product_information' => [
                'feature_boxes' => [
                    ['title' => 'A2 Beta Casein', 'subtitle' => 'Bilona churned curd'],
                    ['title' => 'Grass Fed Cows', 'subtitle' => 'Zero hormones or antibiotics'],
                    ['title' => 'Batch Tested', 'subtitle' => 'FSSAI & NABL verified'],
                ],
            ],
            'certificate_reports' => [
                [
                    'pack_size' => '500g pack',
                    'title' => '500g Lab Purity',
                    'short_desc' => '500g NABL Report',
                ],
                [
                    'pack_size' => '1kg pack',
                    'title' => '1kg Lab Purity',
                    'short_desc' => '1kg NABL Report',
                ],
            ],
            'certificate_reports_file' => [
                0 => $this->fakePng('report-500g.png'),
                1 => $this->fakePng('report-1kg.png'),
            ],
        ]);

        $response->assertRedirect(route('admin.products.index'));

        $product = Product::where('name', 'Bilona A2 Gir Cow Ghee')->with('variations')->firstOrFail();
        $info = $product->product_information;

        $this->assertNull($product->sale_price);
        $this->assertNull($product->variations[0]->sale_price);
        $this->assertNull($product->variations[1]->sale_price);

        $this->assertCount(3, $info['feature_boxes']);
        $this->assertSame('A2 Beta Casein', $info['feature_boxes'][0]['title']);
        $this->assertSame('FSSAI & NABL verified', $info['feature_boxes'][2]['subtitle']);

        $this->assertCount(2, $info['certificate_reports']);
        $this->assertSame('500g pack', $info['certificate_reports'][0]['pack_size']);
        $this->assertSame('1kg pack', $info['certificate_reports'][1]['pack_size']);

        $apiResponse = $this->getJson('/api/v1/products/' . $product->slug);
        $apiResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.price', 950)
            ->assertJsonPath('data.regular_price', 950)
            ->assertJsonPath('data.sale_price', null)
            ->assertJsonPath('data.variations.0.sale_price', null)
            ->assertJsonPath('data.product_information.feature_boxes.0.title', 'A2 Beta Casein')
            ->assertJsonPath('data.product_information.feature_boxes.1.subtitle', 'Zero hormones or antibiotics')
            ->assertJsonPath('data.product_information.certificate_reports.0.pack_size', '500g pack')
            ->assertJsonPath('data.product_information.certificate_reports.1.pack_size', '1kg pack');

        // Verify edit page renders cleanly without manual sale_price input
        $editResponse = $this->actingAs($this->admin)->get(route('admin.products.edit', $product));
        $editResponse->assertOk()
            ->assertSee('Storefront Feature Highlight Boxes (3 Boxes)')
            ->assertSee('Certificate &amp; Lab Reports (Per Pack Size)', false)
            ->assertSee('A2 Beta Casein')
            ->assertDontSee('][sale_price]', false);

        // Enable a 20% promotional discount and verify sale_price is automatically computed
        $updateWithDiscount = $this->actingAs($this->admin)->put(route('admin.products.update', $product), [
            'name' => 'Bilona A2 Gir Cow Ghee',
            'category_id' => $this->category->id,
            'status' => 'active',
            'promotional_offer' => [
                'enabled' => '1',
                'is_active' => '1',
                'title' => '20% Launch Offer',
                'offer_type' => 'percentage',
                'discount_val' => 20,
                'badge_text' => '20% OFF',
            ],
            'packages' => [
                [
                    'id' => $product->variations[0]->id,
                    'label' => '500g pack',
                    'price' => 950,
                    'stock_qty' => 20,
                    'status' => 'active',
                ],
                [
                    'id' => $product->variations[1]->id,
                    'label' => '1kg pack',
                    'price' => 1800,
                    'stock_qty' => 15,
                    'status' => 'active',
                ],
            ],
        ]);
        $updateWithDiscount->assertRedirect(route('admin.products.index', [
            'category_id' => $this->category->id,
            'status' => 'active',
        ]));

        $product->refresh()->load('variations');
        $this->assertEquals(760.00, (float) $product->sale_price);
        $this->assertEquals(760.00, (float) $product->variations[0]->sale_price);
        $this->assertEquals(1440.00, (float) $product->variations[1]->sale_price);

        // Discounts & Delivery page shows only ongoing product offers without an offer-builder form
        $discountsIndex = $this->actingAs($this->admin)->get(route('admin.discounts.index'));
        $discountsIndex->assertOk()
            ->assertSee('Ongoing Product Offers &amp; BOGO Deals', false)
            ->assertSee('Bilona A2 Gir Cow Ghee')
            ->assertSee('20% Launch Offer')
            ->assertSee('20% Off')
            ->assertDontSee('id="addOfferBtn"', false);

        // Saving delivery/bill settings without product_offers preserves existing product_offers
        $discountToggleOff = $this->actingAs($this->admin)->put(route('admin.discounts.update'), [
            'standard_shipping_charge' => 50,
            'free_shipping_min_amount' => 1000,
            'product_offers_enabled' => '0',
        ]);
        $discountToggleOff->assertRedirect(route('admin.discounts.index'));

        $product->refresh()->load('variations');
        $this->assertNull($product->sale_price);
        $this->assertNull($product->variations[0]->sale_price);
        $this->assertNull($product->variations[1]->sale_price);

        // Re-enabling product_offers_enabled restores the saved product offer and sale_price
        $discountToggleOn = $this->actingAs($this->admin)->put(route('admin.discounts.update'), [
            'standard_shipping_charge' => 50,
            'free_shipping_min_amount' => 1000,
            'product_offers_enabled' => '1',
        ]);
        $discountToggleOn->assertRedirect(route('admin.discounts.index'));

        $product->refresh()->load('variations');
        $this->assertEquals(760.00, (float) $product->sale_price);
        $this->assertEquals(760.00, (float) $product->variations[0]->sale_price);
    }

    public function test_admin_can_save_offer_poster_with_title_and_media_only_and_api_serves_media_url(): void
    {
        Storage::fake('public');

        $bannersPage = $this->actingAs($this->admin)->get(route('admin.banners.index'));
        $bannersPage->assertOk()
            ->assertSee('Poster Title *')
            ->assertSee('Poster Image or Video *')
            ->assertDontSee('Redirect Link &amp; Button', false)
            ->assertDontSee('Or paste direct media URL', false);

        $saveResponse = $this->actingAs($this->admin)->post(route('admin.banners.saveOfferPopups'), [
            'popups' => [
                [
                    'id' => 'popup_test_1',
                    'title' => 'Monsoon Special Poster',
                    'is_active' => '1',
                    'media_file' => $this->fakePng('poster.png'),
                ],
                [
                    'id' => 'popup_test_2',
                    'title' => 'Festive Video Poster',
                    'is_active' => '1',
                    'media_file' => UploadedFile::fake()->create('promo.mp4', 100, 'video/mp4'),
                ],
            ],
        ]);

        $saveResponse->assertRedirect(route('admin.banners.index'));

        $apiRes = $this->getJson('/api/v1/offer-popups');
        $apiRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.title', 'Monsoon Special Poster')
            ->assertJsonPath('data.0.media_type', 'image')
            ->assertJsonPath('data.1.title', 'Festive Video Poster')
            ->assertJsonPath('data.1.media_type', 'video');

        $this->assertStringContainsString('/media/popups/', (string) $apiRes->json('data.0.media_url'));
        $this->assertStringContainsString('/media/popups/', (string) $apiRes->json('data.1.media_url'));

        // Submitting invalid offer poster data (e.g. non-image/video file) redirects back and displays global error banner
        $invalidPoster = $this->followingRedirects()
            ->from(route('admin.banners.index'))
            ->actingAs($this->admin)
            ->post(route('admin.banners.saveOfferPopups'), [
                'popups' => [
                    [
                        'id' => 'popup_bad',
                        'title' => 'Invalid File Poster',
                        'is_active' => '1',
                        'media_file' => UploadedFile::fake()->create('document.pdf', 50, 'application/pdf'),
                    ],
                ],
            ]);
        $invalidPoster->assertOk()
            ->assertSee('adminValidationErrorBanner')
            ->assertSee('Offer Poster file must be an image (JPG, PNG, WebP, GIF) or video (MP4, WebM, MOV).');

        // Submitting invalid product fields (e.g. negative package price) displays global error banner with readable field name
        $invalidProduct = $this->followingRedirects()
            ->from(route('admin.products.create'))
            ->actingAs($this->admin)
            ->post(route('admin.products.store'), [
                'name' => 'Bad Price Product',
                'category_id' => $this->category->id,
                'status' => 'active',
                'packages' => [
                    ['label' => '500g pack', 'price' => -10, 'stock_qty' => 5, 'status' => 'active'],
                ],
                'gallery' => [$this->fakePng('ok.png')],
            ]);
        $invalidProduct->assertOk()
            ->assertSee('adminValidationErrorBanner')
            ->assertSee('Package Regular Price');
    }

    public function test_grn_inward_calculates_all_freight_and_landed_charges_into_landed_cost(): void
    {
        $vendor = Vendor::create([
            'name' => 'Ramesh Patel',
            'company_name' => 'Farm Direct Co',
            'gstin' => '24AAACF1234A1Z5',
            'state' => 'Gujarat',
            'state_code' => '24',
            'payment_terms_days' => 15,
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Organic Toor Dal',
            'slug' => 'organic-toor-dal',
            'sku' => 'PRK-TD-01',
            'category_id' => $this->category->id,
            'price' => 220,
            'stock_qty' => 0,
            'status' => 'active',
        ]);

        $createPage = $this->actingAs($this->admin)->get(route('admin.inward.create'));
        $createPage->assertOk()
            ->assertSee('Marketing Charge')
            ->assertSee('Storage Area Price')
            ->assertSee('Monogram / Packaging Charge')
            ->assertSee('Local Charge')
            ->assertSee('Other Cost');

        // Total expenses = 100 + 50 + 80 + 70 + 40 + 60 + 30 + 70 = 500.00
        // Taxable = 50 * 100 = 5000.00, Tax (5%) = 250.00 -> Total Landed = 5750.00
        // Effective unit cost = 100 + (500 / 50) = 110.00
        $storeRes = $this->actingAs($this->admin)->post(route('admin.inward.store'), [
            'vendor_id' => $vendor->id,
            'received_date' => now()->toDateString(),
            'inward_freight_charge' => 100,
            'inward_handling_charge' => 50,
            'marketing_charge' => 80,
            'storage_charge' => 70,
            'monogram_charge' => 40,
            'local_charge' => 60,
            'other_charge' => 30,
            'extra_charges' => [
                ['label' => 'Cold Storage Fee', 'amount' => 70],
            ],
            'payment_status' => 'unpaid',
            'items' => [
                [
                    'product_id' => $product->id,
                    'mrp' => 220,
                    'received_qty' => 50,
                    'accepted_qty' => 50,
                    'batch_number' => 'B-LANDED-01',
                    'unit_purchase_price' => 100,
                    'tax_rate' => 5,
                ],
            ],
        ]);

        $grn = GoodsReceivedNote::latest('id')->firstOrFail();
        $storeRes->assertRedirect(route('admin.inward.show', $grn));

        $this->assertEquals(500.00, $grn->total_landed_expenses);
        $this->assertEquals(5750.00, (float) $grn->total_landed_cost);

        $item = $grn->items()->firstOrFail();
        $this->assertEquals(500.00, (float) $item->allocated_landed_cost);
        $this->assertEquals(110.00, (float) $item->effective_unit_cost);

        $batch = ProductBatch::where('batch_number', 'B-LANDED-01')->firstOrFail();
        $this->assertEquals(110.00, (float) $batch->landed_unit_cost);

        $this->actingAs($this->admin)->get(route('admin.inward.show', $grn))
            ->assertOk()
            ->assertSee('Marketing Charge:')
            ->assertSee('Storage Area Charge:')
            ->assertSee('Monogram / Packaging Charge:')
            ->assertSee('Local Charge:')
            ->assertSee('Other Cost:')
            ->assertSee('Cold Storage Fee:')
            ->assertSee('5,750.00');

        $this->actingAs($this->admin)->get(route('admin.inward.index'))
            ->assertOk()
            ->assertSee('+₹500.00');
    }

    public function test_admin_can_save_farmer_traceability_details_and_api_returns_them_only_when_set(): void
    {
        Storage::fake('public');

        $createRes = $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'name' => 'Single Origin Toor Dal',
            'category_id' => $this->category->id,
            'status' => 'active',
            'gallery' => [
                $this->fakePng('dal.png'),
            ],
            'packages' => [
                [
                    'label' => '1kg',
                    'price' => 240,
                    'stock_qty' => 25,
                    'status' => 'active',
                ],
            ],
            'product_information' => [
                'farmer_name' => 'Rameshbhai Patel',
                'farmer_location' => 'Gujarat',
                'farmer_taluka_district' => 'Taluka: Borsad, Dist: Anand',
            ],
        ]);

        $createRes->assertRedirect(route('admin.products.index'));
        $productWithFarmer = Product::where('name', 'Single Origin Toor Dal')->firstOrFail();

        $this->getJson("/api/v1/products/{$productWithFarmer->slug}")
            ->assertOk()
            ->assertJsonPath('data.product_information.farmer_name', 'Rameshbhai Patel')
            ->assertJsonPath('data.product_information.farmer_location', 'Gujarat')
            ->assertJsonPath('data.product_information.farmer_taluka_district', 'Taluka: Borsad, Dist: Anand');

        $productWithoutFarmerRes = $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'name' => 'Plain Organic Sugar',
            'category_id' => $this->category->id,
            'status' => 'active',
            'gallery' => [
                $this->fakePng('sugar.png'),
            ],
            'packages' => [
                [
                    'label' => '500g',
                    'price' => 110,
                    'stock_qty' => 15,
                    'status' => 'active',
                ],
            ],
        ]);
        $productWithoutFarmerRes->assertRedirect(route('admin.products.index'));
        $productWithoutFarmer = Product::where('name', 'Plain Organic Sugar')->firstOrFail();

        $apiWithoutFarmer = $this->getJson("/api/v1/products/{$productWithoutFarmer->slug}")->assertOk();
        $this->assertArrayNotHasKey('farmer_name', $apiWithoutFarmer->json('data.product_information') ?? []);
        $this->assertArrayNotHasKey('farmer_location', $apiWithoutFarmer->json('data.product_information') ?? []);
        $this->assertArrayNotHasKey('farmer_taluka_district', $apiWithoutFarmer->json('data.product_information') ?? []);
    }
}
