<?php

namespace App\Services\Hris;

use RuntimeException;

/**
 * Encrypts salary amounts. Stored as s1:<key id>:<base64 of nonce (12), tag (16), text>, with AES-256-GCM. The text is
 * filled up to a multiple of 64 bytes, so its length does not show how large the amount is. A value only opens with the
 * purpose it was saved for (table, column and employee). An amount that cannot be opened is an error, never 0 or empty.
 */
class SalaryVault
{
    private const CIPHER = 'aes-256-gcm';

    /** in JSON a sealed value is {"_salary": "s1:…"} */
    private const MARK = '_salary';

    public function __construct(private SchemaService $schema)
    {
    }

    /** The purpose of a value of one employee. */
    public static function purpose(string $tableColumn, int|string $employeeId): string
    {
        return $tableColumn.'|'.$employeeId;
    }

    public function seal(string $purpose, ?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $text = $value."\x80";
        $text .= str_repeat("\0", (64 - strlen($text) % 64) % 64);
        $key = $this->keys()[0];
        $iv = random_bytes(12);
        $out = openssl_encrypt($text, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, 'hris-salary|'.$purpose, 16);
        if ($out === false) {
            throw new RuntimeException('The salary amount cannot be encrypted.');
        }

        return 's1:'.self::keyId($key).':'.base64_encode($iv.$tag.$out);
    }

    public function open(string $purpose, ?string $sealed): ?string
    {
        if ($sealed === null) {
            return null;
        }
        $p = explode(':', $sealed);
        $raw = count($p) === 3 && $p[0] === 's1' ? base64_decode($p[2], true) : false;
        if ($raw !== false && strlen($raw) > 28) {
            foreach ($this->keys() as $key) {
                if (self::keyId($key) !== $p[1]) {
                    continue;
                }
                $text = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'hris-salary|'.$purpose);
                $text = $text === false ? '' : rtrim($text, "\0");
                if (str_ends_with($text, "\x80")) {
                    return substr($text, 0, -1);
                }
            }
        }
        throw new RuntimeException('A salary amount cannot be opened: it was changed or moved, or the key is wrong.');
    }

    /** Seals the fields with these names, at every level. @param string[] $names */
    public function sealJson(array $data, string $purpose, array $names): array
    {
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array($k, $names, true)) {
                // as JSON, so a number stays a number and a list stays a list
                $data[$k] = $v === null || $v === '' ? $v
                    : [self::MARK => $this->seal($purpose.'|'.$k, json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))];
            } elseif (is_array($v)) {
                $data[$k] = $this->sealJson($v, $purpose, $names);
            }
        }

        return $data;
    }

    public function openJson(array $data, string $purpose): array
    {
        return $this->eachSealed($data, $purpose, fn ($sealed, $p) => json_decode($this->open($p, $sealed), true, 512, JSON_THROW_ON_ERROR));
    }

    /** For a user who may not see salaries. */
    public function maskJson(array $data): array
    {
        return $this->eachSealed($data, '', fn () => '••••');
    }

    /** The same data, sealed with the newest key. */
    public function resealJson(array $data, string $purpose): array
    {
        return $this->eachSealed($data, $purpose, fn ($sealed, $p) => [self::MARK => $this->seal($p, $this->open($p, $sealed))]);
    }

    /** The salary fields of an audit row or of a transaction. A general master (minimum wage, tax …) has none. @return string[] */
    public function names(?string $route): array
    {
        $masters = config('hris.salary_masters');

        return $masters[$route] ?? ($route !== null && $this->schema->collection($route) ? [] : config('hris.salary_fields'));
    }

    /** @return string[] the ids of the keys, the newest first */
    public function keyIds(): array
    {
        return array_map(self::keyId(...), $this->keys());
    }

    private static function keyId(string $key): string
    {
        return substr(hash('sha256', 'hris-salary-key-id|'.$key), 0, 8);
    }

    private function eachSealed(array $data, string $purpose, callable $work): array
    {
        foreach ($data as $k => $v) {
            if (! is_array($v)) {
                continue;
            }
            $data[$k] = array_keys($v) === [self::MARK] && is_string($v[self::MARK])
                ? $work($v[self::MARK], $purpose.'|'.$k) : $this->eachSealed($v, $purpose, $work);
        }

        return $data;
    }

    /** @return string[] the newest key first, then the older keys */
    private function keys(): array
    {
        $out = [];
        foreach (array_merge([(string) config('hris.salary_key')], array_filter(explode(',', (string) config('hris.salary_old_keys')))) as $k) {
            $key = base64_decode(trim($k), true);
            if ($key === false || strlen($key) !== 32) {
                throw new RuntimeException('HRIS_SALARY_KEY is missing, or a salary key is not a 32-byte key.');
            }
            $out[] = $key;
        }

        return $out;
    }
}
