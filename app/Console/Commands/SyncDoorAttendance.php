<?php

namespace App\Console\Commands;

use App\Services\DoorAttendanceService;
use App\Services\DoorScanClient;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncDoorAttendance extends Command
{
	/** Unix time the last fully successful run started at; also what the stale-sync check will read. */
	public const SYNCED_AT_KEY = 'ess.door.synced_at';

	protected $signature = 'door:sync {--dry-run : Show what would be written without writing}';
	protected $description = 'Reads recent door scans from ZKBioSecurity and applies them to trn_activity';

	public function handle(DoorScanClient $client, DoorAttendanceService $service): int
	{
		$dry_run = (bool)$this->option('dry-run');

		if (!$dry_run && !config('ess.door.enabled')) {
			$this->warn('Door sync is off (ESS_DOOR_SYNC_ENABLED). Use --dry-run to try it without writing.');
			return self::SUCCESS;
		}
		if (!config('ess.door.token')) {
			$this->error('ZK_TOKEN is not set.');
			return self::FAILURE;
		}

		try {
			// Taken before reading, so a scan arriving during the read is covered by the next run's overlap.
			$started = Carbon::now();
			$mark = Cache::get(self::SYNCED_AT_KEY);
			// Checked before reading, so it is reported even when this run then fails; once per stale period, not every minute.
			if (isset($mark) && !$dry_run && $started->timestamp - $mark > config('ess.door.stale_minutes') * 60
				&& Cache::add('ess.door.stale_logged', true, config('ess.door.stale_minutes') * 60)) {
				Log::error('Door sync is stale: no fully successful run since ' . Carbon::createFromTimestamp($mark)->toDateTimeString());
			}
			$since = (isset($mark) ? Carbon::createFromTimestamp($mark) : $started->copy())->subMinutes(config('ess.door.lookback_minutes'));
			// Never apply a scan from an earlier day: a corrected day must not be overwritten.
			$since = $since->max(Carbon::today());

			$scans = $client->scansSince($since);

			$failed = 0;
			foreach ($scans as $scan) {
				// One bad scan (for example a database constraint error) must not block the scans after it.
				try {
					$result = $service->applyScan($scan['nik'], $scan['at'], $scan['direction'], $dry_run);
				} catch (Throwable $e) {
					$failed++;
					Log::error('Door scan failed', ['nik' => $scan['nik'], 'at' => $scan['at']->toDateTimeString(), 'message' => $e->getMessage()]);
					continue;
				}
				if ($dry_run) {
					$this->line("{$scan['at']->format('H:i:s')} {$scan['nik']} {$scan['direction']} @ {$scan['device']} -> $result");
				}
			}
			$this->info(($dry_run ? '[dry-run] ' : '') . $scans->count() . ' scans checked, ' . $failed . ' failed');
			// A failed scan keeps the mark where it was, so the next run reads that window again (applying is idempotent).
			if ($failed > 0) {
				return self::FAILURE;
			}
			if (!$dry_run) {
				Cache::forever(self::SYNCED_AT_KEY, $started->timestamp);
			}
		} catch (Throwable $e) {
			// The next minute's run re-reads the same window, so a failed run is only logged.
			Log::error('Door sync failed', ['message' => $e->getMessage()]);
			$this->error('Door sync failed: ' . $e->getMessage());
			return self::FAILURE;
		}

		return self::SUCCESS;
	}
}
