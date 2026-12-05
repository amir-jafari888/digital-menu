<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Synchroniser token CSRF protection.
 *
 * One unpredictable token per session, rotated after login/logout. The token
 * is accepted from the `_token` form field or the `X-CSRF-Token` header.
 * Same-site cookies are a second layer, never the only one.
 */
final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        Session::start();

        $token = Session::get(self::KEY);
        if (!is_string($token) || strlen($token) < 40) {
            $token = bin2hex(random_bytes(32));
            Session::set(self::KEY, $token);
        }

        return $token;
    }

    public static function rotate(): void
    {
        Session::set(self::KEY, bin2hex(random_bytes(32)));
    }

    public static function check(?string $token = null): bool
    {
        $expected = Session::get(self::KEY);
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        $token ??= $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    /**
     * Verify the token and, when the browser sends them, the Origin/Referer.
     * Rejects the request with 419 when anything looks wrong.
     */
    public static function assert(): void
    {
        if (!self::check()) {
            self::reject('توکن امنیتی فرم معتبر نیست. صفحه را دوباره بارگذاری کن.');
        }

        if (!self::sameOrigin()) {
            self::reject('درخواست از مبدأ نامعتبر ارسال شده است.');
        }
    }

    public static function sameOrigin(): bool
    {
        $originHeader = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $refererHeader = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        $source = $originHeader !== '' ? $originHeader : $refererHeader;
        if ($source === '') {
            // The synchroniser token remains mandatory when browsers omit both headers.
            return true;
        }

        $parts = parse_url($source);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        $sourceScheme = strtolower((string) $parts['scheme']);
        if (!in_array($sourceScheme, ['http', 'https'], true)) {
            return false;
        }
        $sourceHost = strtolower(rtrim((string) $parts['host'], '.'));
        $sourcePort = (int) ($parts['port'] ?? ($sourceScheme === 'https' ? 443 : 80));

        $requestScheme = Security::isHttps() ? 'https' : 'http';
        $origins = [];
        $appUrl = (string) config('app.url', '');
        if ($appUrl !== '') {
            // In production APP_URL is authoritative; do not broaden it with an
            // arbitrary Host header or accept a different configured scheme.
            $app = parse_url($appUrl);
            if (!is_array($app) || !isset($app['scheme'], $app['host'])) {
                return false;
            }
            $scheme = strtolower((string) $app['scheme']);
            if ($scheme !== $requestScheme || !in_array($scheme, ['http', 'https'], true)) {
                return false;
            }
            $origins[] = [
                'scheme' => $scheme,
                'host' => strtolower(rtrim((string) $app['host'], '.')),
                'port' => (int) ($app['port'] ?? ($scheme === 'https' ? 443 : 80)),
            ];
        } else {
            // Local installations may not define APP_URL; use the request host.
            foreach ([(string) ($_SERVER['HTTP_HOST'] ?? ''), (string) ($_SERVER['SERVER_NAME'] ?? '')] as $hostHeader) {
                if ($hostHeader === '') {
                    continue;
                }
                $host = parse_url('//' . $hostHeader);
                if (!is_array($host) || empty($host['host'])) {
                    continue;
                }
                $origins[] = [
                    'scheme' => $requestScheme,
                    'host' => strtolower(rtrim((string) $host['host'], '.')),
                    'port' => (int) ($host['port'] ?? ($requestScheme === 'https' ? 443 : 80)),
                ];
            }
        }

        foreach ($origins as $origin) {
            if (
                hash_equals($origin['scheme'], $sourceScheme)
                && hash_equals($origin['host'], $sourceHost)
                && $origin['port'] === $sourcePort
            ) {
                return true;
            }
        }

        return false;
    }

    private static function reject(string $message): never
    {
        $isApi = str_contains(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/api/');

        if (!headers_sent()) {
            // 419 is not in Apache's built-in status table, and mod_php maps an
            // unknown numeric status to 500. Send the status line explicitly so
            // the client still sees 419.
            header('HTTP/1.1 419 Authentication Timeout', true, 419);
            header('Content-Type: ' . ($isApi ? 'application/json; charset=UTF-8' : 'text/html; charset=UTF-8'));
            header('Cache-Control: no-store');
        }

        if ($isApi) {
            echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
        } else {
            echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8">';
            echo '<title>درخواست منقضی</title>';
            echo '<body style="font-family:sans-serif;padding:40px;line-height:2">';
            echo '<h1>درخواست منقضی شده است</h1><p>' . e($message) . '</p>';
            echo '<p><a href="' . e(url('')) . '">بازگشت به خانه</a></p></body></html>';
        }

        exit;
    }
}
