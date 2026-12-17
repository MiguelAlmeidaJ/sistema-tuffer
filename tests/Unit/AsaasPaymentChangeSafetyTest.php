<?php
declare(strict_types=1);
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class AsaasPaymentChangeSafetyTest extends TestCase
{
    public function testCustomerOnlyRouteAndOwnershipChecks(): void
    {
        $root=dirname(__DIR__,2);
        $route=file_get_contents($root.'/routes/customer.php');
        $service=file_get_contents($root.'/app/Services/Payments/Asaas/AsaasPaymentChangeService.php');
        self::assertStringContainsString("'middleware' => ['auth', 'role:customer']", $route);
        self::assertStringContainsString("'/pedidos/{code}/pagamento/alterar', [OrderController::class, 'changePayment'], ['csrf']", $route);
        self::assertStringContainsString("o.user_id=? AND u.type='customer'", $service);
        self::assertStringContainsString("status='pending_payment' FOR UPDATE", $service);
        self::assertStringContainsString("AsaasInstallmentPricing::enabled()", $service);
    }
    public function testReplacementVerifiesRemovalBeforeResetAndDoesNotTouchInventory(): void
    {
        $source=file_get_contents(dirname(__DIR__,2).'/app/Services/Payments/Asaas/AsaasPaymentChangeService.php');
        self::assertStringContainsString('GET_LOCK', $source);
        self::assertStringContainsString('deletePayment($old)', $source);
        self::assertStringContainsString("Remoção exige conciliação antes de nova cobrança.", $source);
        self::assertLessThan(strpos($source,'UPDATE payments SET method='),strpos($source,'deletePayment($old)'));
        self::assertStringNotContainsString('OrderInventoryService', $source);
        self::assertStringNotContainsString('DELETE FROM orders', $source);
    }
}
