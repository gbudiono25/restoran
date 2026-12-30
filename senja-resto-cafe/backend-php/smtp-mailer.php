<?php
/**
 * ============================================================================
 * Senja Resto & Café - Lightweight Pure-PHP SMTP Mailer (SSL / STARTTLS)
 * ============================================================================
 * Tidak memerlukan Composer atau dependensi eksternal — langsung berjalan
 * pada shared hosting cPanel Rumahweb (PHP 7.4 / 8.x).
 * Mendukung header To, Cc, Reply-To, dan MIME multipart/alternative (HTML + Text).
 * ============================================================================
 */

declare(strict_types=1);

if (!function_exists('senja_smtp_read_response')) {
    function senja_smtp_read_response($socket): array {
        $lines = [];
        $code = 0;

        while (!feof($socket)) {
            $line = fgets($socket, 515);
            if ($line === false) {
                break;
            }
            $lines[] = rtrim($line, "\r\n");
            if (preg_match('/^(\d{3})([\s-])/', $line, $matches)) {
                $code = (int)$matches[1];
                if ($matches[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }

        return [
            'code' => $code,
            'text' => implode(' | ', $lines)
        ];
    }
}

if (!function_exists('senja_smtp_command')) {
    function senja_smtp_command($socket, string $command, array $expectedCodes): array {
        fwrite($socket, $command . "\r\n");
        $response = senja_smtp_read_response($socket);
        $ok = in_array($response['code'], $expectedCodes, true);
        return [
            'ok'       => $ok,
            'code'     => $response['code'],
            'response' => $response['text']
        ];
    }
}

if (!function_exists('senja_encode_header_utf8')) {
    function senja_encode_header_utf8(string $value): string {
        $cleaned = preg_replace('/[\r\n]+/', ' ', trim($value));
        if (preg_match('/[^\x20-\x7E]/', (string)$cleaned)) {
            return '=?UTF-8?B?' . base64_encode((string)$cleaned) . '?=';
        }
        return (string)$cleaned;
    }
}

if (!function_exists('senja_extract_email_address')) {
    function senja_extract_email_address(string $raw): string {
        if (preg_match('/<([^>]+)>/', $raw, $m)) {
            return trim($m[1]);
        }
        return trim($raw);
    }
}

if (!function_exists('senja_build_mime_payload')) {
    function senja_build_mime_payload(array $message): array {
        $boundary = 'senja_alt_' . bin2hex(random_bytes(12));
        $fromRaw = preg_replace('/[\r\n]+/', ' ', trim((string)($message['from'] ?? '')));
        $toEmail = preg_replace('/[\r\n]+/', '', trim((string)($message['to'] ?? '')));
        $ccEmail = preg_replace('/[\r\n]+/', '', trim((string)($message['cc'] ?? '')));
        $subject = senja_encode_header_utf8((string)($message['subject'] ?? 'Pesanan Baru'));
        $hostDomain = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'senja-resto.my.id')) ?: 'senja-resto.my.id';

        $headers = [
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $hostDomain . '>',
            'From: ' . $fromRaw,
            'Reply-To: ' . $fromRaw,
            'To: ' . $toEmail
        ];

        if ($ccEmail !== '' && filter_var($ccEmail, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Cc: ' . $ccEmail;
        }

        $headers[] = 'Subject: ' . $subject;
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';

        $textBody = (string)($message['text'] ?? '');
        $htmlBody = (string)($message['html'] ?? '');

        $bodyParts = [
            '--' . $boundary,
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($textBody))),
            '--' . $boundary,
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($htmlBody))),
            '--' . $boundary . '--',
            ''
        ];

        return [
            'headers' => $headers,
            'body'    => implode("\r\n", $bodyParts),
            'boundary' => $boundary
        ];
    }
}

if (!function_exists('senja_send_smtp_mail')) {
    function senja_send_smtp_mail(array $smtp, array $message): array {
        $host = trim((string)($smtp['host'] ?? ''));
        $port = (int)($smtp['port'] ?? 465);
        $encryption = strtolower(trim((string)($smtp['encryption'] ?? 'ssl')));
        $username = trim((string)($smtp['username'] ?? ''));
        $password = (string)($smtp['password'] ?? '');
        $timeout = (int)($smtp['timeout'] ?? 15);

        if ($host === '' || $port <= 0 || $username === '' || $password === '') {
            return [
                'success' => false,
                'error'   => 'Konfigurasi SMTP belum lengkap.'
            ];
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $contextOptions = [
            'ssl' => [
                'verify_peer'       => (bool)($smtp['verify_peer'] ?? true),
                'verify_peer_name'  => (bool)($smtp['verify_peer_name'] ?? true),
                'allow_self_signed' => (bool)($smtp['allow_self_signed'] ?? false)
            ]
        ];
        $context = stream_context_create($contextOptions);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            return [
                'success' => false,
                'error'   => 'Gagal terhubung ke server SMTP.'
            ];
        }

        stream_set_timeout($socket, $timeout);

        $greeting = senja_smtp_read_response($socket);
        if ($greeting['code'] !== 220) {
            fclose($socket);
            return ['success' => false, 'error' => 'Server SMTP menolak koneksi awal.'];
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'senja-resto.my.id')) ?: 'localhost';
        $ehlo = senja_smtp_command($socket, 'EHLO ' . $ehloHost, [250]);
        if (!$ehlo['ok']) {
            fclose($socket);
            return ['success' => false, 'error' => 'Handshake EHLO SMTP gagal.'];
        }

        if ($encryption === 'tls') {
            $starttls = senja_smtp_command($socket, 'STARTTLS', [220]);
            if (!$starttls['ok']) {
                fclose($socket);
                return ['success' => false, 'error' => 'STARTTLS tidak didukung server SMTP.'];
            }
            $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoOk !== true) {
                fclose($socket);
                return ['success' => false, 'error' => 'Gagal mengaktifkan enkripsi TLS SMTP.'];
            }
            $ehlo2 = senja_smtp_command($socket, 'EHLO ' . $ehloHost, [250]);
            if (!$ehlo2['ok']) {
                fclose($socket);
                return ['success' => false, 'error' => 'EHLO setelah STARTTLS gagal.'];
            }
        }

        // AUTH LOGIN
        if (!senja_smtp_command($socket, 'AUTH LOGIN', [334])['ok']) {
            fclose($socket);
            return ['success' => false, 'error' => 'Autentikasi SMTP ditolak server.'];
        }
        if (!senja_smtp_command($socket, base64_encode($username), [334])['ok']) {
            fclose($socket);
            return ['success' => false, 'error' => 'Username SMTP ditolak server.'];
        }
        if (!senja_smtp_command($socket, base64_encode($password), [235])['ok']) {
            fclose($socket);
            return ['success' => false, 'error' => 'Password SMTP ditolak server.'];
        }

        $fromEmail = senja_extract_email_address((string)($message['from'] ?? $username));
        $toEmail = senja_extract_email_address((string)($message['to'] ?? ''));
        $ccEmail = senja_extract_email_address((string)($message['cc'] ?? ''));

        if (!senja_smtp_command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250])['ok']) {
            fclose($socket);
            return ['success' => false, 'error' => 'Alamat pengirim ditolak server SMTP.'];
        }

        if (!senja_smtp_command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251])['ok']) {
            fclose($socket);
            return ['success' => false, 'error' => 'Alamat email penerima (To) ditolak server SMTP.'];
        }

        if ($ccEmail !== '' && filter_var($ccEmail, FILTER_VALIDATE_EMAIL) && strtolower($ccEmail) !== strtolower($toEmail)) {
            if (!senja_smtp_command($socket, 'RCPT TO:<' . $ccEmail . '>', [250, 251])['ok']) {
                fclose($socket);
                return ['success' => false, 'error' => 'Alamat email tembusan (CC) ditolak server SMTP.'];
            }
        }

        if (!senja_smtp_command($socket, 'DATA', [354])['ok']) {
            fclose($socket);
            return ['success' => false, 'error' => 'Server SMTP tidak siap menerima isi email.'];
        }

        $mime = senja_build_mime_payload($message);
        $rawEmail = implode("\r\n", $mime['headers']) . "\r\n\r\n" . $mime['body'];
        // Dot-stuffing sesuai RFC 5321
        $rawEmail = preg_replace('/(?m)^\./', '..', $rawEmail);

        fwrite($socket, $rawEmail . "\r\n.\r\n");
        $dataResp = senja_smtp_read_response($socket);
        senja_smtp_command($socket, 'QUIT', [221]);
        fclose($socket);

        if ($dataResp['code'] !== 250) {
            return ['success' => false, 'error' => 'Server SMTP gagal menyelesaikan pengiriman email.'];
        }

        return ['success' => true, 'error' => ''];
    }
}
