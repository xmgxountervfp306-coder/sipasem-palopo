<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PriceReport;
use Illuminate\Http\Request;

class PriceReportController extends Controller
{
    public function index()
    {
        return response()->json([
            'data' => PriceReport::with(['reporter:id,name', 'storeStock.store', 'storeStock.commodity'])
                ->latest()
                ->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'store_stock_id' => ['required', 'exists:store_stocks,id'],
            'reported_price' => ['required', 'integer', 'min:500'],
            'is_stock_available' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $report = PriceReport::create([
            ...$data,
            'user_id' => $request->user()->id,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Laporan validasi warga berhasil dikirim.',
            'data' => $report,
        ], 201);
    }
}