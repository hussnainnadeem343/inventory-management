<?php

namespace App\Http\Controllers\Feed;

use App\Http\Controllers\Controller;
use App\Models\Feed\FeedBagDecanting;
use App\Models\InventoryItem;
use App\Models\Sale;
use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FeedHubController extends Controller
{
    protected function getActiveShopId(): ?int
    {
        $user = auth()->user();
        if ($user->shop_id) {
            return $user->shop_id;
        }

        $sessionShopId = session('dashboard_shop_id');
        if ($sessionShopId) {
            return (int) $sessionShopId;
        }

        return Shop::where('status', 'active')->first()?->id;
    }

    /**
     * Display the Pets & Feeds Shop Module Hub (Launchpad).
     */
    public function __invoke(Request $request): View
    {
        $shopId = $this->getActiveShopId();
        $shop = Shop::find($shopId);

        $looseFeedCount = InventoryItem::forShop($shopId)->loose()->count();
        $looseFeedStockKg = (float) InventoryItem::forShop($shopId)->loose()->sum('quantity');

        $sealedBagsCount = (float) InventoryItem::forShop($shopId)->bag()->sum('quantity');

        $todayFeedSales = (float) Sale::where('shop_id', $shopId)
            ->where('invoice_no', 'like', 'PF-%')
            ->whereDate('created_at', today())
            ->sum('total_amount');

        $decantingsCount = FeedBagDecanting::forShop($shopId)->count();

        $stats = compact('looseFeedCount', 'looseFeedStockKg', 'sealedBagsCount', 'todayFeedSales', 'decantingsCount');

        return view('feed.hub', compact('shop', 'stats'));
    }
}
