<?php

namespace Tests\Feature;

use App\Models\Commodity;
use App\Models\Store;
use App\Models\StoreStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SipasemFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_public_can_fetch_real_time_stocks(): void
    {
        $response = $this->getJson('/api/stocks');
        $response->assertStatus(200)->assertJsonStructure(['data', 'meta']);
    }

    public function test_login_issues_sanctum_token(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'admin@sipasem.test',
            'password' => 'Admin123!',
        ]);

        $response->assertStatus(200)->assertJsonStructure(['access_token', 'token_type', 'user']);
    }

    public function test_masyarakat_cannot_validate_stock_forbidden_403(): void
    {
        $warga = User::where('role', 'masyarakat')->first();
        $token = $warga->createToken('test', ['reports:create'])->plainTextToken;
        
        $stock = StoreStock::first();
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson("/api/stocks/{$stock->id}/validate", ['validation_status' => 'valid']);

        $response->assertStatus(403);
    }

   public function test_price_calculator_compares_stores(): void
    {
        $commodity = Commodity::first();

        $response = $this->postJson('/api/calculator/compare', [
            'items' => [
                ['commodity_id' => $commodity->id, 'qty' => 2],
            ],
        ]);

        $response->assertStatus(200)->assertJsonStructure(['data' => [['store_id', 'total_price', 'breakdown']]]);
    }
}
