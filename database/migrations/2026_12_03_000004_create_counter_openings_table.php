<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counter_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->nullable()->constrained('shops')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('opened_date');
            $table->dateTime('opened_at');
            $table->timestamps();

            $table->unique(['user_id', 'opened_date']);
            $table->index(['shop_id', 'opened_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counter_openings');
    }
};
