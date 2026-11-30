<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Create feed_bag_decantings table
        if (!Schema::hasTable('feed_bag_decantings')) {
            Schema::create('feed_bag_decantings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
                $table->foreignId('bag_item_id')->constrained('inventory_items')->cascadeOnDelete();
                $table->foreignId('loose_item_id')->constrained('inventory_items')->cascadeOnDelete();
                $table->decimal('bags_used', 10, 2);
                $table->decimal('kg_produced', 12, 3);
                $table->decimal('waste_kg', 10, 3)->default(0.000);
                $table->decimal('cost_per_kg', 12, 2)->default(0.00);
                $table->decimal('selling_price_per_kg', 12, 2)->default(0.00);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['shop_id', 'created_at']);
            });
        }

        // 2. Enhance quantity precision to 3 decimal places for exact gram support (0.001 KG)
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->decimal('quantity', 14, 3)->default(0.000)->change();
            $table->decimal('sold_quantity', 14, 3)->default(0.000)->change();
            $table->decimal('alert_quantity', 14, 3)->default(0.000)->change();
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('quantity', 12, 3)->default(1.000)->change();
        });

        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->decimal('quantity', 14, 3)->change();
            $table->decimal('balance_before', 14, 3)->default(0.000)->change();
            $table->decimal('balance_after', 14, 3)->default(0.000)->change();
        });

        // 3. Seed Feed Permissions
        $now = now();
        $permissions = [
            [
                'name' => 'Feeds POS Counter',
                'slug' => 'feed.pos',
                'module' => 'feed',
                'description' => 'Access Feeds & Pets POS Counter with Bi-Directional Weight and Rupees calculator',
            ],
            [
                'name' => 'Feed Bag Decanting',
                'slug' => 'feed.decanting',
                'module' => 'feed',
                'description' => 'Decant sealed bulk sacks and bags into loose open feed stock in KG',
            ],
            [
                'name' => 'Feeds Desk Hub',
                'slug' => 'feed.hub',
                'module' => 'feed',
                'description' => 'Access Feeds & Pets shop module overview and metrics launchpad',
            ],
        ];

        foreach ($permissions as $perm) {
            $existing = DB::table('permissions')->where('slug', $perm['slug'])->first();
            if (!$existing) {
                $permId = DB::table('permissions')->insertGetId(array_merge($perm, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));

                // Auto-grant to admin and store-manager roles
                $roles = DB::table('roles')->whereIn('slug', ['admin', 'store-manager'])->get();
                foreach ($roles as $role) {
                    DB::table('permission_role')->insertOrIgnore([
                        'role_id' => $role->id,
                        'permission_id' => $permId,
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('feed_bag_decantings');

        $feedSlugs = ['feed.pos', 'feed.decanting', 'feed.hub'];
        $permIds = DB::table('permissions')->whereIn('slug', $feedSlugs)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permIds)->delete();
        DB::table('permissions')->whereIn('id', $permIds)->delete();
    }
};
