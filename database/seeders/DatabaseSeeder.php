<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\CheapMarket;
use App\Models\Commodity;
use App\Models\PriceReport;
use App\Models\Store;
use App\Models\StoreStock;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Akun Uji 3 Role
        $admin = User::create([
            'name' => 'Admin Disdag Palopo',
            'email' => 'admin@sipasem.test',
            'password' => Hash::make('Admin123!'),
            'role' => 'admin',
            'phone' => '081200000001',
        ]);

        $penjual1 = User::create([
            'name' => 'Haji Rahman (Toko Berkah)',
            'email' => 'penjual@sipasem.test',
            'password' => Hash::make('Penjual123!'),
            'role' => 'penjual',
            'phone' => '081200000002',
        ]);

        $penjual2 = User::create([
            'name' => 'Ibu Sari (Kios Sentral)',
            'email' => 'sari@sipasem.test',
            'password' => Hash::make('Penjual123!'),
            'role' => 'penjual',
            'phone' => '081200000003',
        ]);

        $warga = User::create([
            'name' => 'Muhammad Fathir',
            'email' => 'warga@sipasem.test',
            'password' => Hash::make('Warga123!'),
            'role' => 'masyarakat',
            'phone' => '081200000004',
        ]);

        // 2. Kategori Sembako
        $catBeras = Category::create(['name' => 'Beras & Biji-bijian', 'slug' => 'beras']);
        $catMinyak = Category::create(['name' => 'Minyak & Lemak', 'slug' => 'minyak']);
        $catGula = Category::create(['name' => 'Gula & Pemanis', 'slug' => 'gula']);
        $catProtein = Category::create(['name' => 'Telur & Protein', 'slug' => 'protein']);

        // 3. Komoditas Master + Harga HET
        $berasPremium = Commodity::create(['category_id' => $catBeras->id, 'name' => 'Beras Premium Lokal', 'unit' => 'kg', 'het_price' => 14900]);
        $berasMedium = Commodity::create(['category_id' => $catBeras->id, 'name' => 'Beras Medium SPHP', 'unit' => 'kg', 'het_price' => 12500]);
        $minyakKita = Commodity::create(['category_id' => $catMinyak->id, 'name' => 'Minyak Goreng Minyakita', 'unit' => 'liter', 'het_price' => 15700]);
        $gulaPasir = Commodity::create(['category_id' => $catGula->id, 'name' => 'Gula Pasir Kristal Putih', 'unit' => 'kg', 'het_price' => 17500]);
        $telurAyam = Commodity::create(['category_id' => $catProtein->id, 'name' => 'Telur Ayam Ras', 'unit' => 'rak', 'het_price' => 54000]);

        // 4. Toko Sembako (Koordinat sekitar Kota Palopo)
        $toko1 = Store::create([
            'user_id' => $penjual1->id,
            'name' => 'Toko Sembako Berkah Wara',
            'address' => 'Jl. Andi Djemma No. 45, Wara',
            'district' => 'Wara',
            'latitude' => -2.9942000,
            'longitude' => 120.1958000,
            'is_verified' => true,
        ]);

        $toko2 = Store::create([
            'user_id' => $penjual2->id,
            'name' => 'Kios Pangan Pasar Andi Tadda',
            'address' => 'Jl. Tandipau, Wara Timur',
            'district' => 'Wara Timur',
            'latitude' => -3.0015000,
            'longitude' => 120.2012000,
            'is_verified' => true,
        ]);

        // 5. Stok & Harga Real-Time per Toko
        $s1 = StoreStock::create([
            'store_id' => $toko1->id, 'commodity_id' => $berasPremium->id,
            'price' => 14500, 'stock_qty' => 120, 'validation_status' => 'tervalidasi',
            'validated_by' => $admin->id, 'validated_at' => now(),
        ]);
        StoreStock::create([
            'store_id' => $toko1->id, 'commodity_id' => $minyakKita->id,
            'price' => 15500, 'stock_qty' => 85, 'validation_status' => 'tervalidasi',
            'validated_by' => $admin->id, 'validated_at' => now(),
        ]);
        StoreStock::create([
            'store_id' => $toko1->id, 'commodity_id' => $gulaPasir->id,
            'price' => 17000, 'stock_qty' => 60, 'validation_status' => 'tervalidasi',
            'validated_by' => $admin->id, 'validated_at' => now(),
        ]);
        StoreStock::create([
            'store_id' => $toko1->id, 'commodity_id' => $telurAyam->id,
            'price' => 53000, 'stock_qty' => 30, 'validation_status' => 'menunggu',
        ]);

        StoreStock::create([
            'store_id' => $toko2->id, 'commodity_id' => $berasPremium->id,
            'price' => 14800, 'stock_qty' => 95, 'validation_status' => 'tervalidasi',
            'validated_by' => $admin->id, 'validated_at' => now(),
        ]);
        StoreStock::create([
            'store_id' => $toko2->id, 'commodity_id' => $berasMedium->id,
            'price' => 12500, 'stock_qty' => 200, 'validation_status' => 'tervalidasi',
            'validated_by' => $admin->id, 'validated_at' => now(),
        ]);
        StoreStock::create([
            'store_id' => $toko2->id, 'commodity_id' => $minyakKita->id,
            'price' => 16000, 'stock_qty' => 18, 'validation_status' => 'menunggu',
        ]);
        StoreStock::create([
            'store_id' => $toko2->id, 'commodity_id' => $gulaPasir->id,
            'price' => 17500, 'stock_qty' => 50, 'validation_status' => 'tervalidasi',
            'validated_by' => $admin->id, 'validated_at' => now(),
        ]);
        StoreStock::create([
            'store_id' => $toko2->id, 'commodity_id' => $telurAyam->id,
            'price' => 52000, 'stock_qty' => 45, 'validation_status' => 'tervalidasi',
            'validated_by' => $admin->id, 'validated_at' => now(),
        ]);

        // 6. Informasi Pasar Murah
        CheapMarket::create([
            'created_by' => $admin->id,
            'title' => 'Gerakan Pangan Murah (GPM) Kota Palopo',
            'location_name' => 'Lapangan Pancasila Palopo',
            'address' => 'Jl. Andi Djemma, Tompotikka, Wara',
            'latitude' => -2.9925000,
            'longitude' => 120.1969000,
            'event_date' => now()->addDays(3)->toDateString(),
            'operational_hours' => '08:00 - 14:00 WITA',
            'description' => 'Tersedia Beras SPHP 5kg Rp 58.000, Minyakita Rp 15.000/L, dan Gula Pasir Rp 16.500/kg. Bawa KTP Palopo.',
            'status' => 'aktif',
        ]);

        // 7. Laporan Validasi Masyarakat
        PriceReport::create([
            'user_id' => $warga->id,
            'store_stock_id' => $s1->id,
            'reported_price' => 14500,
            'is_stock_available' => true,
            'notes' => 'Harga dan stok sesuai saat saya belanja pagi ini.',
            'status' => 'diterima',
        ]);
    }
}