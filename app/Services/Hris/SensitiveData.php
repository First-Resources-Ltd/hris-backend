<?php

namespace App\Services\Hris;

use RuntimeException;

/**
 * Identity, tax, bank and member numbers. Stored as: the encrypted number, a keyed hash to find equal numbers, and the
 * last four characters. A number only opens with the purpose it was saved for, so it cannot be copied to another kind of field.
 */
class SensitiveData
{
    private const CIPHER = 'aes-256-gcm';

    /** @return array{encrypted:?string, hash:?string, last4:?string} */
    public function seal(string $purpose, ?string $value): array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return ['encrypted' => null, 'hash' => null, 'last4' => null];
        }
        $iv = random_bytes(12);
        $text = openssl_encrypt($value, self::CIPHER, $this->key('data_key'), OPENSSL_RAW_DATA, $iv, $tag, 'hris|'.$purpose, 16);
        if ($text === false) {
            throw new RuntimeException('The value cannot be encrypted.');
        }
        $plain = $this->normal($value);

        return [
            'encrypted' => 'v1:'.base64_encode($iv.$tag.$text),
            'hash' => $this->hash($purpose, $value),
            // a short number would be shown completely
            'last4' => strlen($plain) > 6 ? substr($plain, -4) : null,
        ];
    }

    public function open(string $purpose, ?string $sealed): ?string
    {
        if ($sealed === null || $sealed === '') {
            return null;
        }
        $raw = str_starts_with($sealed, 'v1:') ? base64_decode(substr($sealed, 3), true) : false;
        $value = $raw !== false && strlen($raw) > 28
            ? openssl_decrypt(substr($raw, 28), self::CIPHER, $this->key('data_key'), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'hris|'.$purpose)
            : false;
        if ($value === false) {
            throw new RuntimeException('The value cannot be opened: it was changed, or the key is wrong.');
        }

        return $value;
    }

    /** Equal numbers have the same hash, also when they are written with spaces, dots or dashes. */
    public function hash(string $purpose, string $value): string
    {
        return hash_hmac('sha256', $purpose.'|'.$this->normal($value), $this->key('hash_key'));
    }

    public static function mask(?string $last4, bool $filled): ?string
    {
        return $filled ? '••••'.($last4 ?? '') : null;
    }

    private function normal(string $value): string
    {
        $v = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $value));

        return $v !== '' ? $v : trim($value);
    }

    private function key(string $name): string
    {
        $key = base64_decode((string) config('hris.'.$name), true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('HRIS_'.strtoupper($name).' is missing or is not a 32-byte key.');
        }

        return $key;
    }
}
