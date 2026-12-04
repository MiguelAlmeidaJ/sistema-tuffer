<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Auth\SocialAuthService;
use PHPUnit\Framework\TestCase;

final class GuestAccountGateTest extends TestCase
{
    public function testPublicLayoutDoesNotForceAuthentication(): void
    {
        $root = dirname(__DIR__, 2);
        $layout = file_get_contents($root . '/resources/views/layouts/public.php');
        self::assertStringNotContainsString('components/public/account-gate.php', $layout);
        self::assertStringNotContainsString('js/account-gate.js', $layout);
        self::assertStringNotContainsString('css/public/account-gate.css', $layout);
    }

    public function testGuestCheckoutRedirectsToLoginAndPaymentRemainsProtected(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root . '/app/Http/Controllers/Public/CheckoutController.php');
        $routes = file_get_contents($root . '/routes/web.php');
        self::assertStringContainsString("if (!\$user)", $controller);
        self::assertStringContainsString("Response::redirect('/entrar?redirect=' . rawurlencode('/checkout'))", $controller);
        self::assertStringContainsString("'/checkout/finalizar', [CheckoutController::class, 'store'], ['auth', 'role:customer', 'csrf']", $routes);
        self::assertStringContainsString("'/carrinho/adicionar', [CartController::class, 'store'], ['csrf']", $routes);
    }

    public function testOAuthReturnRedirectRejectsExternalUrls(): void
    {
        self::assertSame('', SocialAuthService::safeReturnPath('//evil.example/'));
        self::assertSame('', SocialAuthService::safeReturnPath('https://evil.example/'));
        self::assertSame('', SocialAuthService::safeReturnPath('/auth/google'));
        self::assertSame('/produto/roupa?color=blue', SocialAuthService::safeReturnPath('/produto/roupa?color=blue'));
    }
}
