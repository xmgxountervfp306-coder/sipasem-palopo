<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('store_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('commodity_id')->constrained('commodities')->cascadeOnDelete();
            $table->unsignedInteger('price');
            $table->unsignedInteger('stock_qty');
            $table->enum('validation_status', ['tervalidasi', 'menunggu', 'ditolak'])->default('menunggu');
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'commodity_id']); // 1 komoditas unik per toko
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_stocks');
    }
};
