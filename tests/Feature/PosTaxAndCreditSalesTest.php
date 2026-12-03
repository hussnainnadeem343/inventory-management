<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Finance\Account;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\InventoryItem;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosTaxAndCreditSalesTest extends TestCase
{
    use RefreshDatabase;

    private function setupShopWithProduct(float $price = 500, float $qty = 20): array
    {
        $shop = Shop::create(['name' => 'Lahore Traders', 'code' => 'LHR-01', 'status' => 'active']);
        $cashier = User::factory()->create(['shop_id' => $shop->id, 'role' => 'staff', 'status' => 'active']);
        $brand = Brand::create(['shop_id' => $shop->id, 'name' => 'Brand X', 'status' => 'active', 'created_by' => $cashier->id]);
        $category = Category::create(['shop_id' => $shop->id, 'name' => 'General', 'status' => 'active', 'created_by' => $cashier->id]);

        $product = InventoryItem::create([
            'shop_id' => $shop->id,
            'item_name' => 'Engine Oil 4L',
            'sku' => 'OIL-4L-01',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'quantity' => $qty,
            'initial_quantity' => $qty,
            'sold_quantity' => 0,
            'purchase_price' => 300,
            'selling_price' => $price,
            'status' => 'active',
            'created_by' => $cashier->id,
        ]);

        return [$shop, $cashier, $product];
    }

    public function test_pos_sale_with_tax_amount_computes_net_total_and_renders_on_invoice_and_receipt(): void
    {
        [$shop, $cashier, $product] = $this->setupShopWithProduct(500, 10);

        // 2 * 500 = 1000 subtotal - 50 bill discount + 85 tax = 1035 net total
        $response = $this->actingAs($cashier)->post('/sales', [
            'items' => [
                [
                    'inventory_item_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 500,
                ],
            ],
            'discount' => 50,
            'tax_amount' => 85,
            'payment_method' => 'cash',
            'paid_amount' => 1100,
        ]);

        $response->assertRedirect();

        $sale = Sale::firstOrFail();
        $response->assertRedirect(route('sales.receipt', $sale));
        $this->assertEquals(1000.00, (float) $sale->subtotal);
        $this->assertEquals(50.00, (float) $sale->discount);
        $this->assertEquals(85.00, (float) $sale->tax_amount);
        $this->assertEquals(1035.00, (float) $sale->total_amount);
        $this->assertEquals(1100.00, (float) $sale->paid_amount);
        $this->assertEquals(65.00, (float) $sale->change_amount);
        $this->assertEquals(0.00, (float) $sale->due_amount);
        $this->assertEquals('paid', $sale->payment_status);

        $this->actingAs($cashier)->get("/sales/{$sale->id}")
            ->assertOk()
            ->assertSee('85.00')
            ->assertSee('1,035.00')
            ->assertSee('PAID INVOICE');

        $this->actingAs($cashier)->get("/sales/{$sale->id}/receipt")
            ->assertOk()
            ->assertSee('Tax:')
            ->assertSee('85.00')
            ->assertSee('1,035.00')
            ->assertSee('New Sale (POS)');
    }

    public function test_pos_sale_with_tax_percentage_calculates_tax_amount_and_redirects_to_thermal_receipt(): void
    {
        [$shop, $cashier, $product] = $this->setupShopWithProduct(500, 10);

        // 2 * 500 = 1000 subtotal - 100 discount = 900 taxable. 17% tax = 153. Total = 1053.
        $response = $this->actingAs($cashier)->post('/sales', [
            'items' => [
                [
                    'inventory_item_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 500,
                ],
            ],
            'discount' => 100,
            'tax_mode' => 'percent',
            'tax_percentage' => 17,
            'payment_method' => 'cash',
        ]);

        $sale = Sale::firstOrFail();
        $response->assertRedirect(route('sales.receipt', $sale));

        $this->assertEquals(17.00, (float) $sale->tax_percentage);
        $this->assertEquals(153.00, (float) $sale->tax_amount);
        $this->assertEquals(1053.00, (float) $sale->total_amount);

        $this->actingAs($cashier)->get("/sales/{$sale->id}/receipt")
            ->assertOk()
            ->assertSee('Tax (17%):')
            ->assertSee('153.00')
            ->assertSee('1,053.00');
    }

    public function test_credit_sale_requires_customer_identification(): void
    {
        [$shop, $cashier, $product] = $this->setupShopWithProduct(500, 10);

        $response = $this->actingAs($cashier)->post('/sales', [
            'items' => [
                [
                    'inventory_item_id' => $product->id,
                    'quantity' => 1,
                    'unit_price' => 500,
                ],
            ],
            'payment_method' => 'credit',
        ]);

        $response->assertSessionHasErrors('customer_name');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_credit_sale_creates_customer_tracks_full_and_partial_dues_and_collects_payment_with_journal_entries(): void
    {
        [$shop, $cashier, $product] = $this->setupShopWithProduct(1000, 20);
        Account::ensureStandardAccountsExistForShop($shop->id);

        // 1. Full credit sale (1000 + 100 tax = 1100, 0 advance paid)
        $res1 = $this->actingAs($cashier)->post('/sales', [
            'items' => [
                [
                    'inventory_item_id' => $product->id,
                    'quantity' => 1,
                    'unit_price' => 1000,
                ],
            ],
            'tax_amount' => 100,
            'payment_method' => 'credit',
            'customer_name' => 'Bilal Raza',
            'customer_phone' => '03001112233',
        ]);
        $res1->assertRedirect();

        $customer = Customer::where('shop_id', $shop->id)->where('phone', '03001112233')->firstOrFail();
        $this->assertEquals('Bilal Raza', $customer->name);
        $this->assertEquals(1100.00, (float) $customer->current_balance);

        $sale1 = Sale::firstOrFail();
        $this->assertEquals($customer->id, $sale1->customer_id);
        $this->assertEquals(0.00, (float) $sale1->paid_amount);
        $this->assertEquals(1100.00, (float) $sale1->due_amount);
        $this->assertEquals('due', $sale1->payment_status);

        // Check AR (1100) and Sales Revenue (4001) balances
        $arAcc = Account::where('shop_id', $shop->id)->where('code', '1100')->firstOrFail();
        $salesAcc = Account::where('shop_id', $shop->id)->where('code', '4001')->firstOrFail();
        $this->assertEquals(1100.00, (float) $arAcc->current_balance);
        $this->assertEquals(1100.00, (float) $salesAcc->current_balance);

        // 2. Partial credit sale for the same customer (2000 total, 500 advance -> 1500 due)
        $res2 = $this->actingAs($cashier)->post('/sales', [
            'items' => [
                [
                    'inventory_item_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 1000,
                ],
            ],
            'payment_method' => 'credit',
            'paid_amount' => 500,
            'customer_id' => $customer->id,
        ]);
        $res2->assertRedirect();

        $sale2 = Sale::orderByDesc('id')->firstOrFail();
        $this->assertEquals(500.00, (float) $sale2->paid_amount);
        $this->assertEquals(1500.00, (float) $sale2->due_amount);
        $this->assertEquals('partial', $sale2->payment_status);

        $customer->refresh();
        $this->assertEquals(2600.00, (float) $customer->current_balance);

        $cashAcc = Account::where('shop_id', $shop->id)->where('code', '1001')->firstOrFail();
        $arAcc->refresh();
        $this->assertEquals(500.00, (float) $cashAcc->current_balance);
        $this->assertEquals(2600.00, (float) $arAcc->current_balance);

        // 3. Collect lump-sum Rs. 1400 on customer account -> settles sale1 (1100) + partial on sale2 (300)
        $collectRes = $this->actingAs($cashier)->post("/customers/{$customer->id}/collect-payment", [
            'amount' => 1400,
            'payment_method' => 'cash',
            'notes' => 'Partial settlement',
        ]);
        $collectRes->assertRedirect("/customers/{$customer->id}");

        $sale1->refresh();
        $sale2->refresh();
        $customer->refresh();
        $cashAcc->refresh();
        $arAcc->refresh();

        $this->assertEquals('paid', $sale1->payment_status);
        $this->assertEquals(0.00, (float) $sale1->due_amount);
        $this->assertEquals(1100.00, (float) $sale1->paid_amount);

        $this->assertEquals('partial', $sale2->payment_status);
        $this->assertEquals(1200.00, (float) $sale2->due_amount);
        $this->assertEquals(800.00, (float) $sale2->paid_amount);

        $this->assertEquals(1200.00, (float) $customer->current_balance);
        $this->assertEquals(1900.00, (float) $cashAcc->current_balance); // 500 + 1400
        $this->assertEquals(1200.00, (float) $arAcc->current_balance);   // 2600 - 1400

        // 4. Collect remaining 1200 directly from Invoice 2
        $invCollect = $this->actingAs($cashier)->post("/sales/{$sale2->id}/collect-payment", [
            'amount' => 1200,
            'payment_method' => 'cash',
        ]);
        $invCollect->assertRedirect("/sales/{$sale2->id}");

        $sale2->refresh();
        $customer->refresh();
        $this->assertEquals('paid', $sale2->payment_status);
        $this->assertEquals(0.00, (float) $sale2->due_amount);
        $this->assertEquals(0.00, (float) $customer->current_balance);
        $this->assertDatabaseCount('payments', 2);
        $this->assertEquals(4, JournalEntry::where('shop_id', $shop->id)->count());
    }

    public function test_credit_limit_is_enforced_and_cross_shop_customers_are_isolated(): void
    {
        [$shop1, $cashier1, $product1] = $this->setupShopWithProduct(1000, 10);

        $customer = Customer::create([
            'shop_id' => $shop1->id,
            'name' => 'Limited Buyer',
            'phone' => '03110009999',
            'credit_limit' => 1500,
            'opening_balance' => 1000,
            'current_balance' => 1000,
            'status' => 'active',
            'created_by' => $cashier1->id,
        ]);

        // New due of 1000 would bring balance to 2000 (> 1500 limit)
        $res = $this->actingAs($cashier1)->post('/sales', [
            'items' => [
                [
                    'inventory_item_id' => $product1->id,
                    'quantity' => 1,
                    'unit_price' => 1000,
                ],
            ],
            'payment_method' => 'credit',
            'customer_id' => $customer->id,
        ]);
        $res->assertSessionHasErrors('customer_id');

        // Shop isolation check
        $shop2 = Shop::create(['name' => 'Karachi Branch', 'code' => 'KHI-02', 'status' => 'active']);
        $cashier2 = User::factory()->create(['shop_id' => $shop2->id, 'role' => 'staff', 'status' => 'active']);

        $this->actingAs($cashier2)->get("/customers/{$customer->id}")->assertForbidden();
        $this->actingAs($cashier2)->post("/customers/{$customer->id}/collect-payment", [
            'amount' => 100,
            'payment_method' => 'cash',
        ])->assertForbidden();
    }

    public function test_non_credit_sale_rejects_underpayment(): void
    {
        [$shop, $cashier, $product] = $this->setupShopWithProduct(500, 10);

        $res = $this->actingAs($cashier)->post('/sales', [
            'items' => [
                [
                    'inventory_item_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 500,
                ],
            ],
            'payment_method' => 'cash',
            'paid_amount' => 400,
        ]);

        $res->assertSessionHasErrors('paid_amount');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_pos_customer_and_sales_views_render_cleanly(): void
    {
        [$shop, $cashier, $product] = $this->setupShopWithProduct(500, 10);
        $admin = User::factory()->create(['shop_id' => $shop->id, 'role' => 'shop_admin', 'status' => 'active']);

        $customer = Customer::create([
            'shop_id' => $shop->id,
            'name' => 'Walk-in Credit Guy',
            'phone' => '03211234567',
            'credit_limit' => 5000,
            'opening_balance' => 250,
            'current_balance' => 250,
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($cashier)->get('/pos')
            ->assertOk()
            ->assertSee('Tax (% or Rs.):')
            ->assertSee('input_tax_percent')
            ->assertSee('input_tax_amount')
            ->assertSee('select_customer_id')
            ->assertSee('Walk-in Credit Guy');

        $this->actingAs($cashier)->get('/sales-hub')
            ->assertOk()
            ->assertSee('Customer Credit &amp; Receivables', false);

        $this->actingAs($cashier)->get('/customers')
            ->assertOk()
            ->assertSee('Walk-in Credit Guy')
            ->assertSee('250.00');

        $this->actingAs($cashier)->get('/customers/create')->assertOk();
        $this->actingAs($cashier)->get("/customers/{$customer->id}")
            ->assertOk()
            ->assertSee('Receive Credit Payment');
        $this->actingAs($cashier)->get("/customers/{$customer->id}/edit")->assertOk();

        $this->actingAs($cashier)->get('/sales')
            ->assertOk()
            ->assertSee('Pending Credit Due');

        $this->actingAs($admin)->get('/finance/payments/create')
            ->assertOk()
            ->assertSee('Select Credit Customer');
    }
}
