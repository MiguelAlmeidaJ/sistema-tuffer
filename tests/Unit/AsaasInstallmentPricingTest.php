<?php
declare(strict_types=1);
namespace Tests\Unit;
use App\Services\Payments\Asaas\AsaasInstallmentPricing;
use PHPUnit\Framework\TestCase;
final class AsaasInstallmentPricingTest extends TestCase
{
    public function testProductionRequiresExplicitApprovalAndInstallmentFlag(): void
    {
        $old = $_ENV;
        try {
            $_ENV['ASAAS_ENV']='production';
            $_ENV['ASAAS_API_KEY']=str_repeat('a',40);
            $_ENV['ASAAS_WEBHOOK_TOKEN']=str_repeat('b',24);
            $_ENV['ASAAS_CHECKOUT_ENABLED']='true';
            $_ENV['ASAAS_INSTALLMENTS_ENABLED']='true';
            $_ENV['ASAAS_PRODUCTION_APPROVED']='false';
            self::assertFalse(AsaasInstallmentPricing::enabled());
            $_ENV['ASAAS_PRODUCTION_APPROVED']='true';
            self::assertTrue(AsaasInstallmentPricing::enabled());
            $_ENV['ASAAS_INSTALLMENTS_ENABLED']='false';
            self::assertFalse(AsaasInstallmentPricing::enabled());
        } finally { $_ENV=$old; }
    }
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
