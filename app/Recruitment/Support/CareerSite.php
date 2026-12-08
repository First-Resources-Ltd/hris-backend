<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tells the career site (web-career) that its vacancy list changed, so a new or closed vacancy shows at once instead of after
 * its 5-minute cache (UAT 56, 2026-11-30: a posted PTK was missing from the portal because the first visitor after the cache
 * ran out still saw the old list). POST {CAREER_REVALIDATE_URL} with the header x-revalidate-secret. Once per request, after
 * the response is sent; a failure is only logged (the cache still runs out by itself). Empty URL or secret: nothing is sent.
 */
class CareerSite
{
	private static bool $queued = false;

	public static function refresh(): void
	{
		$url = (string) config('recruitment.career_revalidate_url');
		$secret = (string) config('recruitment.career_revalidate_secret');
		if ($url === '' || $secret === '' || self::$queued) return;
		self::$queued = true;

		register_shutdown_function(function () use ($url, $secret) {
			self::$queued = false;
			try {
				Http::timeout(5)->withHeaders(['x-revalidate-secret' => $secret])->acceptJson()->post($url, []);
			} catch (\Throwable $e) {
				Log::warning('Career site revalidate failed: ' . $e->getMessage());
			}
		});
	}
}
