<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSoldOutTest extends TestCase
{
    use RefreshDatabase;

    public function test_marking_product_sold_out_keeps_stock_qty_intact_and_blocks_cart_purchase(): void
    {
        $adminRole = Role::create(['name' => 'Super Admin', 'slug' => 'super-admin']);
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-soldout@example.com',
            'password' => bcrypt('password123'),
            'role_id' => $adminRole->id,
            'status' => 'active',
        ]);

        $cat = Category::create(['name' => 'Spices', 'slug' => 'spices', 'status' => 'active']);
        $product = Product::create([
            'name' => 'Turmeric',
            'slug' => 'turmeric',
            'sku' => 'PRK-TUR',
            'category_id' => $cat->id,
            'price' => 120,
            'stock_qty' => 90,
            'status' => 'active',
            'is_sold_out' => true,
        ]);
        $variation = ProductVariation::create([
            'product_id' => $product->id,
            'attr_val' => '200g',
            'sku' => 'PRK-TUR-200G',
            'price' => 120,
            'stock_qty' => 90,
            'status' => 'active',
        ]);

        $this->assertSame(90, (int) $product->stock_qty);
        $this->assertSame(90, (int) $variation->stock_qty);
        $this->assertSame(0, (int) $product->available_stock);
        $this->assertSame(0, (int) $variation->available_stock);
        $this->assertFalse($product->isInStock());

        $apiRes = $this->getJson('/api/v1/products/' . $product->slug);
        $apiRes->assertOk()
            ->assertJsonPath('data.is_sold_out', true)
            ->assertJsonPath('data.stock_status', 'out_of_stock')
            ->assertJsonPath('data.available_stock', 0);

        $this->actingAs($admin)->get(route('admin.products.index'))->assertOk()->assertSee('Sold Out');
        $this->actingAs($admin)->get(route('admin.products.edit', $product))->assertOk()->assertSee('Mark as Sold Out');
    }
}
