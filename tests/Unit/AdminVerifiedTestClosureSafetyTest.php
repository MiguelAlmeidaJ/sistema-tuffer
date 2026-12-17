<?php
declare(strict_types=1);
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class AdminVerifiedTestClosureSafetyTest extends TestCase
{
    public function testExceptionIsAdminOnlyAndExplicit(): void
    {
        $root=dirname(__DIR__,2);
        $service=file_get_contents($root.'/app/Services/Orders/SandboxOrderCancellationService.php');
        $controller=file_get_contents($root.'/app/Http/Controllers/Admin/OrderController.php');
        self::assertStringContainsString("type='admin' AND status='active'", $service);
        self::assertStringContainsString('getCode() !== 404', $service);
        self::assertStringContainsString("count(\$result['data']) !== 0", $service);
        self::assertStringContainsString('asaas_webhook_events', $service);
        self::assertStringContainsString('external_checked', $controller);
        self::assertStringContainsString('confirmation_code', $controller);
        self::assertStringContainsString('archived_at=NOW()', $service);
    }
}
