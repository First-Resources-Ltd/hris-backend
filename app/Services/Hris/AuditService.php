<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;
use LogicException;

/** Audit rows are only added. Each row is signed together with the row before it. */
class AuditService
{
    public function __construct(private SalaryVault $vault)
    {
    }

    private const FIELDS = ['occurred_at', 'user_id', 'user_code', 'user_name', 'group_name', 'action', 'result', 'route', 'record', 'before_value', 'after_value', 'detail', 'ip_address', 'device', 'previous_hash'];

    private const SECRET = '/password|token|csrf|secret/i';

    /** Must run in the same transaction as the change it describes, as the last step. */
    public function add(array $row, ?object $actor = null): void
    {
        $db = DB::connection('hris');
        if ($db->transactionLevel() < 1) {
            throw new LogicException('An audit row needs a transaction.');
        }
        $head = json_decode($db->table('settings')->where('setting_key', 'audit_head')->lockForUpdate()->value('value'), true);
        $cut = fn ($v, int $n) => $v === null || $v === '' ? null : mb_substr((string) $v, 0, $n);
        $r = [
            'occurred_at' => HrisTime::now(),
            'user_id' => $actor->id ?? null,
            'user_code' => $cut($row['user_code'] ?? $actor->user_id ?? null, 255),
            'user_name' => $cut($actor->name ?? null, 255),
            'group_name' => $cut($actor->group_name ?? null, 255),
            'action' => $row['action'],
            'result' => $row['result'] ?? 'Success',
            'route' => $cut($row['route'] ?? null, 150),
            'record' => $cut($row['record'] ?? null, 255),
            'before_value' => null,
            'after_value' => null,
            'detail' => $cut($row['detail'] ?? null, 10000),
            'ip_address' => $cut(request()->ip(), 45),
            'device' => $cut(request()->userAgent(), 255),
            'previous_hash' => $head['hash'],
        ];
        // salary amounts are only stored encrypted, also here
        $seal = fn ($v) => $this->json(is_array($v) ? $this->vault->sealJson($v, self::purpose($r['route'], $r['record']), $this->vault->names($r['route'])) : $v);
        $r['before_value'] = $seal($row['before'] ?? null);
        $r['after_value'] = $seal($row['after'] ?? null);
        $r['row_hash'] = $this->hash($r);
        $db->table('audit_logs')->insert($r);
        $db->table('settings')->where('setting_key', 'audit_head')->update([
            'value' => json_encode(['hash' => $r['row_hash'], 'count' => $head['count'] + 1]), 'updated_at' => $r['occurred_at'],
        ]);
    }

    public static function purpose(?string $route, ?string $record): string
    {
        return SalaryVault::purpose('audit', $route.'|'.$record);
    }

    /** @return array{rows:int, problem:?string} */
    public function verify(): array
    {
        return DB::connection('hris')->transaction(function () {
            $db = DB::connection('hris');
            $head = json_decode($db->table('settings')->where('setting_key', 'audit_head')->lockForUpdate()->value('value'), true);
            $n = 0;
            $prev = null;
            foreach ($db->table('audit_logs')->orderBy('id')->lazy(1000) as $row) {
                $n++;
                $r = (array) $row;
                if ($r['previous_hash'] !== $prev || ! hash_equals($this->hash($r), $r['row_hash'])) {
                    return ['rows' => $n, 'problem' => "Audit row {$r['id']} was changed, or a row before it is missing."];
                }
                $prev = $r['row_hash'];
            }
            $ok = $head['count'] === $n && $head['hash'] === $prev;

            return ['rows' => $n, 'problem' => $ok ? null : 'The newest audit rows are missing.'];
        });
    }

    private function hash(array $r): string
    {
        $key = (string) config('hris.audit_key');
        if (strlen($key) < 32) {
            throw new LogicException('HRIS_AUDIT_KEY is missing or too short.');
        }
        $v = array_map(fn ($f) => $r[$f] === null ? null : (string) $r[$f], self::FIELDS);

        return hash_hmac('sha256', json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $key);
    }

    private function json(mixed $v): ?string
    {
        return $v === null ? null : json_encode($this->clean($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function clean(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        $o = [];
        foreach ($v as $k => $x) {
            if (! is_string($k) || ! preg_match(self::SECRET, $k)) {
                $o[$k] = $this->clean($x);
            }
        }

        return $o;
    }
}
