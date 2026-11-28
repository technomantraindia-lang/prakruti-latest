<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ConsultationRequest;
use App\Models\DoctorProfile;
use App\Models\GoodsReceivedItem;
use App\Models\GoodsReceivedNote;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use ZipArchive;

class DashboardLowStockAndExcelExportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::create(['name' => 'Super Admin', 'slug' => 'super-admin']);
        $customerRole = Role::create(['name' => 'Customer', 'slug' => 'customer']);

        $this->admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin-export@example.com',
            'password' => bcrypt('password123'),
            'role_id' => $adminRole->id,
            'status' => 'active',
        ]);

        $this->customer = User::create([
            'name' => 'Rohan Mehta',
            'email' => 'rohan.mehta@example.com',
            'phone' => '9876543210',
            'password' => bcrypt('password123'),
            'role_id' => $customerRole->id,
            'status' => 'active',
        ]);

        $this->category = Category::create([
            'name' => 'Ayurvedic Powders',
            'slug' => 'ayurvedic-powders',
            'status' => 'active',
        ]);
    }

    private function readSheetXmlFromXlsx(string $path): string
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true, 'Expected a valid XLSX zip archive');
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertIsString($xml);

        return $xml;
    }

    public function test_dashboard_displays_flash_alert_with_product_names_having_10_or_fewer_in_stock(): void
    {
        Product::create([
            'name' => 'Low Stock Dhania Powder',
            'slug' => 'low-stock-dhania-powder',
            'sku' => 'SKU-LOW-08',
            'category_id' => $this->category->id,
            'price' => 250,
            'stock_qty' => 8,
            'low_stock_qty' => 5,
            'status' => 'active',
        ]);

        Product::create([
            'name' => 'Zero Stock Ashwagandha',
            'slug' => 'zero-stock-ashwagandha',
            'sku' => 'SKU-LOW-00',
            'category_id' => $this->category->id,
            'price' => 450,
            'stock_qty' => 0,
            'low_stock_qty' => 5,
            'status' => 'active',
        ]);

        Product::create([
            'name' => 'Healthy Stock Triphala',
            'slug' => 'healthy-stock-triphala',
            'sku' => 'SKU-OK-50',
            'category_id' => $this->category->id,
            'price' => 320,
            'stock_qty' => 50,
            'low_stock_qty' => 10,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('id="dashboardLowStockFlash"', false);

        $html = $response->getContent();
        $this->assertSame(1, preg_match('/id="dashboardLowStockFlash".*?<\/div>\s*<div class="dashboard-hero/s', $html, $matches));
        $flashBlock = $matches[0];

        $this->assertStringContainsString('Low Stock Dhania Powder', $flashBlock);
        $this->assertStringContainsString('8 left', $flashBlock);
        $this->assertStringContainsString('Zero Stock Ashwagandha', $flashBlock);
        $this->assertStringContainsString('Out of stock: 0 left', $flashBlock);
        $this->assertStringNotContainsString('Healthy Stock Triphala', $flashBlock);
    }

    public function test_inward_stock_excel_export_filters_by_period_and_individual_or_multiple_products(): void
    {
        $vendor = Vendor::create([
            'name' => 'Green Harvest Supplies',
            'gstin' => '24AABCG1234K1Z5',
            'is_active' => true,
        ]);

        $prodA = Product::create([
            'name' => 'Dhania Powder Export',
            'slug' => 'dhania-powder-export',
            'sku' => 'DHA-EXP-1',
            'category_id' => $this->category->id,
            'price' => 180,
            'stock_qty' => 20,
            'status' => 'active',
        ]);
        $varA = ProductVariation::create([
            'product_id' => $prodA->id,
            'attr_val' => '250g',
            'sku' => 'DHA-250',
            'price' => 180,
            'stock_qty' => 20,
            'status' => 'active',
        ]);

        $prodB = Product::create([
            'name' => 'Haldi Powder Export',
            'slug' => 'haldi-powder-export',
            'sku' => 'HAL-EXP-2',
            'category_id' => $this->category->id,
            'price' => 220,
            'stock_qty' => 30,
            'status' => 'active',
        ]);

        $today = now();
        $lastYear = now()->subYear();

        $grnToday = GoodsReceivedNote::create([
            'grn_number' => 'GRN-EXP-TODAY-01',
            'vendor_id' => $vendor->id,
            'vendor_invoice_no' => 'INV-EXP-TODAY',
            'received_date' => $today->toDateString(),
            'received_by' => $this->admin->id,
            'inward_freight_charge' => 100,
            'marketing_charge' => 50,
            'total_items_taxable' => 1500,
            'total_tax_amount' => 75,
            'total_landed_cost' => 1725,
            'status' => 'verified',
        ]);

        GoodsReceivedItem::create([
            'grn_id' => $grnToday->id,
            'product_id' => $prodA->id,
            'product_variation_id' => $varA->id,
            'received_qty' => 10,
            'accepted_qty' => 10,
            'rejected_qty' => 0,
            'batch_number' => 'B-EXP-A1',
            'unit_purchase_price' => 100,
            'allocated_landed_cost' => 100,
            'effective_unit_cost' => 115,
            'tax_rate' => 5,
            'tax_amount' => 50,
            'total_amount' => 1050,
        ]);

        GoodsReceivedItem::create([
            'grn_id' => $grnToday->id,
            'product_id' => $prodB->id,
            'received_qty' => 5,
            'accepted_qty' => 5,
            'rejected_qty' => 0,
            'batch_number' => 'B-EXP-B1',
            'unit_purchase_price' => 100,
            'allocated_landed_cost' => 50,
            'effective_unit_cost' => 115,
            'tax_rate' => 5,
            'tax_amount' => 25,
            'total_amount' => 525,
        ]);

        $grnOld = GoodsReceivedNote::create([
            'grn_number' => 'GRN-EXP-OLD-99',
            'vendor_id' => $vendor->id,
            'vendor_invoice_no' => 'INV-EXP-OLD',
            'received_date' => $lastYear->toDateString(),
            'received_by' => $this->admin->id,
            'total_items_taxable' => 500,
            'total_tax_amount' => 25,
            'total_landed_cost' => 525,
            'status' => 'verified',
        ]);

        GoodsReceivedItem::create([
            'grn_id' => $grnOld->id,
            'product_id' => $prodA->id,
            'received_qty' => 5,
            'accepted_qty' => 5,
            'rejected_qty' => 0,
            'batch_number' => 'B-OLD-99',
            'unit_purchase_price' => 100,
            'tax_rate' => 5,
            'tax_amount' => 25,
            'total_amount' => 525,
        ]);

        // 1. Daily export for single individual product A
        $dailyRes = $this->actingAs($this->admin)->get(route('admin.inward.export', [
            'period' => 'daily',
            'date' => $today->toDateString(),
            'product_ids' => [$prodA->id],
        ]));
        $dailyRes->assertOk();
        $sheetDaily = $this->readSheetXmlFromXlsx($dailyRes->getFile()->getPathname());
        $this->assertStringContainsString('GRN-EXP-TODAY-01', $sheetDaily);
        $this->assertStringContainsString('Dhania Powder Export', $sheetDaily);
        $this->assertStringNotContainsString('Haldi Powder Export', $sheetDaily);
        $this->assertStringNotContainsString('GRN-EXP-OLD-99', $sheetDaily);

        // 2. Yearly export for last year -> captures only old GRN
        $yearlyRes = $this->actingAs($this->admin)->get(route('admin.inward.export', [
            'period' => 'yearly',
            'year' => $lastYear->year,
        ]));
        $yearlyRes->assertOk();
        $sheetYearly = $this->readSheetXmlFromXlsx($yearlyRes->getFile()->getPathname());
        $this->assertStringContainsString('GRN-EXP-OLD-99', $sheetYearly);
        $this->assertStringNotContainsString('GRN-EXP-TODAY-01', $sheetYearly);

        // 3. Weekly export for all products -> captures both A and B from today's GRN
        $weeklyRes = $this->actingAs($this->admin)->get(route('admin.inward.export', [
            'period' => 'weekly',
            'date' => $today->toDateString(),
        ]));
        $weeklyRes->assertOk();
        $sheetWeekly = $this->readSheetXmlFromXlsx($weeklyRes->getFile()->getPathname());
        $this->assertStringContainsString('Dhania Powder Export', $sheetWeekly);
        $this->assertStringContainsString('Haldi Powder Export', $sheetWeekly);
    }

    public function test_orders_excel_export_filters_by_period_and_includes_full_order_and_customer_details(): void
    {
        $prod = Product::create([
            'name' => 'A2 Gir Cow Ghee',
            'slug' => 'a2-gir-cow-ghee',
            'sku' => 'GHEE-500',
            'category_id' => $this->category->id,
            'price' => 950,
            'stock_qty' => 25,
            'status' => 'active',
        ]);

        $orderNow = Order::create([
            'order_num' => 'ORD-2026-NOW1',
            'user_id' => $this->customer->id,
            'subtotal' => 900,
            'discount' => 50,
            'gst_amt' => 45,
            'ship_charge' => 60,
            'total' => 955,
            'status' => 'processing',
            'pay_status' => 'paid',
            'payment_method' => 'upi',
            'txn_id' => 'TXN-UPI-7788',
            'courier' => 'Delhivery',
            'tracking_num' => 'TRK-DEL-901',
            'customer_state' => 'Gujarat',
            'bill_addr' => 'Rohan Mehta, 9876543210, 12 Navrangpura, Ahmedabad 380009',
            'ship_addr' => 'Rohan Mehta, 9876543210, 12 Navrangpura, Ahmedabad 380009',
        ]);

        OrderItem::create([
            'order_id' => $orderNow->id,
            'product_id' => $prod->id,
            'qty' => 2,
            'price' => 450,
            'gst_pct' => 5,
            'product_name' => 'A2 Gir Cow Ghee',
            'sku' => 'GHEE-500',
            'line_total' => 900,
        ]);

        $orderOld = Order::create([
            'order_num' => 'ORD-OLD-LASTYR',
            'user_id' => $this->customer->id,
            'subtotal' => 400,
            'discount' => 0,
            'gst_amt' => 20,
            'ship_charge' => 0,
            'total' => 420,
            'status' => 'delivered',
            'pay_status' => 'paid',
            'payment_method' => 'cod',
            'bill_addr' => 'Rohan Mehta, 9876543210, Old Address',
            'ship_addr' => 'Rohan Mehta, 9876543210, Old Address',
        ]);
        $orderOld->created_at = now()->subYear();
        $orderOld->save();

        // Monthly export for current month
        $monthlyRes = $this->actingAs($this->admin)->get(route('admin.orders.export', [
            'period' => 'monthly',
            'month' => now()->format('Y-m'),
        ]));
        $monthlyRes->assertOk();
        $sheetXml = $this->readSheetXmlFromXlsx($monthlyRes->getFile()->getPathname());

        $this->assertStringContainsString('#ORD-2026-NOW1', $sheetXml);
        $this->assertStringContainsString('Rohan Mehta', $sheetXml);
        $this->assertStringContainsString('rohan.mehta@example.com', $sheetXml);
        $this->assertStringContainsString('9876543210', $sheetXml);
        $this->assertStringContainsString('12 Navrangpura, Ahmedabad 380009', $sheetXml);
        $this->assertStringContainsString('A2 Gir Cow Ghee x 2 [Rs 900.00]', $sheetXml);
        $this->assertStringContainsString('TRK-DEL-901', $sheetXml);
        $this->assertStringContainsString('955.00', $sheetXml);
        $this->assertStringNotContainsString('#ORD-OLD-LASTYR', $sheetXml);

        // Yearly export for previous year
        $yearlyRes = $this->actingAs($this->admin)->get(route('admin.orders.export', [
            'period' => 'yearly',
            'year' => now()->subYear()->year,
        ]));
        $yearlyRes->assertOk();
        $yearlyXml = $this->readSheetXmlFromXlsx($yearlyRes->getFile()->getPathname());
        $this->assertStringContainsString('#ORD-OLD-LASTYR', $yearlyXml);
        $this->assertStringNotContainsString('#ORD-2026-NOW1', $yearlyXml);
    }

    public function test_dashboard_top_10_products_excel_export_supports_monthly_and_yearly_periods(): void
    {
        $topProd = Product::create([
            'name' => 'Bilona A2 Ghee Top',
            'slug' => 'bilona-a2-ghee-top',
            'sku' => 'TOP-GHEE-1',
            'category_id' => $this->category->id,
            'price' => 1200,
            'cost_price' => 700,
            'stock_qty' => 40,
            'status' => 'active',
        ]);

        $order = Order::create([
            'order_num' => 'ORD-TOP-01',
            'user_id' => $this->customer->id,
            'subtotal' => 6000,
            'discount' => 0,
            'gst_amt' => 300,
            'ship_charge' => 0,
            'total' => 6300,
            'status' => 'delivered',
            'pay_status' => 'paid',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $topProd->id,
            'qty' => 5,
            'price' => 1200,
            'gst_pct' => 5,
            'product_name' => 'Bilona A2 Ghee Top',
            'sku' => 'TOP-GHEE-1',
            'line_total' => 6000,
        ]);

        $monthlyRes = $this->actingAs($this->admin)->get(route('admin.dashboard.exportProducts', [
            'period' => 'monthly',
            'month' => now()->format('Y-m'),
            'type' => 'highest_selling',
        ]));
        $monthlyRes->assertOk();
        $sheetXml = $this->readSheetXmlFromXlsx($monthlyRes->getFile()->getPathname());

        $this->assertStringContainsString('Top 10 Highest Selling Products', $sheetXml);
        $this->assertStringContainsString('Bilona A2 Ghee Top', $sheetXml);
        $this->assertStringContainsString('6000.00', $sheetXml);
    }

    public function test_consultation_allows_editing_message_sending_email_and_downloading_patient_pdf(): void
    {
        Mail::fake();

        $doctor = DoctorProfile::create([
            'name' => 'Dr. Varsha Shah',
            'specialization' => 'Lifestyle Medicine',
            'phone' => '9898989898',
            'email' => 'varsha@example.com',
            'is_active' => true,
        ]);

        $consultation = ConsultationRequest::create([
            'reference_no' => 'CON-PDF-001',
            'user_id' => $this->customer->id,
            'name' => 'Vivek Patel',
            'email' => 'vivek.patel@example.com',
            'phone' => '9876543210',
            'concern' => 'Digestive issues and energy fatigue',
            'age_range' => '30-40',
            'dietary_preference' => 'vegetarian',
            'payment_status' => 'paid',
            'payment_amount' => 1500,
            'status' => 'approved',
            'doctor_profile_id' => $doctor->id,
            'patient_intake_data' => [
                'demographics' => [
                    'name' => 'Vivek Patel',
                    'gender' => 'Male',
                    'age' => '34',
                    'height' => '175',
                    'weight' => '72',
                    'address' => 'Navrangpura, Ahmedabad',
                ],
                'goals' => ['achieve' => 'Restore gut health and improve energy'],
                'daily_meal_plan' => [
                    'breakfast' => 'Moong chilla & herbal tea',
                    'lunch' => 'Dal, rice, sabzi',
                ],
            ],
        ]);

        // 1. Show page renders editable textarea, Send Email to Client button, and Download Patient PDF button
        $showRes = $this->actingAs($this->admin)->get(route('admin.consultations.show', $consultation));
        $showRes->assertOk()
            ->assertSee('name="custom_whatsapp_message"', false)
            ->assertSee('Send Email to Client')
            ->assertSee('Download Patient PDF');

        // 2. Custom WhatsApp message is preserved when scheduling
        $customText = 'Namaste Vivek, your customized session link is ready.';
        $waRes = $this->actingAs($this->admin)->post(route('admin.consultations.scheduleCustomer', $consultation), [
            'doctor_profile_id' => $doctor->id,
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'zoom_link' => 'https://zoom.us/j/123456789',
            'custom_whatsapp_message' => $customText,
            'action_type' => 'save_and_whatsapp',
        ]);
        $waRes->assertRedirect();
        $this->assertSame($customText, session('whatsapp_message'));

        // 3. Send Email to Client uses the custom edited message and notifies customer
        $emailRes = $this->actingAs($this->admin)->post(route('admin.consultations.sendEmail', $consultation), [
            'doctor_profile_id' => $doctor->id,
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'zoom_link' => 'https://zoom.us/j/123456789',
            'custom_whatsapp_message' => $customText,
        ]);
        $emailRes->assertRedirect()->assertSessionHas('success');

        // 4. Download Patient PDF returns valid PDF response
        $pdfRes = $this->actingAs($this->admin)->get(route('admin.consultations.downloadPdf', $consultation));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());
    }

    public function test_admin_can_configure_smtp_settings_and_send_test_email(): void
    {
        Mail::fake();

        $settingsPage = $this->actingAs($this->admin)->get(route('admin.settings.index'));
        $settingsPage->assertOk()
            ->assertSee('Outgoing Email / SMTP Configuration')
            ->assertSee('Gmail Preset');

        $saveRes = $this->actingAs($this->admin)->put(route('admin.settings.updateMail'), [
            'mail_mailer' => 'smtp',
            'mail_host' => 'smtp.gmail.com',
            'mail_port' => 587,
            'mail_encryption' => 'tls',
            'mail_username' => 'store@prakruticorp.org',
            'mail_password' => 'abcd-efgh-ijkl-mnop',
            'mail_from_address' => 'store@prakruticorp.org',
            'mail_from_name' => 'Prakruti Organic',
        ]);

        $saveRes->assertRedirect(route('admin.settings.index'))->assertSessionHas('success');
        $this->assertSame('smtp', \App\Models\Setting::get('mail_mailer'));
        $this->assertSame('smtp.gmail.com', \App\Models\Setting::get('mail_host'));
        $this->assertSame('587', \App\Models\Setting::get('mail_port'));

        $testRes = $this->actingAs($this->admin)->post(route('admin.settings.testMail'), [
            'test_email' => 'customer@example.com',
        ]);
        $testRes->assertRedirect()->assertSessionHas('success');
    }
}
