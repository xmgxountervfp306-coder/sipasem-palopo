<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            if (!Schema::hasColumn('stores', 'phone')) {
                $table->string('phone', 30)->nullable()->after('address');
            }
            if (!Schema::hasColumn('stores', 'operating_hours')) {
                $table->string('operating_hours', 80)->default('07:30 - 21:00 WITA')->after('phone');
            }
            if (!Schema::hasColumn('stores', 'delivery_option')) {
                $table->string('delivery_option', 100)->default('Ambil di Toko & Pesan Antar')->after('operating_hours');
            }
            if (!Schema::hasColumn('stores', 'description')) {
                $table->text('description')->nullable()->after('delivery_option');
            }
            if (!Schema::hasColumn('stores', 'profile_status')) {
                $table->string('profile_status', 30)->default('approved')->after('description');
            }
            if (!Schema::hasColumn('stores', 'pending_changes')) {
                $table->json('pending_changes')->nullable()->after('profile_status');
            }
        });

        if (!Schema::hasTable('sipasem_announcements')) {
            Schema::create('sipasem_announcements', function (Blueprint $table) {$table->id();
                $table->string('title');$table->text('message');
                $table->string('target_role', 30)->default('all'); // all, penjual, masyarakat$table->string('priority', 30)->default('info'); // info, penting, pasar_murah
                $table->string('sender_name')->default('Admin SIPASEM Palopo');$table->timestamps();
            });
        }

        if (!Schema::hasTable('order_inquiries')) {
            Schema::create('order_inquiries', function (Blueprint $table) {$table->id();
                $table->unsignedBigInteger('store_id');$table->string('buyer_name');
                $table->string('buyer_phone', 30);$table->string('delivery_method', 80);
                $table->string('payment_method', 80);$table->text('items_summary');
                $table->decimal('total_estimate', 12, 2)->default(0);$table->text('notes')->nullable();
                $table->string('status', 30)->default('baru');$table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_inquiries');
        Schema::dropIfExists('sipasem_announcements');
    }
};