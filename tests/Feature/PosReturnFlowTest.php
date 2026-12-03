<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Finance\Account;
use App\Models\Finance\JournalEntry;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosReturnFlowTest extends TestCase
{
    use RefreshDatabase;

    private function setupShopWithProducts(): array
    {
        $shop = Shop::create(['name' => 'Islamabad Mart', 'code' => 'ISB-01', 'status' => 'active']);
        $cashier = User::factory()->create(['shop_id' => $shop->id, 'role' => 'staff', 'status' => 'active']);
        $brand = Brand::create(['shop_id' => $shop->id, 'name' => 'Brand Z', 'status' => 'active', 'created_by' => $cashier->id]);
        $category = Category::create(['shop_id' => $shop->id, 'name' => 'Parts', 'status' => 'active', 'created_by' => $cashier->id]);

        $item1 = InventoryItem::create([
            'shop_id' => $shop->id,
            'item_name' => 'Air Filter Pro',
            'sku' => 'AF-100',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'quantity' => 5,
            'initial_quantity' => 10,
            'sold_quantity' => 5,
            'purchase_price' => 250,
            'selling_price' => 400,
            'status' => 'active',
            'created_by' => $cashier->id,
        ]);

        $item2 = InventoryItem::create([
            'shop_id' => $shop->id,
            'item_name' => 'Spark Plug X',
            'sku' => 'SP-200',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'quantity' => 0, // Out of stock, still returnable
            'initial_quantity' => 4,
            'sold_quantity' => 4,
            'purchase_price' => 150,
            'selling_price' => 300,
            'status' => 'active',
            'created_by' => $cashier->id,
        ]);

        return [$shop, $cashier, $item1, $item2];
    }

    public function test_pos_direct_product_return_restocks_items_logs_transaction_and_posts_journal(): void
    {
        [$shop, $cashier, $item1, $item2] = $this->setupShopWithProducts();
        Account::ensureStandardAccountsExistForShop($shop->id);

        // Seed initial balances
        Account::where('shop_id', $shop->id)->where('code', '1001')->update(['current_balance' => 5000]);
        Account::where('shop_id', $shop->id)->where('code', '4001')->update(['current_balance' => 5000]);

        $response = $this->actingAs($cashier)->post('/sales-returns', [
            'items' => [
                [
                    'inventory_item_id' => $item1->id,
                    'quantity' => 2,
                    'unit_price' => 400,
                ],
                [
                    'inventory_item_id' => $item2->id,
                    'quantity' => 1,
                    'unit_price' => 300,
                ],
            ],
            'refund_method' => 'cash',
            'reason' => 'Defective / Damaged',
            'customer_name' => 'Usman Tariq',
            'customer_phone' => '03005556677',
            'notes' => 'Returned at counter',
        ]);

        $response->assertRedirect();

        $saleReturn = SaleReturn::firstOrFail();
        $this->assertEquals('RET-1001', $saleReturn->return_no);
        $this->assertEquals(1100.00, (float) $saleReturn->total_refund);
        $this->assertEquals('cash', $saleReturn->refund_method);

        $item1->refresh();
        $item2->refresh();
        $this->assertEquals(7, (float) $item1->quantity);
        $this->assertEquals(3, (float) $item1->sold_quantity);
        $this->assertEquals(1, (float) $item2->quantity);
        $this->assertEquals(3, (float) $item2->sold_quantity);

        $this->assertDatabaseHas('inventory_transactions', [
            'shop_id' => $shop->id,
            'inventory_item_id' => $item1->id,
            'transaction_type' => InventoryTransaction::TYPE_CUSTOMER_RETURN,
            'quantity' => 2,
            'balance_before' => 5,
            'balance_after' => 7,
        ]);

        // Journal entry reversed Cash (1001) and Sales Revenue (4001) by 1100
        $cashAcc = Account::where('shop_id', $shop->id)->where('code', '1001')->firstOrFail();
        $salesAcc = Account::where('shop_id', $shop->id)->where('code', '4001')->firstOrFail();
        $this->assertEquals(3900.00, (float) $cashAcc->current_balance);
        $this->assertEquals(3900.00, (float) $salesAcc->current_balance);
        $this->assertDatabaseHas('journal_entries', [
            'shop_id' => $shop->id,
            'reference_type' => 'sale_return',
            'reference_id' => $saleReturn->id,
            'total_debit' => 1100,
        ]);

        // Return slip and history pages render cleanly
        $this->actingAs($cashier)->get("/sales-returns/{$saleReturn->id}")
            ->assertOk()
            ->assertSee('RET-1001')
            ->assertSee('Air Filter Pro')
            ->assertSee('1,100.00');

        $this->actingAs($cashier)->get("/sales-returns/{$saleReturn->id}/receipt")
            ->assertOk()
            ->assertSee('SALES RETURN SLIP')
            ->assertSee('RET-1001');

        $this->actingAs($cashier)->get('/sales-returns')
            ->assertOk()
            ->assertSee('RET-1001');
    }

    public function test_pos_invoice_linked_return_with_credit_adjustment_updates_invoice_and_customer_balance(): void
    {
        [$shop, $cashier, $item1, $item2] = $this->setupShopWithProducts();
        Account::ensureStandardAccountsExistForShop($shop->id);

        // Perform a credit sale of 3 units @ 400 = 1200
        $this->actingAs($cashier)->post('/sales', [
            'items' => [
                [
                    'inventory_item_id' => $item1->id,
                    'quantity' => 3,
                    'unit_price' => 400,
                ],
            ],
            'payment_method' => 'credit',
            'customer_name' => 'Kamran Ali',
            'customer_phone' => '03112223344',
        ])->assertRedirect();

        $sale = Sale::firstOrFail();
        $customer = Customer::firstOrFail();
        $this->assertEquals(1200.00, (float) $sale->due_amount);
        $this->assertEquals(1200.00, (float) $customer->current_balance);

        // Invoice items JSON endpoint returns remaining returnable qty = 3
        $this->actingAs($cashier)->getJson("/sales-returns/invoice-items/{$sale->id}")
            ->assertOk()
            ->assertJsonPath('invoice_no', $sale->invoice_no)
            ->assertJsonPath('items.0.remaining_quantity', 3);

        // Attempt to return 4 units (> 3 sold) -> blocked
        $this->actingAs($cashier)->post('/sales-returns', [
            'sale_id' => $sale->id,
            'customer_id' => $customer->id,
            'items' => [
                [
                    'inventory_item_id' => $item1->id,
                    'quantity' => 4,
                    'unit_price' => 400,
                ],
            ],
            'refund_method' => 'credit_adjustment',
            'reason' => 'Excess Quantity Purchased',
        ])->assertSessionHasErrors('items');

        // Return 2 units @ 400 = 800 via credit_adjustment
        $this->actingAs($cashier)->post('/sales-returns', [
            'sale_id' => $sale->id,
            'customer_id' => $customer->id,
            'items' => [
                [
                    'inventory_item_id' => $item1->id,
                    'quantity' => 2,
                    'unit_price' => 400,
                ],
            ],
            'refund_method' => 'credit_adjustment',
            'reason' => 'Wrong Item / Specification',
        ])->assertRedirect();

        $sale->refresh();
        $customer->refresh();
        $item1->refresh();

        $this->assertEquals(400.00, (float) $sale->due_amount);
        $this->assertEquals(400.00, (float) $customer->current_balance);
        // Stock: started 5 -> sold 3 (2) -> returned 2 (4)
        $this->assertEquals(4, (float) $item1->quantity);

        // Invoice items endpoint now reports remaining_quantity = 1
        $this->actingAs($cashier)->getJson("/sales-returns/invoice-items/{$sale->id}")
            ->assertOk()
            ->assertJsonPath('items.0.remaining_quantity', 1);

        // AR account (1100) reduced from 1200 to 400
        $arAcc = Account::where('shop_id', $shop->id)->where('code', '1100')->firstOrFail();
        $this->assertEquals(400.00, (float) $arAcc->current_balance);
    }

    public function test_pos_screen_renders_return_button_and_return_flow_elements(): void
    {
        [$shop, $cashier, $item1, $item2] = $this->setupShopWithProducts();

        $this->actingAs($cashier)->get('/pos')
            ->assertOk()
            ->assertSee('btn_toggle_return_mode')
            ->assertSee('pos_return_form')
            ->assertSee('return_product_picker')
            ->assertSee('Spark Plug X');
    }

    public function test_sales_returns_are_strictly_isolated_by_shop(): void
    {
        [$shop1, $cashier1, $item1, $item2] = $this->setupShopWithProducts();
        $shop2 = Shop::create(['name' => 'Multan Branch', 'code' => 'MUX-01', 'status' => 'active']);
        $cashier2 = User::factory()->create(['shop_id' => $shop2->id, 'role' => 'staff', 'status' => 'active']);

        $ret = SaleReturn::create([
            'shop_id' => $shop1->id,
            'return_no' => 'RET-1001',
            'total_items' => 1,
            'total_refund' => 400,
            'refund_method' => 'cash',
            'reason' => 'Damaged',
            'created_by' => $cashier1->id,
        ]);

        $this->actingAs($cashier2)->get("/sales-returns/{$ret->id}")->assertForbidden();
        $this->actingAs($cashier2)->get('/sales-returns')
            ->assertOk()
            ->assertDontSee('RET-1001');
    }
}
