<?php

namespace Tests\Feature;

use App\Models\Feed\FeedBagDecanting;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PetsAndFeedsModuleTest extends TestCase
{
    use RefreshDatabase;

    protected Shop $feedShop;
    protected Shop $retailShop;
    protected User $feedAdmin;
    protected User $retailAdmin;
    protected \App\Models\Brand $brand;
    protected \App\Models\Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->retailShop = Shop::create([
            'name' => 'Metro Retail Superstore',
            'code' => 'MTR-01',
            'business_type' => 'General Retail',
            'status' => 'active',
        ]);

        $this->feedShop = Shop::create([
            'name' => 'Lahore Pets & Feeds Center',
            'code' => 'LPF-01',
            'business_type' => 'Pets & Feeds Shop',
            'status' => 'active',
        ]);

        $this->retailAdmin = User::create([
            'shop_id' => $this->retailShop->id,
            'name' => 'Retail Admin',
            'username' => 'retail_admin',
            'email' => 'retail@denfin.com',
            'password' => bcrypt('password'),
            'role' => 'shop_admin',
            'status' => 'active',
        ]);

        $this->feedAdmin = User::create([
            'shop_id' => $this->feedShop->id,
            'name' => 'Feed Shop Admin',
            'username' => 'feed_admin',
            'email' => 'feed@denfin.com',
            'password' => bcrypt('password'),
            'role' => 'shop_admin',
            'status' => 'active',
        ]);

        $this->brand = \App\Models\Brand::create([
            'shop_id' => $this->feedShop->id,
            'name' => 'Punjab Feeds',
            'status' => 'active',
            'created_by' => $this->feedAdmin->id,
        ]);

        $this->category = \App\Models\Category::create([
            'shop_id' => $this->feedShop->id,
            'name' => 'Bird Seeds & Grain',
            'status' => 'active',
            'created_by' => $this->feedAdmin->id,
        ]);
    }

    public function test_business_type_and_module_gating_for_feed_shop(): void
    {
        // 1. Gating verification
        $this->assertFalse($this->retailShop->isFeed());
        $this->assertTrue($this->feedShop->isFeed());

        $this->assertFalse($this->retailShop->isModuleAvailable('feed'));
        $this->assertTrue($this->feedShop->isModuleAvailable('feed'));

        // 2. Retail user cannot access Feeds POS or Decanting
        $response = $this->actingAs($this->retailAdmin)->get(route('feed.pos'));
        $response->assertStatus(403);

        // 3. Feed Shop user CAN access Feeds POS & Feeds Hub
        $response = $this->actingAs($this->feedAdmin)->get(route('feed.pos'));
        $response->assertStatus(200);
        $response->assertSee('Feeds & Pet Counter POS');

        $hubResponse = $this->actingAs($this->feedAdmin)->get(route('feed.hub'));
        $hubResponse->assertStatus(200);
        $hubResponse->assertSee('Pets & Feeds Desk Hub');

        // 4. Sidebar navigation check
        $dashboardResponse = $this->actingAs($this->feedAdmin)->get(route('dashboard'));
        $dashboardResponse->assertStatus(200);
        $dashboardResponse->assertSee('Pets & Feed');
        $dashboardResponse->assertSee('Feeds POS Counter');
        $dashboardResponse->assertSee('Bag Decanting (Open Bag)');
        $dashboardResponse->assertSee('Feeds Desk Hub');

        // Retail user should NOT see Pets & Feed menu
        $retailDashboard = $this->actingAs($this->retailAdmin)->get(route('dashboard'));
        $retailDashboard->assertStatus(200);
        $retailDashboard->assertDontSee('Feeds POS Counter');

        // 5. Product creation form dynamic classification for Pets & Feed
        $productCreateRes = $this->actingAs($this->feedAdmin)->get(route('products.create'));
        $productCreateRes->assertStatus(200);
        $productCreateRes->assertSee('Feed &amp; Pet Product Classification', false);
        $productCreateRes->assertSee('Loose Feed (KG / Grams)');
        $productCreateRes->assertSee('Bulk Sealed Bag / Sack');
        $productCreateRes->assertSee('Packaged Item / Accessory');

        // Test registering a Loose Feed product via products.store
        $storeLooseRes = $this->actingAs($this->feedAdmin)->post(route('products.store'), [
            'item_name' => 'Canary Seed Loose Mix',
            'sku' => 'LOOSE-CANARY-01',
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
            'feed_sub_type' => 'loose',
            'selling_price' => 280.0,
            'purchase_price' => 200.0,
            'status' => 'active',
        ]);
        $storeLooseRes->assertRedirect(route('products.index'));

        $looseItem = InventoryItem::where('sku', 'LOOSE-CANARY-01')->first();
        $this->assertNotNull($looseItem);
        $this->assertTrue($looseItem->isLoose());
        $this->assertEquals('loose', $looseItem->product_type);
        $this->assertEquals('KG', $looseItem->unit);

        // Test registering a Bulk Sealed Bag via products.store
        $storeBagRes = $this->actingAs($this->feedAdmin)->post(route('products.store'), [
            'item_name' => '50 KG Wanda Broiler Sack',
            'sku' => 'BAG-WANDA-50',
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
            'feed_sub_type' => 'sack',
            'pack_size' => 50.0,
            'selling_price' => 6800.0,
            'purchase_price' => 6000.0,
            'status' => 'active',
        ]);
        $storeBagRes->assertRedirect(route('products.index'));

        $bagItem = InventoryItem::where('sku', 'BAG-WANDA-50')->first();
        $this->assertNotNull($bagItem);
        $this->assertFalse($bagItem->isLoose());
        $this->assertEquals('sack', $bagItem->product_type);
        $this->assertEquals('BAG', $bagItem->unit);
        $this->assertEquals(50.0, (float) $bagItem->pack_size);
    }

    public function test_bag_decanting_open_bag_system_accurately_moves_stock(): void
    {
        // 1. Create sealed 50kg Bajra Sack in warehouse
        $sealedBag = InventoryItem::create([
            'shop_id' => $this->feedShop->id,
            'item_name' => 'Bajra 50kg Sealed Sack',
            'sku' => 'BAG-BAJRA-50',
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
            'pack_size' => 50.0,
            'unit' => 'BAG',
            'product_type' => 'sack',
            'quantity' => 10.0,
            'purchase_price' => 8000.0,
            'selling_price' => 10000.0,
            'status' => 'active',
            'created_by' => $this->feedAdmin->id,
        ]);

        // 2. Create loose Bajra SKU for front counter container
        $looseBajra = InventoryItem::create([
            'shop_id' => $this->feedShop->id,
            'item_name' => 'Bajra (Loose Bird Seed)',
            'sku' => 'LOOSE-BAJRA',
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
            'unit' => 'KG',
            'is_loose' => true,
            'product_type' => 'loose',
            'quantity' => 0.0,
            'purchase_price' => 0.0,
            'selling_price' => 200.0,
            'status' => 'active',
            'created_by' => $this->feedAdmin->id,
        ]);

        // 3. Perform 1-Click "Open 1 Bag" action
        $response = $this->actingAs($this->feedAdmin)->post(route('feed.decanting.store'), [
            'bag_item_id' => $sealedBag->id,
            'loose_item_id' => $looseBajra->id,
            'bags_used' => 1.0,
            'kg_produced' => 50.000,
            'waste_kg' => 0.000,
            'selling_price_per_kg' => 200.0,
            'notes' => 'Opened 1 sack for counter container',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // 4. Assert stock changes
        $sealedBag->refresh();
        $looseBajra->refresh();

        // 10 Bags - 1 Bag = 9 Bags
        $this->assertEquals(9.0, (float) $sealedBag->quantity);

        // 0.000 KG + 50.000 KG = 50.000 KG
        $this->assertEquals(50.000, (float) $looseBajra->quantity);

        // Cost per KG: 8000 / 50 = 160.00
        $this->assertEquals(160.00, (float) $looseBajra->purchase_price);

        // Log record created
        $this->assertDatabaseHas('feed_bag_decantings', [
            'shop_id' => $this->feedShop->id,
            'bag_item_id' => $sealedBag->id,
            'loose_item_id' => $looseBajra->id,
            'bags_used' => 1.0,
            'kg_produced' => 50.000,
            'cost_per_kg' => 160.00,
        ]);
    }

    public function test_bi_directional_loose_feed_counter_sale(): void
    {
        // 1. Loose Bajra @ Rs. 200/KG with 50.000 KG available
        $looseBajra = InventoryItem::create([
            'shop_id' => $this->feedShop->id,
            'item_name' => 'Bajra (Loose Bird Seed)',
            'sku' => 'LOOSE-BAJRA',
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
            'unit' => 'KG',
            'is_loose' => true,
            'product_type' => 'loose',
            'quantity' => 50.000,
            'purchase_price' => 160.0,
            'selling_price' => 200.0,
            'status' => 'active',
            'created_by' => $this->feedAdmin->id,
        ]);

        // 2. Plastic Feeding Cup @ Rs. 50 each (Packaged accessory)
        $cup = InventoryItem::create([
            'shop_id' => $this->feedShop->id,
            'item_name' => 'Plastic Feeding Cup',
            'sku' => 'CUP-PLASTIC',
            'brand_id' => $this->brand->id,
            'category_id' => $this->category->id,
            'unit' => 'PCS',
            'is_loose' => false,
            'quantity' => 20.0,
            'purchase_price' => 30.0,
            'selling_price' => 50.0,
            'status' => 'active',
            'created_by' => $this->feedAdmin->id,
        ]);

        // Customer buys "100 rupay ka bajra": 100 / 200 = 0.500 KG
        // Customer also buys 2 feeding cups: 2 * 50 = 100.00
        $salePayload = [
            'customer_name' => 'Ahmed Khan',
            'customer_phone' => '03211234567',
            'payment_method' => 'cash',
            'paid_amount' => 200.0,
            'discount' => 0.0,
            'items' => [
                [
                    'item_id' => $looseBajra->id,
                    'quantity' => 0.500, // 500 grams calculated from Rs. 100
                    'unit_price' => 200.0,
                    'discount' => 0.0,
                    'line_total' => 100.0,
                ],
                [
                    'item_id' => $cup->id,
                    'quantity' => 2.0,
                    'unit_price' => 50.0,
                    'discount' => 0.0,
                    'line_total' => 100.0,
                ],
            ],
        ];

        $response = $this->actingAs($this->feedAdmin)->postJson(route('feed.pos.store'), $salePayload);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'net_total' => 200.0,
        ]);

        // Assert accurate stock deduction down to grams
        $looseBajra->refresh();
        $cup->refresh();

        // 50.000 KG - 0.500 KG = 49.500 KG
        $this->assertEquals(49.500, (float) $looseBajra->quantity);
        $this->assertEquals(0.500, (float) $looseBajra->sold_quantity);

        // 20 - 2 = 18 PCS
        $this->assertEquals(18.0, (float) $cup->quantity);
        $this->assertEquals(2.0, (float) $cup->sold_quantity);

        // Assert Sale and Sale Items in DB
        $sale = Sale::where('shop_id', $this->feedShop->id)->first();
        $this->assertNotNull($sale);
        $this->assertStringStartsWith('PF-', $sale->invoice_no);
        $this->assertEquals(200.0, (float) $sale->total_amount);
        $this->assertEquals(2, $sale->total_items);

        // Test receipt view
        $receiptResponse = $this->actingAs($this->feedAdmin)->get(route('feed.pos.receipt', $sale));
        $receiptResponse->assertStatus(200);
        $receiptResponse->assertSee($sale->invoice_no);
        $receiptResponse->assertSee('0.500 KG');
        $receiptResponse->assertSee('200.00');
    }
}
