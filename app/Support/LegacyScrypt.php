<?php

namespace App\Support;

/**
 * Verifies password hashes written by the Flask prototype:
 *   "<salt_hex>:<hash_hex>"  =  hashlib.scrypt(pw, salt, n=2**14, r=8, p=1)
 *
 * PHP ships no scrypt, so this is a dependency-free implementation (RFC 7914).
 * It takes ~1-2 s and ~20 MB per call, which is fine because it only runs once per
 * legacy account: on a successful login the hash is replaced by Laravel's Hash.
 * Verified against Python hashlib.scrypt test vectors.
 */
final class LegacyScrypt
{
    private const N = 16384;
    private const R = 8;
    private const P = 1;

    public static function isLegacy(string $stored): bool
    {
        return (bool) preg_match('/^(?:[0-9a-f]{2})+:(?:[0-9a-f]{2})+$/Di', $stored);
    }

    public static function verify(string $password, string $stored): bool
    {
        if (!self::isLegacy($stored)) {
            return false;
        }
        [$saltHex, $hashHex] = explode(':', $stored, 2);
        $expected = hex2bin($hashHex);
        $derived = self::derive($password, hex2bin($saltHex), strlen($expected));
        return hash_equals($expected, $derived);
    }

    public static function derive(string $password, string $salt, int $length, int $n = self::N, int $r = self::R, int $p = self::P): string
    {
        $blockLen = 128 * $r;
        $b = hash_pbkdf2('sha256', $password, $salt, 1, $p * $blockLen, true);
        $out = '';
        for ($i = 0; $i < $p; $i++) {
            $out .= self::roMix(substr($b, $i * $blockLen, $blockLen), $n, $r);
        }
        return hash_pbkdf2('sha256', $password, $out, 1, $length, true);
    }

    private static function roMix(string $block, int $n, int $r): string
    {
        $x = array_values(unpack('V*', $block));
        $v = [];
        for ($i = 0; $i < $n; $i++) {
            $v[$i] = pack('V*', ...$x); // keep V as binary strings: ~16 MB instead of ~100 MB of PHP ints
            $x = self::blockMix($x, $r);
        }
        $last = 16 * (2 * $r - 1);
        for ($i = 0; $i < $n; $i++) {
            $j = $x[$last] & ($n - 1);
            $vj = unpack('V*', $v[$j]);
            $t = [];
            foreach ($x as $k => $w) {
                $t[$k] = $w ^ $vj[$k + 1];
            }
            $x = self::blockMix($t, $r);
        }
        return pack('V*', ...$x);
    }

    /** @param int[] $b 32*r words */
    private static function blockMix(array $b, int $r): array
    {
        $x = array_slice($b, 16 * (2 * $r - 1), 16);
        $even = [];
        $odd = [];
        for ($i = 0; $i < 2 * $r; $i++) {
            $blk = array_slice($b, 16 * $i, 16);
            for ($k = 0; $k < 16; $k++) {
                $x[$k] ^= $blk[$k];
            }
            $x = self::salsa8($x);
            if ($i % 2 === 0) {
                array_push($even, ...$x);
            } else {
                array_push($odd, ...$x);
            }
        }
        return array_merge($even, $odd);
    }

    /** Salsa20/8 core on 16 little-endian 32-bit words. */
    private static function salsa8(array $in): array
    {
        $x = $in;
        for ($i = 0; $i < 8; $i += 2) {
            // columns
            $t = ($x[0] + $x[12]) & 0xFFFFFFFF;  $x[4]  ^= (($t << 7)  | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x[4] + $x[0]) & 0xFFFFFFFF;   $x[8]  ^= (($t << 9)  | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x[8] + $x[4]) & 0xFFFFFFFF;   $x[12] ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x[12] + $x[8]) & 0xFFFFFFFF;  $x[0]  ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x[5] + $x[1]) & 0xFFFFFFFF;   $x[9]  ^= (($t << 7)  | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x[9] + $x[5]) & 0xFFFFFFFF;   $x[13] ^= (($t << 9)  | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x[13] + $x[9]) & 0xFFFFFFFF;  $x[1]  ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x[1] + $x[13]) & 0xFFFFFFFF;  $x[5]  ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x[10] + $x[6]) & 0xFFFFFFFF;  $x[14] ^= (($t << 7)  | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x[14] + $x[10]) & 0xFFFFFFFF; $x[2]  ^= (($t << 9)  | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x[2] + $x[14]) & 0xFFFFFFFF;  $x[6]  ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x[6] + $x[2]) & 0xFFFFFFFF;   $x[10] ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x[15] + $x[11]) & 0xFFFFFFFF; $x[3]  ^= (($t << 7)  | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x[3] + $x[15]) & 0xFFFFFFFF;  $x[7]  ^= (($t << 9)  | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x[7] + $x[3]) & 0xFFFFFFFF;   $x[11] ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x[11] + $x[7]) & 0xFFFFFFFF;  $x[15] ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            // rows
            $t = ($x[0] + $x[3]) & 0xFFFFFFFF;   $x[1]  ^= (($t << 7)  | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x[1] + $x[0]) & 0xFFFFFFFF;   $x[2]  ^= (($t << 9)  | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x[2] + $x[1]) & 0xFFFFFFFF;   $x[3]  ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x[3] + $x[2]) & 0xFFFFFFFF;   $x[0]  ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x[5] + $x[4]) & 0xFFFFFFFF;   $x[6]  ^= (($t << 7)  | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x[6] + $x[5]) & 0xFFFFFFFF;   $x[7]  ^= (($t << 9)  | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x[7] + $x[6]) & 0xFFFFFFFF;   $x[4]  ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x[4] + $x[7]) & 0xFFFFFFFF;   $x[5]  ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x[10] + $x[9]) & 0xFFFFFFFF;  $x[11] ^= (($t << 7)  | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x[11] + $x[10]) & 0xFFFFFFFF; $x[8]  ^= (($t << 9)  | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x[8] + $x[11]) & 0xFFFFFFFF;  $x[9]  ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x[9] + $x[8]) & 0xFFFFFFFF;   $x[10] ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
            $t = ($x[15] + $x[14]) & 0xFFFFFFFF; $x[12] ^= (($t << 7)  | ($t >> 25)) & 0xFFFFFFFF;
            $t = ($x[12] + $x[15]) & 0xFFFFFFFF; $x[13] ^= (($t << 9)  | ($t >> 23)) & 0xFFFFFFFF;
            $t = ($x[13] + $x[12]) & 0xFFFFFFFF; $x[14] ^= (($t << 13) | ($t >> 19)) & 0xFFFFFFFF;
            $t = ($x[14] + $x[13]) & 0xFFFFFFFF; $x[15] ^= (($t << 18) | ($t >> 14)) & 0xFFFFFFFF;
        }
        for ($i = 0; $i < 16; $i++) {
            $x[$i] = ($x[$i] + $in[$i]) & 0xFFFFFFFF;
        }
        return $x;
    }
}
