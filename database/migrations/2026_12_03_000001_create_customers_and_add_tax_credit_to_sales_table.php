<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('phone', 50)->nullable();
            $table->string('email', 100)->nullable();
            $table->text('address')->nullable();
            $table->decimal('credit_limit', 12, 2)->default(0.00);
            $table->decimal('opening_balance', 12, 2)->default(0.00);
            $table->decimal('current_balance', 12, 2)->default(0.00);
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['shop_id', 'name']);
            $table->index(['shop_id', 'phone']);
            $table->index(['shop_id', 'status']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('invoice_no')->constrained('customers')->nullOnDelete();
            $table->decimal('tax_amount', 12, 2)->default(0.00)->after('discount');
            $table->string('payment_status', 20)->default('paid')->after('payment_method');
            $table->decimal('due_amount', 12, 2)->default(0.00)->after('change_amount');

            $table->index(['shop_id', 'payment_status']);
            $table->index(['shop_id', 'customer_id']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('supplier_id')->constrained('customers')->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->after('customer_id')->constrained('sales')->nullOnDelete();

            $table->index(['shop_id', 'customer_id']);
            $table->index(['shop_id', 'sale_id']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['shop_id', 'sale_id']);
            $table->dropIndex(['shop_id', 'customer_id']);
            $table->dropForeign(['sale_id']);
            $table->dropForeign(['customer_id']);
            $table->dropColumn(['customer_id', 'sale_id']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['shop_id', 'customer_id']);
            $table->dropIndex(['shop_id', 'payment_status']);
            $table->dropForeign(['customer_id']);
            $table->dropColumn(['customer_id', 'tax_amount', 'payment_status', 'due_amount']);
        });

        Schema::dropIfExists('customers');
    }
};
