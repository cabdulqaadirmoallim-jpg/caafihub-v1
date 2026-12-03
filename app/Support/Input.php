<?php

namespace App\Support;

use Illuminate\Http\Request;
use stdClass;

/**
 * Request-parsing helpers that reproduce the Python prototype's semantics
 * (body(), to_int(), str().strip(), truthiness) so validation behaves the same.
 */
final class Input
{
    /** body(): the JSON payload must be a JSON *object*. */
    public static function body(Request $request): array
    {
        if (!$request->isJson()) {
            throw new ApiError('JSON object body required');
        }
        $d = json_decode($request->getContent());
        if (!$d instanceof stdClass) {
            throw new ApiError('JSON object body required');
        }
        return (array) $d; // shallow: nested JSON objects stay stdClass, lists stay arrays
    }

    /** Python str.strip() — also strips Unicode whitespace. */
    public static function strip(string $s): string
    {
        $r = preg_replace('/^\s+|\s+$/u', '', $s);
        return $r ?? trim($s);
    }

    /** str(d.get(key, default)) for scalar input; null / non-scalars become ''. */
    public static function str(array $d, string $key, string $default = ''): string
    {
        $v = array_key_exists($key, $d) ? $d[$key] : $default;
        return is_scalar($v) ? (string) $v : '';
    }

    /** Optional free-text column: null stays null, scalars become strings. */
    public static function optStr(array $d, string $key): ?string
    {
        $v = $d[$key] ?? null;
        if ($v === null) {
            return null;
        }
        if (!is_scalar($v)) {
            throw new ApiError("$key must be a string");
        }
        return (string) $v;
    }

    /** Python truthiness (note: "0" is truthy in Python, falsy in PHP). */
    public static function truthy(mixed $v): bool
    {
        if ($v === null || $v === false || $v === 0 || $v === 0.0 || $v === '' || $v === []) {
            return false;
        }
        if ($v instanceof stdClass) {
            return (array) $v !== [];
        }
        return true;
    }

    /** to_int(): ints and numeric strings/floats accepted, booleans rejected. */
    public static function toInt(mixed $v, string $name, ?int $minimum = null): int
    {
        $fail = fn () => new ApiError("$name must be an integer");

        if (is_bool($v)) {
            throw $fail();
        } elseif (is_int($v)) {
            $n = $v;
        } elseif (is_float($v)) {
            if (!is_finite($v) || abs($v) >= 9.2e18) {
                throw $fail();
            }
            $n = (int) $v; // truncates toward zero, like int(3.7)
        } elseif (is_string($v)) {
            $s = self::strip($v);
            if (!preg_match('/^[+-]?\d+$/D', $s) || strlen(ltrim($s, '+-0')) > 18) {
                throw $fail();
            }
            $n = (int) $s;
        } else {
            throw $fail();
        }

        if ($minimum !== null && $n < $minimum) {
            throw new ApiError("$name must be >= $minimum");
        }
        return $n;
    }

    /** Query-string value as a trimmed string ('' if missing or an array). */
    public static function query(Request $request, string $key, string $default = ''): string
    {
        $v = $request->query($key, $default);
        return is_string($v) ? self::strip($v) : $default;
    }

    /**
     * Optional place name (city or district): trimmed, inner whitespace collapsed; '' -> null; otherwise 2-60 chars.
     */
    public static function place(array $d, string $key): ?string
    {
        $v = preg_replace('/\s+/u', ' ', self::strip(self::str($d, $key))) ?? '';
        if ($v === '') {
            return null;
        }
        if (mb_strlen($v) < 2 || mb_strlen($v) > 60) {
            throw new ApiError('city and district must be 2-60 characters');
        }
        return $v;
    }

    /**
     * ILIKE pattern for a substring search: % _ and \ in the user's text are matched literally.
     * Relies on backslash being PostgreSQL's default LIKE escape. Do not add ESCAPE '\' to the SQL:
     * PDO's placeholder parser reads '\' as an escaped quote and loses the following ? parameters.
     */
    public static function likeContains(string $q): string
    {
        return '%' . addcslashes($q, '%_\\') . '%';
    }
}
