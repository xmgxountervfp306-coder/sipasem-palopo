<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function index(Request $request)
    {
        // Default koordinat pusat Kota Palopo (Lapangan Pancasila)
        $userLat = $request->float('lat', -2.9925);
        $userLng = $request->float('lng', 120.1969);

        $stores = Store::with(['stocks.commodity'])
            ->when($request->filled('district'), fn ($q) => $q->where('district', $request->string('district')))
            ->get()
            ->map(function (Store $store) use ($userLat, $userLng) {
                $distanceKm = $this->haversineKm($userLat, $userLng, $store->latitude, $store->longitude);
                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'address' => $store->address,
                    'district' => $store->district,
                    'latitude' => $store->latitude,
                    'longitude' => $store->longitude,
                    'is_verified' => $store->is_verified,
                    'distance_km' => round($distanceKm, 2),
                    'google_maps_route_url' => "https://www.google.com/maps/dir/?api=1&origin={$userLat},{$userLng}&destination={$store->latitude},{$store->longitude}&travelmode=driving",
                    'available_items_count' => $store->stocks->where('stock_qty', '>', 0)->count(),
                ];
            })
            ->sortBy('distance_km')
            ->values();

        return response()->json(['data' => $stores]);
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }
}