<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Read-only view of the current HTTP request.
 *
 * JSON bodies and form fields are exposed through one accessor, but the two
 * are never merged blindly: JSON is only parsed when the content type says so.
 */
final class Request
{
    private static ?array $payload = null;

    public static function id(): string
    {
        $id = $_SERVER['MENUCHI_REQUEST_ID'] ?? '';
        return is_string($id) && preg_match('/^[a-f0-9]{32}$/', $id) ? $id : '';
    }

    public static function method(): string
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST' && isset($_POST['_method'])) {
            $override = strtoupper((string) $_POST['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                return $override;
            }
        }

        return $method;
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    /** Path below the front controller, e.g. "/products/12". */
    public static function path(): string
    {
        $path = (string) ($_SERVER['PATH_INFO'] ?? '');

        if ($path === '') {
            $uri  = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
            $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            if ($script !== '' && str_starts_with($uri, $script)) {
                $path = substr($uri, strlen($script));
            } else {
                $path = $uri;
            }
        }

        $path = rawurldecode($path);
        $path = str_replace('\\', '/', $path);

        // Collapse duplicate slashes and neutralise traversal attempts.
        $path = preg_replace('#/+#', '/', $path) ?? '/';
        if (str_contains($path, '..') || str_contains($path, "\0")) {
            return '/';
        }

        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$payload !== null) {
            return self::$payload;
        }

        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        $payload     = $_POST;

        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input', false, null, 0, 262_145);
            if (!is_string($raw)) {
                throw new InvalidRequestException('Request body could not be read.');
            }
            $payload = self::decodeJsonBody($raw);
        }

        return self::$payload = $payload;
    }

    /** @return array<string,mixed> */
    public static function decodeJsonBody(string $raw): array
    {
        if (strlen($raw) > 262_144) {
            throw new PayloadTooLargeException('JSON request body exceeds the allowed size.');
        }
        if (trim($raw) === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new InvalidRequestException('Malformed JSON request body.', 0, $error);
        }
        if (!is_array($decoded)) {
            throw new InvalidRequestException('JSON request body must be an object or array.');
        }

        return $decoded;
    }

    public static function input(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function string(string $key, string $default = ''): string
    {
        $value = self::all()[$key] ?? $default;

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        return self::parseIntValue(self::all()[$key] ?? null, $default);
    }

    public static function queryInt(string $key, int $default = 0): int
    {
        return self::parseIntValue($_GET[$key] ?? null, $default);
    }

    public static function nonNegativeInt(string $key, int $default = 0): int
    {
        $value = self::int($key, $default);
        if ($value < 0) throw new InvalidRequestException('Integer request value must be non-negative.');
        return $value;
    }

    public static function queryNonNegativeInt(string $key, int $default = 0): int
    {
        $value = self::queryInt($key, $default);
        if ($value < 0) throw new InvalidRequestException('Integer query value must be non-negative.');
        return $value;
    }

    public static function parseIntValue(mixed $value, int $default = 0): int
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (!is_scalar($value) || is_bool($value)) {
            throw new InvalidRequestException('Integer request value is invalid.');
        }

        $normalised = Validator::normaliseDigits(trim((string) $value));
        if (!preg_match('/^-?(?:0|[1-9][0-9]{0,17})$/', $normalised)) {
            throw new InvalidRequestException('Integer request value is invalid.');
        }
        $parsed = filter_var($normalised, FILTER_VALIDATE_INT);
        if (!is_int($parsed)) {
            throw new InvalidRequestException('Integer request value is out of range.');
        }

        return $parsed;
    }

    public static function bool(string $key): bool
    {
        $value = self::all()[$key] ?? null;

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function query(string $key, string $default = ''): string
    {
        $value = $_GET[$key] ?? $default;

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    public static function ip(): string
    {
        return Security::clientIp();
    }

    public static function userAgent(): string
    {
        return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public static function wantsJson(): bool
    {
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $xhr    = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));

        return str_contains($accept, 'application/json') || $xhr === 'xmlhttprequest';
    }

    public static function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : null;
    }
}
