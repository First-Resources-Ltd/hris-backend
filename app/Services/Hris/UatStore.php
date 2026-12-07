<?php

namespace App\Services\Hris;

use App\Http\Controllers\Hris\HrisStop;
use Illuminate\Support\Facades\DB;

/**
 * The data of the temporary UAT mode: the screens calculate, the server only keeps the data, encrypted as a whole.
 * The row HEAD has the revision of all data together. Every change must be based on the newest revision.
 */
class UatStore
{
    public const HEAD = '__head';

    public function __construct(private SalaryVault $vault, private AuditService $audit)
    {
    }

    public static function on(): bool
    {
        return config('hris.uat_mode') === true && config('hris.local_only') === true;
    }

    /** @return array{rev:int, records:array<int, array{id:int, collection:string, part:string, size:int}>} */
    public function state(): array
    {
        $head = $this->head(false);
        $rows = $this->table()->where('collection', '<>', self::HEAD)->orderBy('id')->selectRaw('id, collection, part, LENGTH(payload_encrypted) AS size')->get();

        return ['rev' => $head ? (int) $head->version : 0, 'records' => $rows->map(fn ($r) => (array) $r)->all()];
    }

    /** @param int[] $ids @return array<int, array{id:int, data:string}> */
    public function read(array $ids): array
    {
        $out = [];
        foreach ($this->table()->where('collection', '<>', self::HEAD)->whereIn('id', $ids)->orderBy('id')->get(['id', 'collection', 'part', 'payload_encrypted']) as $r) {
            $out[] = ['id' => (int) $r->id, 'data' => $this->open($r)];
        }

        return $out;
    }

    /**
     * Saves everything together, or nothing. Must run in a transaction. The same request again (the answer was lost)
     * is not saved twice.
     *
     * @param array<int, array{collection:string, part:string, data:string}> $set
     */
    public function save(int $rev, string $request, array $set, ?object $user): int
    {
        $head = $this->head(true) ?? throw new HrisStop(409, 'NO_DATA', 'The UAT data is not filled yet. Nothing was saved.');
        $mark = hash('sha256', json_encode([$rev, $request, $set], JSON_THROW_ON_ERROR));
        if ((int) $head->version === $rev + 1 && $this->open($head) === $mark) {
            return $rev + 1;
        }
        if ((int) $head->version !== $rev) {
            throw new HrisStop(409, 'CHANGED', 'The data was changed in another HRIS window. Nothing was saved.');
        }
        foreach ($set as $s) {
            $this->put($s['collection'], $s['part'], $s['data'], $user);
        }
        $this->put(self::HEAD, '', $mark, $user);
        $names = implode(', ', array_map(fn ($s) => $s['collection'].($s['part'] === '' ? '' : ' '.$s['part']), $set));
        $this->audit->add(['action' => 'Save', 'route' => '/uat_data', 'record' => 'Revision '.($rev + 1), 'detail' => 'UAT data: '.$names], $user);

        return $rev + 1;
    }

    /** The first data. Never replaces anything. @param array<int, array{collection:string, part:string, data:string}> $set */
    public function fill(array $set): void
    {
        if ($this->table()->lockForUpdate()->exists()) {
            throw new \DomainException('There is already UAT data. Nothing was changed.');
        }
        foreach ($set as $s) {
            $this->put($s['collection'], $s['part'], $s['data'], null);
        }
        $this->put(self::HEAD, '', 'first', null);
        $this->audit->add(['action' => 'Import', 'route' => '/uat_data', 'record' => 'Revision 1', 'user_code' => 'SERVER', 'detail' => count($set).' UAT records filled']);
    }

    private function put(string $collection, string $part, string $data, ?object $user): void
    {
        $sealed = $this->vault->seal($this->purpose($collection, $part), $data);
        $now = HrisTime::now();
        $n = $this->table()->where('collection', $collection)->where('part', $part)
            ->update(['payload_encrypted' => $sealed, 'version' => DB::raw('version + 1'), 'updated_at' => $now, 'updated_by' => $user?->id]);
        if ($n === 0) {
            $this->table()->insert(['collection' => $collection, 'part' => $part, 'payload_encrypted' => $sealed, 'created_at' => $now, 'created_by' => $user?->id]);
        }
    }

    private function head(bool $lock): ?object
    {
        $q = $this->table()->where('collection', self::HEAD)->where('part', '');

        return ($lock ? $q->lockForUpdate() : $q)->first();
    }

    private function open(object $row): string
    {
        return (string) $this->vault->open($this->purpose($row->collection, $row->part), $row->payload_encrypted);
    }

    private function purpose(string $collection, string $part): string
    {
        return SalaryVault::purpose('uat_records.payload', $collection.'|'.$part);
    }

    private function table()
    {
        return DB::connection('hris')->table('uat_records');
    }
}
