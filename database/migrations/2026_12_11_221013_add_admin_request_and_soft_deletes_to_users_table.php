<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'role')) {
                $table->string('role')->default('warga')->after('password'); // warga, mitra, admin
            }
            $table->string('admin_request_status')->default('none')->after('role'); // none, pending, approved, rejected
            $table->string('admin_unit')->nullable()->after('admin_request_status');
            $table->string('admin_phone')->nullable()->after('admin_unit');
            $table->text('admin_reason')->nullable()->after('admin_phone');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'admin_request_status',
                'admin_unit',
                'admin_phone',
                'admin_reason',
            ]);
        });
    }
};