<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;

/** Policies and automatic numbers. A setting that was never saved has the value HRIS starts with. */
class PolicyService
{
    public const APPROVE_FIRST = ['Approve then Post', 'Approve then Disburse'];

    public function __construct(private SchemaService $schema)
    {
    }

    public function get(string $policy): array
    {
        $saved = json_decode((string) DB::connection('hris')->table('master_records')->where('collection', '/policy')->where('record_key', $policy)->value('data'), true);

        return is_array($saved) ? $saved : [];
    }

    /** One setting, for example value('loan', 'multi'). */
    public function value(string $policy, string $setting): mixed
    {
        $saved = $this->get($policy)[$setting] ?? null;

        return $saved !== null && $saved !== '' ? $saved : config("hris.policy_default.$policy.$setting");
    }

    /** "No approval (...)": a saved record is approved and posted at once (the user, 03-12-2026). */
    public function postsOnSave(string $policy, string $setting): bool
    {
        return str_starts_with((string) ($this->get($policy)[$setting] ?? ''), 'No approval');
    }

    /** Approving only approves. Any other value (Post on approval, Disburse on approval, or unknown) also posts. */
    public function postsSeparately(string $policy, string $setting): bool
    {
        $value = $this->get($policy)[$setting] ?? self::APPROVE_FIRST[0];

        return in_array($value, self::APPROVE_FIRST, true);
    }

    /**
     * The next number, for example PCN/2026/0012. Must run in the transaction that saves the record: the row of the
     * sequence stays locked until then, so two records never get the same number.
     */
    public function nextNumber(string $policy, string $setting, string $type, string $date): string
    {
        // a number that came from the import or from another format is skipped
        return $this->next($policy, $setting, $date, fn (string $number) => DB::connection('hris')->table('transactions')->where('type', $type)->where('number', $number)->lockForUpdate()->exists());
    }

    /** The format of an automatic number. */
    public function numbering(string $policy, string $setting): array
    {
        return array_merge($this->schema->numbering($policy, $setting), $this->get($policy)['num'][$setting] ?? []);
    }

    /** @param callable(string): bool $used says whether a number is already used */
    public function next(string $policy, string $setting, string $date, callable $used): string
    {
        $n = $this->numbering($policy, $setting);
        $digits = max(1, min(12, (int) ($n['dig'] ?? 4)));
        $prefix = strtr((string) ($n['fmt'] ?? ''), ['{YYYY}' => substr($date, 0, 4), '{YY}' => substr($date, 2, 2), '{MM}' => substr($date, 5, 2)]);
        $key = ['sequence_key' => $policy.'.'.$setting, 'reset_key' => ($n['reset'] ?? '') === 'Yearly' ? substr($date, 0, 4) : 'all'];
        $db = DB::connection('hris');
        $db->table('number_sequences')->insertOrIgnore($key + ['last_number' => 0, 'updated_at' => HrisTime::now()]);
        $last = (int) $db->table('number_sequences')->where($key)->lockForUpdate()->value('last_number');
        do {
            $number = $prefix.str_pad((string) ++$last, $digits, '0', STR_PAD_LEFT);
        } while ($used($number));
        $db->table('number_sequences')->where($key)->update(['last_number' => $last, 'updated_at' => HrisTime::now()]);

        return $number;
    }
}
