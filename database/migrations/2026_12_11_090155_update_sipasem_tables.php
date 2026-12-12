<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1. Tambah role & kecamatan di tabel users
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'role')) {
                $table->enum('role', ['warga', 'mitra', 'admin'])->default('warga')->after('password');
            }
            if (!Schema::hasColumn('users', 'kecamatan')) {
                $table->string('kecamatan')->default('Wara')->after('role');
            }
            if (!Schema::hasColumn('users', 'nip')) {
                $table->string('nip')->nullable()->after('kecamatan');
            }
        });

        // 2. Tabel baru untuk Perbandingan Harga Bulan ke Bulan
        Schema::create('monthly_prices', function (Blueprint $table) {
            $table->id();
            $table->string('komoditas');
            $table->string('satuan');
            $table->integer('tahun');
            $table->tinyInteger('bulan'); // 1 - 12
            $table->string('nama_bulan');
            $table->integer('harga_rata_rata');
            $table->integer('het');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_prices');
    }
};