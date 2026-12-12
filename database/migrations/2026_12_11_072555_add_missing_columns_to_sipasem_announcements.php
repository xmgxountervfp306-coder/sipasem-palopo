<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sipasem_announcements', function (Blueprint $table) {
            if (!Schema::hasColumn('sipasem_announcements', 'target_role')) {
                $table->string('target_role', 30)->default('all')->after('message');
            }
            if (!Schema::hasColumn('sipasem_announcements', 'priority')) {
                $table->string('priority', 30)->default('info')->after('target_role');
            }
            if (!Schema::hasColumn('sipasem_announcements', 'sender_name')) {
                $table->string('sender_name')->default('Admin SIPASEM Palopo')->after('priority');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sipasem_announcements', function (Blueprint $table) {
            $table->dropColumn(['target_role', 'priority', 'sender_name']);
        });
    }
};