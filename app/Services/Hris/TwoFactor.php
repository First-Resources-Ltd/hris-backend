<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;

/**
 * Two-step sign-in with an authenticator app (TOTP, RFC 6238: SHA-1, 6 digits, 30 seconds), as in the vendor HRIS
 * (the user, 04-12-2026). One step before and after is accepted for a clock that is a little off; a step that was used
 * once is not accepted again. The secret is kept encrypted.
 */
class TwoFactor
{
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function __construct(private SalaryVault $vault)
    {
    }

    public function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($chunk) => self::B32[bindec($chunk)], str_split($bits, 5)));
    }

    public function seal(int $userId, string $secret): string
    {
        return $this->vault->seal(SalaryVault::purpose('users.totp_secret', (string) $userId), $secret);
    }

    public function secretOf(object $user): ?string
    {
        return $user->totp_secret_encrypted === null ? null : $this->vault->open(SalaryVault::purpose('users.totp_secret', (string) $user->id), $user->totp_secret_encrypted);
    }

    public function code(string $secret, int $step): string
    {
        $key = '';
        $bits = '';
        foreach (str_split(strtoupper($secret)) as $c) {
            $bits .= str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT);
        }
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr(bindec($byte));
            }
        }
        $h = hash_hmac('sha1', pack('J', $step), $key, true);
        $o = ord($h[19]) & 0x0F;
        $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);

        return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), 30);
    }

    /** The step of a good code that was not used before, or null. Saves the step, so the code cannot be used again. */
    public function check(object $user, string $code, ?string $secret = null): ?int
    {
        $secret ??= $this->secretOf($user);
        if ($secret === null || ! preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $now = self::step();
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (hash_equals($this->code($secret, $step), $code) && $step > (int) $user->totp_last_step) {
                DB::connection('hris')->table('users')->where('id', $user->id)->update(['totp_last_step' => $step]);

                return $step;
            }
        }

        return null;
    }

    public function uri(string $userId, string $secret): string
    {
        return 'otpauth://totp/'.rawurlencode('HRIS:'.$userId).'?secret='.$secret.'&issuer=HRIS&digits=6&period=30';
    }
}
