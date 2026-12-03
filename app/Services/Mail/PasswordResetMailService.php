<?php

declare(strict_types=1);

namespace App\Services\Mail;

use RuntimeException;

final class PasswordResetMailService
{
    private ?string $lastError = null;

    public function sendCode(string $recipientName, string $recipientEmail, string $code): bool
    {
        return $this->sendMessage(
            $recipientName,
            $recipientEmail,
            'Seu código de recuperação Tuffer',
            "Olá, {$recipientName}.\n\nSeu código para redefinir a senha é: {$code}\n\nEle expira em 15 minutos. Se você não fez esta solicitação, ignore este e-mail."
        );
    }

    public function sendPasswordChanged(string $recipientName, string $recipientEmail): bool
    {
        return $this->sendMessage(
            $recipientName,
            $recipientEmail,
            'Sua senha Tuffer foi alterada',
            "Olá, {$recipientName}.\n\nSua senha foi alterada com sucesso. Se não foi você, entre em contato com o suporte imediatamente."
        );
    }

    public function sendMessage(string $recipientName, string $recipientEmail, string $subject, string $message): bool
    {
        $this->lastError = null;
        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $recipientName . $recipientEmail . $subject)) {
            $this->lastError = 'Destinatário ou assunto inválido.';
            return false;
        }
        $host = trim((string) ($_ENV['MAIL_HOST'] ?? ''));
        if ($host !== '') {
            try {
                return $this->sendWithSmtp($recipientName, $recipientEmail, $subject, $message);
            } catch (RuntimeException $exception) {
                $this->lastError = $exception->getMessage();
                return false;
            }
        }

        $fromAddress = (string) ($_ENV['MAIL_FROM_ADDRESS'] ?? 'nao-responda@tuffer.com.br');
        $fromName = (string) ($_ENV['MAIL_FROM_NAME'] ?? 'Tuffer');
        if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL) || preg_match('/[\\r\\n]/', $fromName)) {
            $this->lastError = 'Remetente inválido.';
            return false;
        }
        [$contentType, $body] = $this->multipart($subject, $message);
        $sent = @mail($recipientEmail, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", [
            'From: ' . $this->mailbox($fromName, $fromAddress),
            'MIME-Version: 1.0',
            'Content-Type: ' . $contentType,
        ]));
        if (!$sent) $this->lastError = 'A função mail() não confirmou o envio.';
        return $sent;
    }

    /** @return array{0:string,1:string} */
    private function multipart(string $subject, string $message): array
    {
        $boundary = 'tuffer_' . bin2hex(random_bytes(18));
        $html = $this->renderHtml($subject, $message);
        $parts = [];
        foreach (['plain' => $message, 'html' => $html] as $type => $value) {
            $parts[] = '--' . $boundary . "\r\nContent-Type: text/" . $type . "; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($value), 76, "\r\n");
        }
        return ['multipart/alternative; boundary="' . $boundary . '"', implode('', $parts) . '--' . $boundary . "--\r\n"];
    }

    public function renderHtml(string $subject, string $message): string
    {
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $verification = $subject === 'Confirme seu e-mail Tuffer';
        $recovery = $subject === 'Seu código de recuperação Tuffer';
        $title = $verification ? 'Confirme seu e-mail' : ($recovery ? 'Recupere sua senha' : $subject);
        $body = '<p style="margin:0 0 20px;line-height:1.7">' . nl2br($escape($message)) . '</p>';
        if (($verification || $recovery) && preg_match('/(?:confirmação|senha) é:\\s*(\\d{6})(?!\\d)/u', $message, $match)) {
            $code = $escape($match[1]);
            $body = '<p style="margin:0 0 24px;line-height:1.7">' . ($verification ? 'Para confirmar seu endereço de e-mail, informe o código abaixo na sua conta Tuffer.' : 'Utilize o código abaixo para redefinir sua senha.') . '</p>'
                . '<div style="background:#f7f7f7;border:1px solid #e8e8e8;border-radius:12px;padding:24px 12px;text-align:center;margin:0 0 24px"><div style="font-size:13px;color:#666">SEU CÓDIGO DE SEGURANÇA</div><div style="font-size:32px;font-weight:bold;letter-spacing:6px;color:#d50016;padding:12px 0">' . $code . '</div><div style="font-size:13px;color:#666">Válido por 15 minutos a partir da solicitação</div></div>'
                . '<p style="font-size:13px;line-height:1.6;color:#666">Se você não solicitou este código, ignore este e-mail. Nunca compartilhe seu código com outras pessoas.</p>';
        }
        return '<!doctype html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;padding:0;background:#f3f4f5;font-family:Arial,Helvetica,sans-serif;color:#222">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f4f5"><tr><td align="center" style="padding:28px 12px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#fff;border-radius:12px;border:1px solid #e5e5e5">'
            . '<tr><td align="center" style="padding:28px 24px;border-bottom:4px solid #d50016"><span style="font-size:30px;font-weight:900;letter-spacing:2px;color:#d50016">TUFFER</span></td></tr>'
            . '<tr><td style="padding:32px 26px;font-size:15px"><div style="font-size:11px;letter-spacing:2px;font-weight:bold;color:#d50016;margin-bottom:12px">TUFFER &bull; COMUNICAÇÃO OFICIAL</div><h1 style="font-size:25px;line-height:1.25;margin:0 0 20px;color:#171717">' . $escape($title) . '</h1>' . $body . '</td></tr>'
            . '<tr><td align="center" style="padding:24px;border-top:1px solid #eee;font-size:13px;line-height:1.7;color:#666"><strong style="color:#222">Equipe Tuffer</strong><br><a href="https://tuffer.com.br/" style="color:#b50014">tuffer.com.br</a><br>Mensagem automática da plataforma.</td></tr></table></td></tr></table></body></html>';
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    private function sendWithSmtp(string $recipientName, string $recipientEmail, string $subject, string $message): bool
    {
        $host = (string) $_ENV['MAIL_HOST'];
        $port = (int) ($_ENV['MAIL_PORT'] ?? 587);
        $encryption = strtolower((string) ($_ENV['MAIL_ENCRYPTION'] ?? 'tls'));
        $transport = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $context = stream_context_create(['ssl' => [
            'peer_name' => $host,
            'SNI_enabled' => true,
            'verify_peer' => true,
            'verify_peer_name' => true,
        ]]);
        $socket = @stream_socket_client($transport . $host . ':' . $port, $errorNumber, $errorMessage, 15, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) {
            throw new RuntimeException("SMTP indisponível: {$errorNumber} {$errorMessage}");
        }
        stream_set_timeout($socket, 30);

        try {
            $this->expect($socket, [220]);
            $serverName = preg_replace('/[^A-Za-z0-9.-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            $this->command($socket, "EHLO {$serverName}", [250]);

            if ($encryption === 'tls') {
                $this->command($socket, 'STARTTLS', [220]);
                if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('Não foi possível ativar TLS no SMTP.');
                }
                $this->command($socket, "EHLO {$serverName}", [250]);
            }

            $username = (string) ($_ENV['MAIL_USERNAME'] ?? '');
            $password = (string) ($_ENV['MAIL_PASSWORD'] ?? '');
            if ($username !== '') {
                $this->command($socket, 'AUTH LOGIN', [334]);
                $this->command($socket, base64_encode($username), [334]);
                $this->command($socket, base64_encode($password), [235]);
            }

            $fromAddress = (string) ($_ENV['MAIL_FROM_ADDRESS'] ?? $username);
            $fromName = (string) ($_ENV['MAIL_FROM_NAME'] ?? 'Tuffer');
            if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $fromName)) {
                throw new RuntimeException('Remetente SMTP inválido.');
            }
            $this->command($socket, "MAIL FROM:<{$fromAddress}>", [250]);
            $this->command($socket, "RCPT TO:<{$recipientEmail}>", [250, 251]);
            $this->command($socket, 'DATA', [354]);

            [$contentType, $message] = $this->multipart($subject, $message);
            $body = preg_replace('/(?m)^\./', '..', str_replace(["\r\n", "\r"], "\n", $message)) ?? $message;
            $headers = [
                'Date: ' . date(DATE_RFC2822),
                'From: ' . $this->mailbox($fromName, $fromAddress),
                'To: ' . $this->mailbox($recipientName, $recipientEmail),
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'MIME-Version: 1.0',
                'Content-Type: ' . $contentType,
            ];
            fwrite($socket, implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n", "\r\n", $body) . "\r\n.\r\n");
            $this->expect($socket, [250]);
            $this->command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }

        return true;
    }

    /** @param resource $socket @param array<int, int> $expected */
    private function command($socket, string $command, array $expected): void
    {
        fwrite($socket, $command . "\r\n");
        $this->expect($socket, $expected);
    }

    /** @param resource $socket @param array<int, int> $expected */
    private function expect($socket, array $expected): void
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expected, true)) {
            throw new RuntimeException('Resposta SMTP inesperada: ' . trim($response));
        }
    }

    private function mailbox(string $name, string $email): string
    {
        return '=?UTF-8?B?' . base64_encode($name) . '?= <' . $email . '>';
    }
}
