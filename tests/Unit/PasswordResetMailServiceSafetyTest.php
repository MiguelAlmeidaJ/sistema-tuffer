<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Mail\PasswordResetMailService;
use PHPUnit\Framework\TestCase;

final class PasswordResetMailServiceSafetyTest extends TestCase
{
    public function testRejectsHeaderInjectionBeforeOpeningSmtpConnection(): void
    {
        $mailer = new PasswordResetMailService();

        self::assertFalse($mailer->sendMessage(
            "Cliente\r\nBcc: attacker@example.com",
            'cliente@example.com',
            'Atualização do pedido',
            'Mensagem segura.'
        ));
        self::assertSame('Destinatário ou assunto inválido.', $mailer->lastError());
    }
    public function testVerificationEmailHighlightsCode(): void
    {
        $html = (new PasswordResetMailService())->renderHtml(
            'Confirme seu e-mail Tuffer',
            "Seu código de confirmação é: 482916\n\nEle expira em 15 minutos."
        );
        self::assertStringContainsString('482916', $html);
        self::assertStringContainsString('SEU CÓDIGO DE SEGURANÇA', $html);
        self::assertStringContainsString('15 minutos', $html);
    }

    public function testGenericHtmlEscapesUntrustedText(): void
    {
        $html = (new PasswordResetMailService())->renderHtml('<script>alert(1)</script>', '<img src=x onerror=alert(1)>');
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }
}
