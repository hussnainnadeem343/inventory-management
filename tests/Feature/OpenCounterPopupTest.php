<?php

namespace Tests\Feature;

use App\Models\CounterOpening;
use App\Models\Shop;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenCounterPopupTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_shows_open_counter_popup_once_per_day_and_does_not_auto_open(): void
    {
        $shop = Shop::create(['name' => 'Retail Mart', 'code' => 'RET-OC-1', 'status' => 'active']);
        $cashier = User::factory()->create(['shop_id' => $shop->id, 'role' => 'staff', 'status' => 'active']);

        // 1. First visit today: popup should show, and counter MUST remain closed in DB
        $firstVisit = $this->actingAs($cashier)->get('/pos');
        $firstVisit->assertOk()
            ->assertSee('Open Counter')
            ->assertSee('btnConfirmOpenCounter')
            ->assertSee('const shouldShowFromServer = true;', false);

        $this->assertDatabaseCount('counter_openings', 0);

        // 2. Refresh / revisit without clicking Open Counter: popup must NOT show again today, counter still closed
        $secondVisit = $this->actingAs($cashier)->get('/pos');
        $secondVisit->assertOk()
            ->assertSee('const shouldShowFromServer = false;', false);

        $this->assertDatabaseCount('counter_openings', 0);

        // 3. User explicitly clicks "Open Counter" button
        $openRes = $this->actingAs($cashier)->postJson('/pos/open-counter', ['shop_id' => $shop->id]);
        $openRes->assertOk()
            ->assertJson([
                'success' => true,
                'already_opened' => false,
            ]);

        $this->assertDatabaseCount('counter_openings', 1);
        $this->assertDatabaseHas('counter_openings', [
            'shop_id' => $shop->id,
            'user_id' => $cashier->id,
        ]);

        // 4. Calling open-counter again same day does not create a duplicate row
        $repeatOpen = $this->actingAs($cashier)->postJson('/pos/open-counter', ['shop_id' => $shop->id]);
        $repeatOpen->assertOk()
            ->assertJson([
                'success' => true,
                'already_opened' => true,
            ]);

        $this->assertDatabaseCount('counter_openings', 1);
    }

    public function test_each_user_gets_independent_daily_popup_and_next_day_resets(): void
    {
        $shop = Shop::create(['name' => 'Multi Cashier Store', 'code' => 'MCS-01', 'status' => 'active']);
        $userA = User::factory()->create(['shop_id' => $shop->id, 'role' => 'staff', 'status' => 'active']);
        $userB = User::factory()->create(['shop_id' => $shop->id, 'role' => 'staff', 'status' => 'active']);

        // User A opens counter today
        $this->actingAs($userA)->get('/pos')->assertSee('const shouldShowFromServer = true;', false);
        $this->actingAs($userA)->postJson('/pos/open-counter')->assertOk();

        // User B still sees popup today and can open their own counter
        $this->actingAs($userB)->get('/pos')->assertSee('const shouldShowFromServer = true;', false);
        $this->actingAs($userB)->postJson('/pos/open-counter')->assertOk();

        $this->assertDatabaseCount('counter_openings', 2);

        // Next day: User A sees popup again
        Carbon::setTestNow(now()->addDay());
        try {
            $this->actingAs($userA)->get('/pos')
                ->assertOk()
                ->assertSee('const shouldShowFromServer = true;', false);

            $this->actingAs($userA)->postJson('/pos/open-counter')
                ->assertOk()
                ->assertJson(['already_opened' => false]);

            $this->assertDatabaseCount('counter_openings', 3);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_lube_pos_shows_open_counter_popup_once_per_day_and_opens_on_click(): void
    {
        $lubeShop = Shop::create([
            'name' => 'Apex Lube Station',
            'code' => 'LUBE-OC-1',
            'business_type' => 'Lube (Oil Changing) Station',
            'status' => 'active',
        ]);
        $admin = User::factory()->create(['shop_id' => $lubeShop->id, 'role' => 'shop_admin', 'status' => 'active']);

        // First visit to Lube Counter POS shows popup, counter remains closed
        $this->actingAs($admin)->get('/lube/pos')
            ->assertOk()
            ->assertSee('Open Counter')
            ->assertSee('btnConfirmOpenCounter')
            ->assertSee('const shouldShowFromServer = true;', false);

        $this->assertDatabaseCount('counter_openings', 0);

        // Refresh / revisit does not show popup again
        $this->actingAs($admin)->get('/lube/pos')
            ->assertOk()
            ->assertSee('const shouldShowFromServer = false;', false);

        // Clicking Open Counter opens it
        $this->actingAs($admin)->postJson('/pos/open-counter', ['shop_id' => $lubeShop->id])
            ->assertOk()
            ->assertJson(['success' => true, 'already_opened' => false]);

        $this->assertDatabaseHas('counter_openings', [
            'shop_id' => $lubeShop->id,
            'user_id' => $admin->id,
        ]);
    }
}
