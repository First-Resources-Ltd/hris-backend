<?php

namespace App\Console\Commands;

use App\Services\Hris\UatStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fills the empty UAT data from the standard input, so no file with opened data is made. Each line is one record:
 * {"collection": "...", "part": "...", "data": "<JSON text>"}. The last line is {"end": <number of records>}.
 */
class HrisUatImport extends Command
{
    protected $signature = 'hris:uat-import';

    protected $description = 'Fills the empty UAT data (only on this computer). Never replaces data and never shows it';

    public function handle(UatStore $store): int
    {
        if (config('hris.local_only') !== true || ! in_array(DB::connection('hris')->getConfig('host'), ['127.0.0.1', 'localhost'], true)) {
            $this->error('This only works on this computer.');

            return self::FAILURE;
        }
        $set = [];
        $end = null;
        while (($line = fgets(STDIN)) !== false) {
            $r = json_decode($line, true, 8);
            if (isset($r['end'])) {
                $end = $r['end'];
                break;
            }
            if (! is_array($r) || ! is_string($r['collection'] ?? null) || ! is_string($r['part'] ?? null) || ! json_validate($r['data'] ?? '')) {
                $this->error('A line is not correct. Nothing was saved.');

                return self::FAILURE;
            }
            $set[] = ['collection' => $r['collection'], 'part' => $r['part'], 'data' => $r['data']];
        }
        if (! $set || $end !== count($set)) {
            $this->error('The data is not complete. Nothing was saved.');

            return self::FAILURE;
        }
        try {
            DB::connection('hris')->transaction(fn () => $store->fill($set));
        } catch (\Throwable $e) {
            $this->error($e instanceof \DomainException ? $e->getMessage() : 'Nothing was saved ('.$e::class.').');

            return self::FAILURE;
        }
        // everything must open again exactly as it was
        $ids = array_column($store->state()['records'], 'id');
        $saved = array_column($store->read($ids), 'data');
        $this->info(count($set).' records saved; read back '.($saved === array_column($set, 'data') ? 'exactly the same.' : 'with DIFFERENCES.'));

        return $saved === array_column($set, 'data') ? self::SUCCESS : self::FAILURE;
    }
}
