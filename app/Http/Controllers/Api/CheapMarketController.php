<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CheapMarket;
use Illuminate\Http\Request;

class CheapMarketController extends Controller
{
    public function index()
    {
        return response()->json([
            'data' => CheapMarket::orderBy('event_date')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === 'admin' && $user->tokenCan('markets:manage'), 403, 'Hanya admin yang dapat menambah jadwal pasar murah.');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'location_name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'event_date' => ['required', 'date'],
            'operational_hours' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string'],
        ]);

        $market = CheapMarket::create([
            ...$data,
            'created_by' => $user->id,
            'latitude' => $data['latitude'] ?? -2.9925,
            'longitude' => $data['longitude'] ?? 120.1969,
            'status' => 'aktif',
        ]);

        return response()->json(['data' => $market], 201);
    }

    public function destroy(Request $request, CheapMarket $cheapMarket)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $cheapMarket->delete();
        return response()->noContent();
    }
}