<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads door scans from ZKBioSecurity. Read only: it never writes to the door system, and it does not touch
 * trn_attendance, that is for the code that calls it.
 */
class DoorScanClient
{
	private const PAGE_SIZE = 500;
	private const DEVICE_CACHE_KEY = 'ess.door.devices';
	private const DEVICE_CACHE_SECONDS = 3600;
	private const VERIFIED_EVENT = 'Normal Verify Open';

	/**
	 * Scans of known people at doors that count, from [since] until now, oldest first. Throws when the door API fails,
	 * so the caller can log it and try again on the next run.
	 *
	 * @return Collection<int, array{nik: string, at: Carbon, direction: string, device: string}>
	 */
	public function scansSince(Carbon $since): Collection
	{
		$directions = $this->directionBySn();
		$scans = [];

		foreach ($this->transactionsSince($since) as $row) {
			$nik = trim((string)($row['pin'] ?? ''));
			$direction = $directions[$row['devSn'] ?? ''] ?? null;
			// Exit button presses have no pin; failed verifications are not "Normal Verify Open".
			if ($nik === '' || $direction === null || ($row['eventName'] ?? '') !== self::VERIFIED_EVENT) {
				continue;
			}
			$scans[] = [
				'nik' => $nik,
				// ZKBioSecurity sends local time without a zone, so it is read as the app timezone (Asia/Jakarta).
				'at' => Carbon::createFromFormat('Y-m-d H:i:s', $row['eventTime'], config('app.timezone')),
				'direction' => $direction,
				'device' => $row['devName'] ?? $row['devSn'],
			];
		}

		return collect($scans)->sortBy('at')->values();
	}

	/**
	 * devSn => 'in'|'out', taken from the device name. A name that matches both patterns or neither is left out.
	 * Cached, devices change rarely.
	 *
	 * @return array<string, string>
	 */
	public function directionBySn(): array
	{
		return Cache::remember(self::DEVICE_CACHE_KEY, self::DEVICE_CACHE_SECONDS, function () {
			$in_pattern = config('ess.door.in_pattern');
			$out_pattern = config('ess.door.out_pattern');
			$directions = [];

			foreach ($this->get('/api/device/accList', ['pageNo' => 1, 'pageSize' => 500]) as $device) {
				$is_in = preg_match($in_pattern, $device['name']) === 1;
				$is_out = preg_match($out_pattern, $device['name']) === 1;
				if ($is_in && $is_out) {
					Log::warning('Door device name matches both in and out, ignored', ['name' => $device['name']]);
				} elseif ($is_in || $is_out) {
					$directions[$device['sn']] = $is_in ? 'in' : 'out';
				}
			}

			return $directions;
		});
	}

	/** Every page of /api/transaction/list inside the window; the feed is newest first. */
	private function transactionsSince(Carbon $since): array
	{
		$rows = [];
		$page = 1;
		do {
			$batch = $this->get('/api/transaction/list', [
				'pageNo' => $page,
				'pageSize' => self::PAGE_SIZE,
				'startDate' => $since->format('Y-m-d H:i:s'),
				'endDate' => Carbon::now()->format('Y-m-d H:i:s'),
			]);
			array_push($rows, ...$batch);
			$page++;
		} while (count($batch) === self::PAGE_SIZE);

		return $rows;
	}

	/** GET against the door API; returns its "data" list. */
	private function get(string $path, array $query): array
	{
		$response = Http::baseUrl(config('ess.door.base_url'))
			->timeout(15)
			->get($path, $query + ['access_token' => config('ess.door.token')])
			->throw();

		if (($response->json('code') ?? null) !== 0) {
			throw new \RuntimeException("Door API $path failed: " . $response->json('message'));
		}

		return $response->json('data') ?? [];
	}
}
