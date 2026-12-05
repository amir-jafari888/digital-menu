<?php
declare(strict_types=1);

namespace App\Core;

/** Strict parser for positive numeric identifiers captured from API route paths. */
final class RouteParam
{
    public static function positiveInt(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,17}$/', $value)) {
            throw new \InvalidArgumentException('Invalid numeric route parameter.');
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT);
        if (!is_int($parsed) || $parsed < 1) {
            throw new \InvalidArgumentException('Numeric route parameter is out of range.');
        }

        return $parsed;
    }
}
