<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Commodity;
use App\Models\StoreStock;
use Illuminate\Http\Request;

class StoreStockController extends Controller
{
    public function index(Request $request)
    {
        // Eager loading mencegah N+1 query (Rubrik Optimasi UAS)
        $query = StoreStock::with(['store', 'commodity.category'])
            ->orderByDesc('updated_at');

        if ($request->filled('search')) {
            $q = $request->string('search');
            $query->where(function ($sub) use ($q) {
                $sub->whereHas('commodity', fn ($c) => $c->where('name', 'like', "%{$q}%"))
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', "%{$q}%"));
            });
        }

        if ($request->filled('category_id')) {
            $query->whereHas('commodity', fn ($c) => $c->where('category_id', $request->integer('category_id')));
        }

        if ($request->filled('status')) {
            $query->where('validation_status', $request->string('status'));
        }

        $stocks = $query->get();

        return response()->json([
            'data' => $stocks,
            'meta' => [
                'total_items' => $stocks->count(),
                'validated_count' => $stocks->where('validation_status', 'tervalidasi')->count(),
                'pending_count' => $stocks->where('validation_status', 'menunggu')->count(),
                'low_stock_count' => $stocks->where('stock_qty', '<=', 20)->count(),
            ],
        ]);
    }

    public function masterData()
    {
        return response()->json([
            'categories' => Category::orderBy('name')->get(),
            'commodities' => Commodity::with('category')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === 'penjual' && $user->tokenCan('stocks:manage'), 403, 'Hanya penjual yang dapat mengelola stok toko.');

        $store = $user->store;
        abort_if(! $store, 404, 'Profil toko tidak ditemukan.');

        $data = $request->validate([
            'commodity_id' => ['required', 'exists:commodities,id'],
            'price' => ['required', 'integer', 'min:500', 'max:10000000'],
            'stock_qty' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
        $commodity = \App\Models\Commodity::findOrFail($data['commodity_id']);

        if ($commodity->het_price > 0 && $data['price'] > ($commodity->het_price * 1.5)) {
        return response()->json([
            'message' => "Harga Rp {$data['price']} melebihi batas kewajaran HET (Rp {$commodity->het_price})."
        ], 422);
        }
        $stock = StoreStock::updateOrCreate(
            ['store_id' => $store->id, 'commodity_id' => $data['commodity_id']],
            [
                'price' => $data['price'],
                'stock_qty' => $data['stock_qty'],
                'validation_status' => 'menunggu', // Reset validasi saat harga/stok diubah
                'validated_by' => null,
                'validated_at' => null,
            ]
        );

        return response()->json([
            'message' => 'Data stok & harga berhasil disimpan, menunggu validasi admin.',
            'data' => $stock->load(['store', 'commodity.category']),
        ], 201);
    }

    public function update(Request $request, StoreStock $storeStock)
    {
        $user = $request->user();
        abort_unless($user->role === 'penjual' && $user->tokenCan('stocks:manage'), 403);

        // Object-level authorization: pastikan stok milik toko penjual ini
        abort_unless($storeStock->store && $storeStock->store->user_id === $user->id, 403, 'Anda tidak berhak mengubah stok toko lain.');

        $data = $request->validate([
            'price' => ['sometimes', 'required', 'integer', 'min:500', 'max:10000000'],
            'stock_qty' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
        ]);

        $storeStock->update([
            ...$data,
            'validation_status' => 'menunggu',
            'validated_by' => null,
            'validated_at' => null,
        ]);

        return response()->json([
            'data' => $storeStock->load(['store', 'commodity.category']),
        ]);
    }

    public function validateStock(Request $request, StoreStock $storeStock)
    {
        $user = $request->user();
        abort_unless($user->role === 'admin' && $user->tokenCan('stocks:validate'), 403, 'Hanya admin yang dapat memvalidasi stok.');

        $data = $request->validate([
            'validation_status' => ['required', 'in:tervalidasi,ditolak'],
        ]);

        $storeStock->update([
            'validation_status' => $data['validation_status'],
            'validated_by' => $user->id,
            'validated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Status validasi stok diperbarui.',
            'data' => $storeStock->load(['store', 'commodity.category']),
        ]);
    }

    public function destroy(Request $request, StoreStock $storeStock)
    {
        $user = $request->user();
        $isOwner = $user->role === 'penjual' && $storeStock->store && $storeStock->store->user_id === $user->id;
        $isAdmin = $user->role === 'admin';

        abort_unless($isOwner || $isAdmin, 403);

        $storeStock->delete();
        return response()->noContent();
    }
}