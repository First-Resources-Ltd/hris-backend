<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;

/** Reads and writes module_records. Amounts, health data and personal data of candidates are only kept in the private part. */
class ModuleStore
{
    public function __construct(private SalaryVault $vault)
    {
    }

    public const DELETED = 'Deleted';

    /**
     * Marks a never-used record as deleted. Its key is freed so the same key can be used again; the sealed part is bound to the key,
     * so it is dropped (the plain part and the audit keep what was deleted).
     */
    public static function deleted(object $row): array
    {
        return ['status' => self::DELETED, 'record_key' => mb_substr($row->record_key, 0, 160).'~deleted'.$row->id, 'private_encrypted' => null];
    }

    public function query(string $collection)
    {
        // a deleted draft stays in the table (the application account may not delete rows) but is never read again
        return DB::connection('hris')->table('module_records')->where('module_records.collection', $collection)->where('module_records.status', '<>', self::DELETED);
    }

    /** @return array<int, object> with ->fields: the data and the private part together */
    public function all(string $collection, ?string $status = null): array
    {
        return $this->query($collection)->when($status, fn ($q) => $q->where('status', $status))->orderBy('id')->get()
            ->each(fn ($r) => $r->fields = $this->fields($r))->all();
    }

    public function fields(object $r): array
    {
        return $this->private($r) + (json_decode($r->data, true, 64, JSON_THROW_ON_ERROR) ?: []);
    }

    public function private(object $r): array
    {
        return $r->private_encrypted === null ? [] : json_decode($this->vault->open($this->purpose($r->collection, $r->record_key), $r->private_encrypted), true, 64, JSON_THROW_ON_ERROR);
    }

    /** The two data columns. An empty private part is not stored. */
    public function columns(string $collection, string $key, array $data, array $private = []): array
    {
        $json = fn (array $v) => json_encode((object) $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return ['data' => $json($data), 'private_encrypted' => $private ? $this->vault->seal($this->purpose($collection, $key), $json($private)) : null];
    }

    /** A setting without an employee, for example the areas of the leave travel allowance. */
    public function setting(string $name, mixed $default = null): mixed
    {
        $r = $this->query('_setting')->where('record_key', $name)->first();

        return $r ? ($this->fields($r)['value'] ?? $default) : $default;
    }

    private function purpose(string $collection, string $key): string
    {
        return SalaryVault::purpose('module_records.private', $collection.'|'.$key);
    }
}
