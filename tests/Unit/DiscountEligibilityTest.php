<?php

namespace Tests\Unit;

use App\Models\Discount;
use PHPUnit\Framework\TestCase;

class DiscountEligibilityTest extends TestCase
{
    public function test_discount_is_active_on_its_expiration_date(): void
    {
        $this->assertTrue(Discount::isActiveOn('2026-01-01', '2026-12-31', '2026-12-31'));
    }

    public function test_discount_is_inactive_after_its_expiration_date(): void
    {
        $this->assertFalse(Discount::isActiveOn('2026-01-01', '2026-12-31', '2027-01-01'));
    }

    public function test_discount_is_inactive_before_its_effective_date(): void
    {
        $this->assertFalse(Discount::isActiveOn('2026-01-01', '2026-12-31', '2025-12-31'));
    }

    public function test_discount_without_expiration_remains_active(): void
    {
        $this->assertTrue(Discount::isActiveOn('2026-01-01', null, '2027-01-01'));
    }
}