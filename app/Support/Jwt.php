<?php

namespace App\Support;

use RuntimeException;

/**
 * Минимальный JWT без сторонних пакетов (сборка Docker работает офлайн):
 *  - подпись ES256 — client_secret для Sign in with Apple;
 *  - проверка RS256 по набору ключей JWKS — id_token от Apple.
 */
class Jwt
{
    public static function encode(array $header, array $claims, string $privateKeyPem): string
    {
        $segments = [self::b64(json_encode($header, JSON_UNESCAPED_SLASHES)), self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES))];
        $input = implode('.', $segments);

        $key = openssl_pkey_get_private($privateKeyPem);
        if ($key === false || ! openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Cannot sign JWT: invalid private key.');
        }

        // OpenSSL отдаёт подпись ECDSA в DER, а JWT ждёт r||s по 32 байта
        return $input.'.'.self::b64(self::derToRaw($der, 32));
    }

    /**
     * Проверить подпись RS256 по JWKS и вернуть claims.
     *
     * @param  array{keys: list<array<string, string>>}  $jwks
     */
    public static function verifyRs256(string $token, array $jwks): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Malformed JWT.');
        }
        [$h, $p, $s] = $parts;
        $header = json_decode(self::unb64($h), true);
        $claims = json_decode(self::unb64($p), true);
        if (! is_array($header) || ! is_array($claims) || ($header['alg'] ?? null) !== 'RS256') {
            throw new RuntimeException('Unsupported JWT.');
        }

        $jwk = collect($jwks['keys'] ?? [])->first(fn (array $key) => ($key['kid'] ?? null) === ($header['kid'] ?? null) && ($key['kty'] ?? null) === 'RSA');
        if (! $jwk) {
            throw new RuntimeException('Unknown JWT key.');
        }

        if (openssl_verify("{$h}.{$p}", self::unb64($s), self::rsaPem($jwk['n'], $jwk['e']), OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Bad JWT signature.');
        }

        return $claims;
    }

    public static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function unb64(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/').str_repeat('=', (4 - strlen($data) % 4) % 4));
    }

    /** Открытый ключ RSA из JWK (n, e) в PEM: SubjectPublicKeyInfo { rsaEncryption, RSAPublicKey { n, e } } */
    public static function rsaPem(string $n, string $e): string
    {
        $rsaKey = self::seq(self::int(self::unb64($n)).self::int(self::unb64($e)));
        $algorithm = self::seq("\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00");
        $spki = self::seq($algorithm.self::tlv("\x03", "\x00".$rsaKey));

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private static function derToRaw(string $der, int $size): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $value = ltrim(substr($der, $offset + 2, $length), "\x00");
            $out .= str_pad($value, $size, "\x00", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $out;
    }

    private static function int(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '' || ord($bytes[0]) & 0x80) {
            $bytes = "\x00".$bytes;
        }

        return self::tlv("\x02", $bytes);
    }

    private static function seq(string $content): string
    {
        return self::tlv("\x30", $content);
    }

    private static function tlv(string $tag, string $content): string
    {
        $length = strlen($content);
        if ($length < 0x80) {
            return $tag.chr($length).$content;
        }
        $bytes = ltrim(pack('N', $length), "\x00");

        return $tag.chr(0x80 | strlen($bytes)).$bytes.$content;
    }
}
