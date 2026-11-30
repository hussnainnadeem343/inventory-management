<?php

namespace App\Http\Controllers\Feed;

use App\Http\Controllers\Controller;
use App\Models\Feed\FeedBagDecanting;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Shop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FeedDecantingController extends Controller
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

    public function index(Request $request): View
    {
        $shopId = $this->getActiveShopId();

        $decantings = FeedBagDecanting::forShop($shopId)
            ->with(['bagItem', 'looseItem', 'creator'])
            ->latest('id')
            ->paginate(15);

        // Fetch candidate sealed bulk bags (stock > 0)
        $bagProducts = InventoryItem::forShop($shopId)
            ->bag()
            ->where('quantity', '>', 0)
            ->orderBy('item_name')
            ->get();

        // If no items matched strictly by bag() scope, fetch all non-loose items with stock as fallback candidates
        if ($bagProducts->isEmpty()) {
            $bagProducts = InventoryItem::forShop($shopId)
                ->standard()
                ->where('quantity', '>', 0)
                ->orderBy('item_name')
                ->get();
        }

        // Fetch candidate products explicitly marked as loose feed (or unit KG/GRAM)
        $looseProducts = InventoryItem::forShop($shopId)
            ->loose()
            ->orderBy('item_name')
            ->get();

        // If no loose items yet, get all items with unit KG
        if ($looseProducts->isEmpty()) {
            $looseProducts = InventoryItem::forShop($shopId)
                ->whereIn('unit', ['KG', 'GRAM', 'kg', 'gm'])
                ->orderBy('item_name')
                ->get();
        }

        $stats = [
            'total_decantings' => FeedBagDecanting::forShop($shopId)->count(),
            'total_bags' => (float) FeedBagDecanting::forShop($shopId)->sum('bags_used'),
            'total_kg' => (float) FeedBagDecanting::forShop($shopId)->sum('kg_produced'),
        ];

        return view('feed.decanting.index', compact('decantings', 'bagProducts', 'looseProducts', 'stats'));
    }

    public function store(Request $request): RedirectResponse
    {
        $shopId = $this->getActiveShopId();
        $user = auth()->user();

        $validated = $request->validate([
            'bag_item_id' => 'required|exists:inventory_items,id',
            'loose_item_id' => 'required|exists:inventory_items,id|different:bag_item_id',
            'bags_used' => 'required|numeric|min:0.01',
            'kg_produced' => 'required|numeric|min:0.001',
            'waste_kg' => 'nullable|numeric|min:0',
            'selling_price_per_kg' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $summaryMessage = '';

        DB::transaction(function () use ($validated, $shopId, $user, &$summaryMessage) {
            $bagItem = InventoryItem::forShop($shopId)->lockForUpdate()->findOrFail($validated['bag_item_id']);
            $looseItem = InventoryItem::forShop($shopId)->lockForUpdate()->findOrFail($validated['loose_item_id']);

            $bagsUsed = (float) $validated['bags_used'];
            $kgProduced = (float) $validated['kg_produced'];
            $wasteKg = (float) ($validated['waste_kg'] ?? 0);

            if ((float) $bagItem->quantity < $bagsUsed) {
                throw ValidationException::withMessages([
                    'bags_used' => "Insufficient sealed bag stock! Available: {$bagItem->quantity} " . ($bagItem->unit ?: 'Bags'),
                ]);
            }

            // Calculate cost per loose KG based on bag purchase cost
            $totalBagCost = $bagsUsed * (float) ($bagItem->purchase_price ?? 0);
            $costPerKg = $kgProduced > 0 ? round($totalBagCost / $kgProduced, 2) : 0;

            // Calculate selling price per loose KG based on bag selling price (or user-supplied override)
            if (isset($validated['selling_price_per_kg']) && (float) $validated['selling_price_per_kg'] > 0) {
                $sellingPricePerKg = (float) $validated['selling_price_per_kg'];
            } elseif ($bagItem->selling_price && (float) $bagItem->selling_price > 0) {
                $totalBagSelling = $bagsUsed * (float) $bagItem->selling_price;
                $sellingPricePerKg = $kgProduced > 0 ? round($totalBagSelling / $kgProduced, 2) : (float) ($looseItem->selling_price ?? 0);
            } else {
                $sellingPricePerKg = (float) ($looseItem->selling_price ?? 0);
            }

            // 1. Decrement Sealed Bag Stock
            $oldBagStock = (float) $bagItem->quantity;
            $newBagStock = max(0, $oldBagStock - $bagsUsed);
            $bagItem->update(['quantity' => $newBagStock]);

            InventoryTransaction::create([
                'shop_id' => $shopId,
                'inventory_item_id' => $bagItem->id,
                'transaction_type' => InventoryTransaction::TYPE_STOCK_OUT,
                'quantity' => -$bagsUsed,
                'balance_before' => $oldBagStock,
                'balance_after' => $newBagStock,
                'unit_cost' => $bagItem->purchase_price ?? 0,
                'notes' => "Decanted {$bagsUsed} bag(s) into {$kgProduced} KG loose feed",
                'created_by' => $user->id,
            ]);

            // 2. Increment Loose Feed Stock & Ensure is_loose Flag
            $oldLooseStock = (float) $looseItem->quantity;
            $newLooseStock = $oldLooseStock + $kgProduced;

            $looseUpdate = [
                'quantity' => $newLooseStock,
                'is_loose' => true,
                'product_type' => 'loose',
            ];

            if (empty($looseItem->unit)) {
                $looseUpdate['unit'] = 'KG';
            }

            if ($costPerKg > 0) {
                $looseUpdate['purchase_price'] = $costPerKg;
            }
            if ($sellingPricePerKg > 0) {
                $looseUpdate['selling_price'] = $sellingPricePerKg;
            }
            $looseItem->update($looseUpdate);

            InventoryTransaction::create([
                'shop_id' => $shopId,
                'inventory_item_id' => $looseItem->id,
                'transaction_type' => InventoryTransaction::TYPE_STOCK_IN,
                'quantity' => $kgProduced,
                'balance_before' => $oldLooseStock,
                'balance_after' => $newLooseStock,
                'unit_cost' => $costPerKg,
                'notes' => "Received {$kgProduced} KG loose feed from {$bagsUsed} {$bagItem->item_name}",
                'created_by' => $user->id,
            ]);

            // 3. Log Decanting Record
            FeedBagDecanting::create([
                'shop_id' => $shopId,
                'bag_item_id' => $bagItem->id,
                'loose_item_id' => $looseItem->id,
                'bags_used' => $bagsUsed,
                'kg_produced' => $kgProduced,
                'waste_kg' => $wasteKg,
                'cost_per_kg' => $costPerKg,
                'selling_price_per_kg' => $sellingPricePerKg,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            $summaryMessage = "Bag opened successfully! Decanted {$bagsUsed} bag(s) of '{$bagItem->item_name}' into {$kgProduced} KG loose feed. Loose stock is now " . number_format($newLooseStock, 3) . " KG (Rate: Rs. " . number_format($sellingPricePerKg, 2) . "/KG).";
        });

        return back()->with('success', $summaryMessage ?: 'Bag decanted successfully! Loose feed stock updated.');
    }
}
