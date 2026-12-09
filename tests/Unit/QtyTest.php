<?php

namespace Tests\Unit;

use App\Support\Qty;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QtyTest extends TestCase
{
    public function test_it_converts_packaging_values_to_the_stock_unit(): void
    {
        $this->assertSame(400.0, Qty::toBase(0.4, 'kg', 'g'));
        $this->assertSame(4000.0, Qty::toBase(4, 'kg', 'g'));
        $this->assertSame(400.0, Qty::toBase(400, 'g', 'g'));
        $this->assertSame(4000.0, Qty::toBase(4, 'l', 'ml'));
        $this->assertSame(4.0, Qty::toBase(4, 'kg', 'kg'));
        $this->assertSame(4.0, Qty::toBase(4, 'l', 'l'));
    }

    public function test_packaging_units_follow_the_product_stock_unit(): void
    {
        $this->assertSame(['kg', 'g'], Qty::inputUnits('g'));
        $this->assertSame(['l', 'ml'], Qty::inputUnits('mL'));
        $this->assertSame(['pcs'], Qty::inputUnits('pcs'));
    }

    public function test_it_rejects_an_incompatible_packaging_unit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Qty::toBase(1, 'l', 'g');
    }
}
