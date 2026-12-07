<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;

class PasswordService
{
    private const MAX = 128;

    private static ?string $dummy = null;

    public function __construct(private SecuritySettings $settings)
    {
    }

    public function hash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    /** Takes the same time for an unknown account, so the answer does not show which accounts exist. */
    public function verify(string $password, ?string $hash): bool
    {
        if (strlen($password) > self::MAX * 4) {
            return false;
        }
        self::$dummy ??= $this->hash(bin2hex(random_bytes(16)));
        $ok = password_verify($password, $hash ?: self::$dummy);

        return $ok && (bool) $hash;
    }

    /** Passwords everyone tries first; the Security Policy adds its own (Weak Password). Compared without case and without the digits and symbols at the end. */
    private const WEAK = ['password', 'passw0rd', 'p@ssword', 'p@ssw0rd', 'qwerty', 'qwertyuiop', 'asdfgh', 'asdfghjkl', 'zxcvbn', 'abc123', 'abcdef', 'letmein',
        'welcome', 'admin', 'administrator', 'iloveyou', 'monkey', 'dragon', 'sunshine', 'princess', 'football', 'baseball', 'superman', 'trustno1',
        'master', 'login', 'changeme', 'default', 'secret', 'rahasia', 'katasandi', 'sayang', 'bismillah', 'indonesia', 'jakarta', 'hris', 'payroll',
        '12345678', '123456789', '1234567890', '11111111', '00000000', '87654321', '1q2w3e4r', '1qaz2wsx', 'qazwsx'];

    /** The rules of the Security Policy. Returns a message, or null when the password is allowed. */
    public function problem(string $password, string $userId, string $name, ?string $employeeNo = null): ?string
    {
        $s = $this->settings->get();
        $min = max(8, (int) $s['min']);
        $low = mb_strtolower($password);
        $first = mb_strtolower(explode(' ', trim($name))[0]);

        return match (true) {
            mb_strlen($password) < $min => "Use at least $min characters.",
            mb_strlen($password) > self::MAX => 'Use at most '.self::MAX.' characters.',
            $s['complex'] === 'Yes' && ! (preg_match('/[a-z]/', $password) && preg_match('/[A-Z]/', $password) && preg_match('/\d/', $password) && preg_match('/[^A-Za-z0-9]/', $password)) => 'Use upper and lower case, a number and a symbol.',
            str_contains($low, mb_strtolower($userId)) || (mb_strlen($first) > 2 && str_contains($low, $first)) => 'Do not use your user ID or name.',
            $employeeNo !== null && mb_strlen(trim($employeeNo)) >= 4 && str_contains($low, mb_strtolower(trim($employeeNo))) => 'Do not use your employee number (NIK).',
            $this->weak($low, $s['weak'] ?? []) => 'This password is too easy to guess. Choose another one.',
            default => null,
        };
    }

    private function weak(string $low, array $own): bool
    {
        $core = preg_replace('/[^a-z]+$/u', '', $low);
        foreach (array_merge(self::WEAK, $own) as $w) {
            $w = mb_strtolower((string) $w);
            if ($w !== '' && ($low === $w || $core === $w)) {
                return true;
            }
        }

        return false;
    }

    /** True when the password is the current one or one of the earlier ones the Security Policy keeps (hist; 0 = no check). */
    public function usedBefore(int $userId, string $password, ?string $current): bool
    {
        $n = (int) ($this->settings->get()['hist'] ?? 0);
        if ($n < 1) {
            return false;
        }
        if ($current && password_verify($password, $current)) {
            return true;
        }
        foreach (DB::connection('hris')->table('password_history')->where('user_id', $userId)->orderByDesc('id')->limit($n - 1)->pluck('password_hash') as $h) {
            if ($n > 1 && password_verify($password, $h)) {
                return true;
            }
        }

        return false;
    }

    /** Keeps the password that is replaced, for usedBefore; only the last 12 (the highest hist) are kept. */
    public function remember(int $userId, ?string $hash): void
    {
        if (! $hash) {
            return;
        }
        $db = DB::connection('hris');
        $db->table('password_history')->insert(['user_id' => $userId, 'password_hash' => $hash, 'created_at' => HrisTime::now()]);
        $keep = $db->table('password_history')->where('user_id', $userId)->orderByDesc('id')->limit(12)->pluck('id')->all();
        $db->table('password_history')->where('user_id', $userId)->whereNotIn('id', $keep)->delete();
    }

    /** A random password for one use; the user must change it after signing in. */
    public function oneTime(): string
    {
        $sets = ['abcdefghjkmnpqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!@#%*?-_'];
        $pick = fn (string $s) => $s[random_int(0, strlen($s) - 1)];
        $c = array_map($pick, $sets);
        $length = max(16, min(self::MAX, (int) $this->settings->get()['min']));
        while (count($c) < $length) {
            $c[] = $pick(implode('', $sets));
        }
        for ($i = count($c) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$c[$i], $c[$j]] = [$c[$j], $c[$i]];
        }

        return implode('', $c);
    }
}
