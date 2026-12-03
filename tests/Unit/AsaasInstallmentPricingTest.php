<?php
declare(strict_types=1);
namespace Tests\Unit;
use App\Services\Payments\Asaas\AsaasInstallmentPricing;
use PHPUnit\Framework\TestCase;
final class AsaasInstallmentPricingTest extends TestCase
{
    public function testSixWithoutSurcharge(): void
    {
        foreach (range(1,6) as $n) self::assertSame(40000, AsaasInstallmentPricing::quote(40000,$n)['total']);
    }
    public function testIncrementAboveSix(): void
    {
        self::assertSame(209, AsaasInstallmentPricing::quote(40000,12)['extra']);
    }
    public function testMinimumInstallment(): void
    {
        $this->expectException(\RuntimeException::class);
        AsaasInstallmentPricing::quote(1000,6);
    }
}
