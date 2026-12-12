<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:masyarakat,penjual'], // Admin hanya dibuat internal/seeder
            'phone' => ['nullable', 'string', 'max:20'],
            'store_name' => ['required_if:role,penjual', 'nullable', 'string', 'max:120'],
            'store_address' => ['required_if:role,penjual', 'nullable', 'string', 'max:255'],
            'district' => ['required_if:role,penjual', 'nullable', 'string', 'max:80'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => $data['role'],
                'phone' => $data['phone'] ?? null,
            ]);

            if ($user->role === 'penjual') {
                $store = Store::create([
                    'user_id' => $user->id,
                    'name' => $data['store_name'],
                    'address' => $data['store_address'],
                    'district' => $data['district'],
                    'latitude' => $data['latitude'] ?? -2.9925,
                    'longitude' => $data['longitude'] ?? 120.1969,
                    'is_verified' => false,
                ]);

                $user->setRelation('store', $store);
            }

            return $user;
        });

        return $this->respondWithToken($user, 'Registrasi berhasil.', 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi tidak valid.'],
            ]);
        }

        if ($user->role === 'penjual') {
            $user->load('store');
        }

        return $this->respondWithToken($user, 'Login berhasil.');
    }

    public function me(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'penjual') {
            $user->load('store');
        }

        return response()->json([
            'data' => $user,
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    private function respondWithToken(User $user, string $message, int $status = 200)
    {
        $abilities = $this->abilitiesForRole($user->role);
        $expiresAt = now()->addMinutes(120);
        $token = $user->createToken('sipasem-web', $abilities, $expiresAt);

        return response()->json([
            'message' => $message,
            'access_token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => $user,
            'abilities' => $abilities,
        ], $status)->header('Cache-Control', 'no-store');
    }

    private function abilitiesForRole(string $role): array
    {
        return match ($role) {
            'admin' => ['stocks:validate', 'markets:manage', 'reports:review', 'stores:verify'],
            'penjual' => ['stocks:manage'],
            default => ['reports:create'],
        };
    }
}