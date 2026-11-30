<?php

namespace App\Models\Feed;

use App\Models\InventoryItem;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedBagDecanting extends Model
{
    use HasFactory;

    protected $table = 'feed_bag_decantings';

    protected $fillable = [
        'shop_id',
        'bag_item_id',
        'loose_item_id',
        'bags_used',
        'kg_produced',
        'waste_kg',
        'cost_per_kg',
        'selling_price_per_kg',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'bags_used' => 'decimal:2',
            'kg_produced' => 'decimal:3',
            'waste_kg' => 'decimal:3',
            'cost_per_kg' => 'decimal:2',
            'selling_price_per_kg' => 'decimal:2',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function bagItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'bag_item_id');
    }

    public function looseItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'loose_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForShop(Builder $query, ?int $shopId = null): Builder
    {
        $shopId = $shopId ?? auth()->user()?->shop_id;

        return $shopId ? $query->where('feed_bag_decantings.shop_id', $shopId) : $query;
    }
}
