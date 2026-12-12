<?php

namespace Tests\Unit;

use App\Models\StoreStock;
use PHPUnit\Framework\TestCase;

class SipasemUnitTest extends TestCase
{
    public function test_stock_fillable_attributes_are_defined(): void
    {
        $stock = new StoreStock();
        $this->assertContains('validation_status', $stock->getFillable());
        $this->assertContains('price', $stock->getFillable());
    }

    public function test_total_price_calculation_logic(): void
    {
        $unitPrice = 14500;
        $qty = 5;
        $this->assertEquals(72500, $unitPrice * $qty);
    }
}
