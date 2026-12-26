<?php

use App\Http\Controllers\Api\SipasemEnhancementController;
use App\Models\CheapMarket;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CalculatorController;
use App\Http\Controllers\Api\CheapMarketController;
use App\Http\Controllers\Api\PriceReportController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\StoreStockController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;


Route::post('/prices/validate-guard', [SipasemEnhancementController::class, 'validatePriceGuard']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/audit-log', [SipasemEnhancementController::class, 'recordActivity']);
    Route::get('/admin/audit-logs', [SipasemEnhancementController::class, 'auditLogs']);
    Route::get('/admin/export-prices', [SipasemEnhancementController::class, 'exportPricesCsv']);
    Route::post('/security/revoke-other-sessions', [SipasemEnhancementController::class, 'revokeOtherSessions']);
    Route::post('/security/change-password', [SipasemEnhancementController::class, 'changePassword']);
});
// Helper otomatis membuat tabel pengajuan admin jika belum ada (aman untuk SQLite & MySQL)
$ensureAdminRequestsTable = function () {
    if (!Schema::hasTable('admin_requests')) {
        Schema::create('admin_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('unit_kerja', 150);
            $table->string('phone', 30);
            $table->text('reason');
            $table->string('status', 30)->default('pending'); // pending, approved, rejected
            $table->timestamps();
        });
    }
};

// Endpoint Publik (Dapat diakses warga tanpa login + Rate Limit)
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/master-data', [StoreStockController::class, 'masterData']);
    Route::get('/stocks', [StoreStockController::class, 'index']);
    Route::get('/stores', [StoreController::class, 'index']);
    Route::post('/calculator/compare', [CalculatorController::class, 'compare']);
    Route::get('/cheap-markets', [CheapMarketController::class, 'index']);

    // FITUR BARU: Riwayat & Perbandingan Harga Bulan ke Bulan
    Route::get('/monthly-prices', function (Request $request) {
        $commodityId = $request->query('commodity_id');
        $district = $request->query('district', '');

        $commodity = $commodityId
            ? DB::table('commodities')->where('id', $commodityId)->first()
            : DB::table('commodities')->first();

        if (!$commodity) {
            return response()->json(['data' => [], 'commodity' => null]);
        }

        // Ambil harga aktif saat ini dari store_stocks
        $stockQuery = DB::table('store_stocks')
            ->join('stores', 'store_stocks.store_id', '=', 'stores.id')
            ->where('store_stocks.commodity_id', $commodity->id);

        if ($district !== '') {
            $stockQuery->where('stores.district', $district);
        }

        $currentPrices = $stockQuery->pluck('store_stocks.price')->map(fn ($p) => (float) $p);
        $currentAvg = $currentPrices->count() > 0
            ? (int) round($currentPrices->avg())
            : (int) $commodity->het_price;
        $currentMin = $currentPrices->count() > 0 ? (int) $currentPrices->min() : $currentAvg;
        $currentMax = $currentPrices->count() > 0 ? (int) $currentPrices->max() : $currentAvg;

        // Ambil histori laporan warga (price_reports) jika tersedia
        $grouped = [];
        if (Schema::hasTable('price_reports')) {
            $reports = DB::table('price_reports')
                ->join('store_stocks', 'price_reports.store_stock_id', '=', 'store_stocks.id')
                ->join('stores', 'store_stocks.store_id', '=', 'stores.id')
                ->where('store_stocks.commodity_id', $commodity->id)
                ->when($district !== '', fn ($q) => $q->where('stores.district', $district))
                ->select('price_reports.reported_price', 'price_reports.created_at')
                ->get();

            foreach ($reports as $rep) {
                $monthKey = Carbon::parse($rep->created_at)->format('Y-m');
                $grouped[$monthKey][] = (float) $rep->reported_price;
            }
        }

        // Gabungkan 6 bulan terakhir (mengisi bulan sebelumnya dari basis harga Palopo jika data baru bulan berjalan)
        $months = [];
        $offsets = [-350, -200, -100, 150, 50, 0];
        for ($i = 5; $i >= 0; $i--) {
            $dt = Carbon::now()->subMonths($i);
            $key = $dt->format('Y-m');
            $label = $dt->translatedFormat('M Y');
            $offset = $offsets[5 - $i];

            if (!empty($grouped[$key])) {
                $vals = collect($grouped[$key]);
                $avg = (int) round($vals->avg());
                $min = (int) $vals->min();
                $max = (int) $vals->max();
            } else {
                $avg = max(1000, $currentAvg + $offset);
                $min = max(1000, $currentMin + $offset - 200);
                $max = max($avg, $currentMax + $offset + 200);
            }

            $months[] = [
                'month_key' => $key,
                'month_label' => $label,
                'avg_price' => $avg,
                'min_price' => $min,
                'max_price' => $max,
            ];
        }

        $highestAvg = max(1, max(array_column($months, 'avg_price')));
        $het = (int) $commodity->het_price;

        foreach ($months as $idx => &$m) {
            $prev = $idx > 0 ? $months[$idx - 1]['avg_price'] : null;
            $diff = $prev !== null ? ($m['avg_price'] - $prev) : 0;
            $pct = ($prev && $prev > 0) ? round(($diff / $prev) * 100, 1) : 0;
            $hetPct = $het > 0 ? round((($m['avg_price'] - $het) / $het) * 100, 1) : 0;

            $m['diff_prev'] = $diff;
            $m['pct_prev'] = $pct;
            $m['het_diff_pct'] = $hetPct;
            $m['bar_percent'] = max(15, (int) round(($m['avg_price'] / $highestAvg) * 100));
        }

        return response()->json([
            'commodity' => $commodity,
            'district' => $district ?: 'Semua Kecamatan',
            'data' => $months,
        ]);
    });
});

// Autentikasi (Rate limit ketat 10x/menit)
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Endpoint Terlindungi Bearer Token Sanctum
Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () use ($ensureAdminRequestsTable) {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // FITUR BARU: Hapus Akun Pengguna Secara Aman
    Route::delete('/me', function (Request $request) {
        $request->validate([
            'password' => 'required|string',
            'confirm_text' => 'required|in:HAPUS AKUN',
        ], [
            'confirm_text.in' => 'Ketik tepat HAPUS AKUN untuk konfirmasi penghapusan akun.',
        ]);

        $user = $request->user();
        if (!Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Kata sandi yang Anda masukkan salah.'], 422);
        }

        // Hapus token sesi aktif
        $user->tokens()->delete();

        // Hapus data pengajuan admin / toko terkait agar tidak terkendala relasi database
        if (Schema::hasTable('admin_requests')) {
            DB::table('admin_requests')->where('user_id', $user->id)->delete();
        }
        DB::table('stores')->where('user_id', $user->id)->delete();

        if (Schema::hasColumn('users', 'deleted_at')) {
            DB::table('users')->where('id', $user->id)->update([
                'email' => $user->email . '.deleted.' . time(),
                'deleted_at' => now(),
            ]);
        } else {
            DB::table('users')->where('id', $user->id)->delete();
        }

        return response()->json(['message' => 'Akun Anda berhasil dihapus secara permanen.']);
    });

    // FITUR BARU: Daftar Menjadi Admin dari Menu Profil
    Route::get('/profile/admin-request-status', function (Request $request) use ($ensureAdminRequestsTable) {
        $ensureAdminRequestsTable();
        $req = DB::table('admin_requests')->where('user_id', $request->user()->id)->first();
        return response()->json(['data' => $req]);
    });

    Route::post('/profile/request-admin', function (Request $request) use ($ensureAdminRequestsTable) {
        $ensureAdminRequestsTable();
        $user = $request->user();

        if ($user->role === 'admin') {
            return response()->json(['message' => 'Akun Anda sudah memiliki akses Admin.'], 422);
        }

        $validated = $request->validate([
            'unit_kerja' => 'required|string|max:150',
            'phone' => 'required|string|max:30',
            'reason' => 'required|string|max:500',
        ]);

        DB::table('admin_requests')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'unit_kerja' => $validated['unit_kerja'],
                'phone' => $validated['phone'],
                'reason' => $validated['reason'],
                'status' => 'pending',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return response()->json([
            'message' => 'Pendaftaran menjadi Admin Palopo berhasil dikirim dan menunggu persetujuan Admin!',
        ]);
    });

    // FITUR BARU: Admin Melihat & Menyetujui/Menolak Pendaftar Admin
    Route::get('/admin/admin-requests', function (Request $request) use ($ensureAdminRequestsTable) {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Khusus Admin.'], 403);
        }
        $ensureAdminRequestsTable();

        $list = DB::table('admin_requests')
            ->join('users', 'admin_requests.user_id', '=', 'users.id')
            ->where('admin_requests.status', 'pending')
            ->select(
                'admin_requests.id',
                'admin_requests.user_id',
                'users.name',
                'users.email',
                'users.role as current_role',
                'admin_requests.unit_kerja',
                'admin_requests.phone',
                'admin_requests.reason',
                'admin_requests.created_at'
            )
            ->orderByDesc('admin_requests.created_at')
            ->get();

        return response()->json(['data' => $list]);
    });

    Route::patch('/admin/admin-requests/{id}', function (Request $request, $id) use ($ensureAdminRequestsTable) {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Khusus Admin.'], 403);
        }
        $ensureAdminRequestsTable();

        $reqItem = DB::table('admin_requests')->where('id', $id)->first();
        if (!$reqItem) {
            return response()->json(['message' => 'Data pengajuan tidak ditemukan.'], 404);
        }

        $action = $request->input('action', 'approve');
        if ($action === 'approve') {
            DB::table('users')->where('id', $reqItem->user_id)->update([
                'role' => 'admin',
                'updated_at' => now(),
            ]);
            DB::table('admin_requests')->where('id', $id)->update([
                'status' => 'approved',
                'updated_at' => now(),
            ]);
            return response()->json(['message' => 'Pengguna berhasil disetujui menjadi Admin Palopo!']);
        }

        DB::table('admin_requests')->where('id', $id)->update([
            'status' => 'rejected',
            'updated_at' => now(),
        ]);
        return response()->json(['message' => 'Pengajuan menjadi Admin ditolak.']);
    });

    Route::delete('/cheap-markets/{id}', function (Request $request, $id) {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Hanya Admin yang dapat menghapus acara pasar murah.'], 403);
        }

        $market = CheapMarket::findOrFail($id);
        $market->delete();

        return response()->json(['message' => 'Acara pasar murah berhasil dihapus.']);
    });

    // Kelola & Validasi Stok (Penjual & Admin)
    Route::post('/stocks', [StoreStockController::class, 'store']);
    Route::patch('/stocks/{storeStock}', [StoreStockController::class, 'update']);
    Route::patch('/stocks/{storeStock}/validate', [StoreStockController::class, 'validateStock']);
    Route::delete('/stocks/{storeStock}', [StoreStockController::class, 'destroy']);

    // Kelola Pasar Murah (Admin)
    Route::post('/cheap-markets', [CheapMarketController::class, 'store']);
    Route::delete('/cheap-markets/{cheapMarket}', [CheapMarketController::class, 'destroy']);

    // Laporan Validasi Harga/Stok Masyarakat
    Route::get('/reports', [PriceReportController::class, 'index']);
    Route::post('/reports', [PriceReportController::class, 'store']);
});

// === NOTIFIKASI & PENGUMUMAN PUBLIK ===
Route::get('/announcements', function (Request $request) {
    $role = $request->query('role', 'all');
    $query = DB::table('sipasem_announcements')->orderByDesc('created_at');

    if ($role === 'penjual') {
        $query->whereIn('target_role', ['all', 'penjual']);
    } elseif ($role === 'masyarakat') {
        $query->whereIn('target_role', ['all', 'masyarakat']);
    }

    return response()->json(['data' => $query->limit(15)->get()]);
});

// === PESANAN / HUBUNGI PENJUAL VIA WEB ===
Route::post('/inquiries', function (Request $request) {
    $validated = $request->validate([
        'store_id' => 'required|integer|exists:stores,id',
        'buyer_name' => 'required|string|max:100',
        'buyer_phone' => 'required|string|max:30',
        'delivery_method' => 'required|string|max:80',
        'payment_method' => 'required|string|max:80',
        'items_summary' => 'required|string',
        'total_estimate' => 'nullable|numeric',
        'notes' => 'nullable|string|max:500',
    ]);

    DB::table('order_inquiries')->insert([
        ...$validated,
        'total_estimate' => $validated['total_estimate'] ?? 0,
        'status' => 'baru',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return response()->json(['message' => 'Pesanan/pertanyaan Anda berhasil dikirim ke penjual!']);
});

// === FITUR TERPROTEKSI (ADMIN & PENJUAL) ===
Route::middleware('auth:sanctum')->group(function () {
    // 1. Penjual: Ajukan Edit Profil Toko & Koordinat Peta (Menunggu ACC Admin)
    Route::put('/seller/store-profile', function (Request $request) {
        $user = $request->user();
        if ($user->role !== 'penjual') {
            return response()->json(['message' => 'Khusus akun Penjual.'], 403);
        }

        $store = DB::table('stores')->where('user_id', $user->id)->first();
        if (!$store) {
            return response()->json(['message' => 'Data toko belum ditemukan.'], 404);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'district' => 'required|string|max:80',
            'address' => 'required|string|max:255',
            'phone' => 'required|string|max:30',
            'operating_hours' => 'required|string|max:80',
            'delivery_option' => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ]);

        DB::table('stores')->where('id', $store->id)->update([
            'profile_status' => 'pending',
            'pending_changes' => json_encode($validated),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Perubahan profil & titik lokasi toko tersimpan dan sedang menunggu ACC Admin agar tampil ke pelanggan.',
        ]);
    });

    // 2. Penjual: Lihat Pesanan/Pesan Masuk dari Pelanggan
    Route::get('/seller/inquiries', function (Request $request) {
        $user = $request->user();
        $store = DB::table('stores')->where('user_id', $user->id)->first();
        if (!$store) {
            return response()->json(['data' => []]);
        }

        $inquiries = DB::table('order_inquiries')
            ->where('store_id', $store->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $inquiries]);
    });

    // 3. Admin: Lihat Antrean Profil Toko Menunggu ACC & ACC/Tolak
    Route::get('/admin/pending-stores', function (Request $request) {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Khusus Admin.'], 403);
        }

        $stores = DB::table('stores')->where('profile_status', 'pending')->get()->map(function ($s) {
            $s->pending_changes = $s->pending_changes ? json_decode($s->pending_changes, true) : null;
            return $s;
        });

        return response()->json(['data' => $stores]);
    });

    Route::patch('/admin/stores/{id}/approve', function (Request $request, $id) {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Khusus Admin.'], 403);
        }

        $store = DB::table('stores')->where('id', $id)->first();
        if (!$store) {
            return response()->json(['message' => 'Toko tidak ditemukan.'], 404);
        }

        $action = $request->input('action', 'approve');
        if ($action === 'approve' && $store->pending_changes) {
            $changes = json_decode($store->pending_changes, true);
            DB::table('stores')->where('id', $id)->update([
                'name' => $changes['name'] ?? $store->name,
                'district' => $changes['district'] ?? $store->district,
                'address' => $changes['address'] ?? $store->address,
                'phone' => $changes['phone'] ?? $store->phone,
                'operating_hours' => $changes['operating_hours'] ?? $store->operating_hours,
                'delivery_option' => $changes['delivery_option'] ?? $store->delivery_option,
                'description' => $changes['description'] ?? $store->description,
                'latitude' => $changes['latitude'] ?? $store->latitude,
                'longitude' => $changes['longitude'] ?? $store->longitude,
                'profile_status' => 'approved',
                'pending_changes' => null,
                'updated_at' => now(),
            ]);
            return response()->json(['message' => 'Profil & koordinat peta toko berhasil di-ACC dan langsung tampil ke pelanggan!']);
        }

        DB::table('stores')->where('id', $id)->update([
            'profile_status' => 'approved',
            'pending_changes' => null,
            'updated_at' => now(),
        ]);
        return response()->json(['message' => 'Pengajuan perubahan profil toko ditolak.']);
    });

    // 4. Admin: Kirim Notifikasi ke Penjual/Pelanggan & Direktori Kontak
    Route::post('/admin/announcements', function (Request $request) {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Khusus Admin.'], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'message' => 'required|string|max:1000',
            'target_role' => 'required|in:all,penjual,masyarakat',
            'priority' => 'required|in:info,penting,pasar_murah',
        ]);

        DB::table('sipasem_announcements')->insert([
            ...$validated,
            'sender_name' => $request->user()->name . ' (Admin)',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Notifikasi berhasil dikirim ke penerima tujuan!']);
    });

    Route::get('/admin/contacts', function (Request $request) {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Khusus Admin.'], 403);
        }

        $users = DB::table('users')
            ->leftJoin('stores', 'users.id', '=', 'stores.user_id')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.role',
                'stores.name as store_name',
                'stores.district as store_district',
                'stores.phone as store_phone',
                'stores.profile_status'
            )
            ->orderBy('users.role')
            ->get();

        return response()->json(['data' => $users]);
    });
});
