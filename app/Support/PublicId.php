<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Encrypts database ids before they leave the API, and decrypts them on the way in.
 *
 * One AES-256 block holds the model type and the id, so the result is:
 * - deterministic: the same record always has the same public id (usable in filters and caches);
 * - typed: a venue id can never be used where a court id is expected;
 * - tamper-evident: a guessed or edited value decrypts to the wrong type tag and is rejected.
 *
 * The key is derived from APP_KEY, so ids differ between installations.
 */
final class PublicId
{
    private const CIPHER = 'aes-256-ecb';

    private const LENGTH = 22;

    public static function encode(string $model, int $id): string
    {
        $block = pack('a8J', self::type($model), $id);
        $encrypted = openssl_encrypt($block, self::CIPHER, self::key(), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);

        return rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=');
    }

    public static function decode(string $model, mixed $value): ?int
    {
        if (! is_string($value) || strlen($value) !== self::LENGTH || ! preg_match('/^[A-Za-z0-9_-]+$/', $value)) {
            return null;
        }

        $block = openssl_decrypt(base64_decode(strtr($value, '-_', '+/')), self::CIPHER, self::key(), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);
        if ($block === false || strlen($block) !== 16) {
            return null;
        }

        ['type' => $type, 'id' => $id] = unpack('Z8type/Jid', $block);

        return $type === self::type($model) && $id > 0 ? $id : null;
    }

    private static function type(string $model): string
    {
        return substr(Str::lower(class_basename($model)), 0, 8);
    }

    private static function key(): string
    {
        return hash_hmac('sha256', 'public-id', (string) config('app.key'), true);
    }
}
