<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;

class CalculatorController extends Controller
{
    public function compare(Request $request)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.commodity_id' => ['required', 'exists:commodities,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:500'],
        ]);

        $requestedItems = collect($data['items'])->keyBy('commodity_id');
        $stores = Store::with(['stocks.commodity'])->get();

        $comparisons = $stores->map(function (Store $store) use ($requestedItems) {
            $totalPrice = 0;
            $matchedCount = 0;
            $breakdown = [];

            foreach ($requestedItems as $commodityId => $reqItem) {
                $stock = $store->stocks->firstWhere('commodity_id', (int) $commodityId);
                if ($stock && $stock->stock_qty >= $reqItem['qty']) {
                    $subtotal = $stock->price * $reqItem['qty'];
                    $totalPrice += $subtotal;
                    $matchedCount++;
                    $breakdown[] = [
                        'commodity_name' => $stock->commodity->name,
                        'unit' => $stock->commodity->unit,
                        'qty' => $reqItem['qty'],
                        'unit_price' => $stock->price,
                        'subtotal' => $subtotal,
                        'available' => true,
                    ];
                } else {
                    $breakdown[] = [
                        'commodity_name' => $stock?->commodity?->name ?? 'Komoditas #' . $commodityId,
                        'unit' => $stock?->commodity?->unit ?? '-',
                        'qty' => $reqItem['qty'],
                        'unit_price' => $stock?->price ?? 0,
                        'subtotal' => 0,
                        'available' => false,
                    ];
                }
            }

            return [
                'store_id' => $store->id,
                'store_name' => $store->name,
                'district' => $store->district,
                'address' => $store->address,
                'is_complete' => $matchedCount === $requestedItems->count(),
                'matched_items' => $matchedCount,
                'requested_items_count' => $requestedItems->count(),
                'total_price' => $totalPrice,
                'breakdown' => $breakdown,
            ];
        })
        ->sortBy([
            ['is_complete', 'desc'],
            ['total_price', 'asc'],
        ])
        ->values();

        return response()->json(['data' => $comparisons]);
    }
}