<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PalopoStoresSeeder extends Seeder
{
    public function run(): void
    {
        $commodities = DB::table('commodities')->get();
        if ($commodities->isEmpty()) {
            return;
        }

        $storesData = [
            [
                'name' => 'UD Bintang Sembako Andi Djemma',
                'district' => 'Wara',
                'address' => 'Jl. Andi Djemma No. 42, Tompotikka, Kec. Wara',
                'lat' => -2.9938,
                'lng' => 120.1955,
                'phone' => '081241112201',
                'operating_hours' => '07:00 - 21:30 WITA',
                'delivery_option' => 'Ambil di Toko & Pesan Antar',
                'description' => 'Toko sembako keluarga pusat kota Palopo, stok beras lokal dan minyak goreng lengkap setiap hari.',
            ],
            [
                'name' => 'Kios Pangan Berkah Pontap',
                'district' => 'Wara Timur',
                'address' => 'Jl. Yos Sudarso No. 18, Pontap, Kec. Wara Timur',
                'lat' => -2.9905,
                'lng' => 120.2072,
                'phone' => '081241112202',
                'operating_hours' => '06:30 - 20:30 WITA',
                'delivery_option' => 'Ambil di Toko & Pesan Antar',
                'description' => 'Melayani eceran maupun paket belanja mingguan rumah tangga area Wara Timur.',
            ],
            [
                'name' => 'Toko Keluarga Lagaligo',
                'district' => 'Wara Selatan',
                'address' => 'Jl. Dr. Ratulangi Km. 3, Songka, Kec. Wara Selatan',
                'lat' => -3.0145,
                'lng' => 120.2015,
                'phone' => '081241112203',
                'operating_hours' => '07:30 - 21:00 WITA',
                'delivery_option' => 'Ambil di Toko & Booking Stok',
                'description' => 'Harga bersahabat sesuai acuan HET pemerintah, mudah dijangkau dari jalan poros.',
            ],
            [
                'name' => 'Grosir & Eceran Salobulo',
                'district' => 'Wara Utara',
                'address' => 'Jl. Kelapa No. 11, Salobulo, Kec. Wara Utara',
                'lat' => -2.9765,
                'lng' => 120.1932,
                'phone' => '081241112204',
                'operating_hours' => '07:00 - 21:00 WITA',
                'delivery_option' => 'Ambil di Toko & Pesan Antar',
                'description' => 'Sedia beras SPHP, telur ayam ras segar peternak lokal, gula pasir, dan minyakita.',
            ],
            [
                'name' => 'Warung Sembako Rampoang Jaya',
                'district' => 'Bara',
                'address' => 'Jl. Dr. Ratulangi Utara No. 89, Rampoang, Kec. Bara',
                'lat' => -2.9570,
                'lng' => 120.1865,
                'phone' => '081241112205',
                'operating_hours' => '07:00 - 22:00 WITA',
                'delivery_option' => 'Ambil di Toko & Pesan Antar',
                'description' => 'Melayani warga Kecamatan Bara dan sekitarnya dengan layanan pesan antar cepat.',
            ],
            [
                'name' => 'Kios Tani & Pangan Mungkajang',
                'district' => 'Mungkajang',
                'address' => 'Jl. Lasinrang No. 14, Mungkajang, Kec. Mungkajang',
                'lat' => -3.0040,
                'lng' => 120.1810,
                'phone' => '081241112206',
                'operating_hours' => '07:00 - 20:00 WITA',
                'delivery_option' => 'Ambil di Toko & Booking Stok',
                'description' => 'Beras panen petani lokal Palopo dan kebutuhan dapur harian harga terjangkau.',
            ],
        ];

        foreach ($storesData as $idx => $s) {
            $email = 'penjual' . ($idx + 10) . '@sipasem.id';
            $userId = DB::table('users')->where('email', $email)->value('id');

            if (!$userId) {
                $userId = DB::table('users')->insertGetId([
                    'name' => 'Pemilik ' . $s['name'],
                    'email' => $email,
                    'password' => Hash::make('password123'),
                    'role' => 'penjual',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $storeId = DB::table('stores')->where('name', $s['name'])->value('id');
            if (!$storeId) {
                $storeId = DB::table('stores')->insertGetId([
                    'user_id' => $userId,
                    'name' => $s['name'],
                    'district' => $s['district'],
                    'address' => $s['address'],
                    'latitude' => $s['lat'],
                    'longitude' => $s['lng'],
                    'phone' => $s['phone'],
                    'operating_hours' => $s['operating_hours'],
                    'delivery_option' => $s['delivery_option'],
                    'description' => $s['description'],
                    'profile_status' => 'approved',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($commodities as $c) {
                $exists = DB::table('store_stocks')
                    ->where('store_id', $storeId)
                    ->where('commodity_id', $c->id)
                    ->exists();

                if (!$exists) {
                    $delta = (($idx % 3) - 1) * 500;
                    $price = max(1000, (float) $c->het_price + $delta);
                    DB::table('store_stocks')->insert([
                        'store_id' => $storeId,
                        'commodity_id' => $c->id,
                        'price' => $price,
                        'stock_qty' => 35 + ($idx * 12),
                        'validation_status' => 'tervalidasi',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        if (DB::table('sipasem_announcements')->count() === 0) {
            DB::table('sipasem_announcements')->insert([
                [
                    'title' => 'Selamat Datang di SIPASEM Kota Palopo',
                    'message' => 'Gunakan fitur Daftar Belanja untuk membandingkan harga antar toko sebelum berangkat atau hubungi penjual langsung via WhatsApp.',
                    'target_role' => 'all',
                    'priority' => 'info',
                    'sender_name' => 'Tim Pengembang & Admin SIPASEM',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'title' => 'Pembaruan Profil Toko Wajib Validasi Admin',
                    'message' => 'Bagi seluruh penjual terdaftar, pembaruan nomor WhatsApp, jam buka, dan layanan pesan antar akan diverifikasi Admin maksimal 1x24 jam.',
                    'target_role' => 'penjual',
                    'priority' => 'penting',
                    'sender_name' => 'Admin SIPASEM Palopo',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }
    }
}