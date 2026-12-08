<?php

namespace App\Recruitment\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the queued emails right after the answer (spec 2026-10-26-email-queue-design.md). BaseController::exit() ends every answer
 * with PHP exit(), so Laravel's terminate() / afterResponse() never run; a shutdown function does. It hands the answer to the client
 * first (LiteSpeed: litespeed_finish_request; PHP-FPM: fastcgi_finish_request; neither: the client waits, as before), then works
 * through the queue. What it cannot finish (a retry waiting its minute, a process killed mid-send) is left to the scheduler's
 * queue:work, run every minute by the host's cron through POST /cron/run (Console\Kernel::schedule).
 */
class AfterResponse
{
	private static bool $registered = false;

	/** Call after a job was dispatched in this request. Once per request; nothing on the sync connection (the job already ran). */
	public static function workQueue(): void
	{
		if (self::$registered || config('queue.default') === 'sync') return;
		self::$registered = true;

		register_shutdown_function(function () {
			ignore_user_abort(true);
			// a shutdown function still counts against max_execution_time
			@set_time_limit(60);
			self::finishResponse();

			try {
				Artisan::call('queue:work', ['connection' => config('queue.default'), '--stop-when-empty' => true, '--max-time' => 30, '--tries' => 3]);
			} catch (Throwable $e) {
				Log::warning("Queue run after the answer failed: {$e->getMessage()}");
			}
		});
	}

	private static function finishResponse(): void
	{
		if (!function_exists('litespeed_finish_request') && !function_exists('fastcgi_finish_request')) return;

		while (ob_get_level() > 0) ob_end_flush();
		flush();
		function_exists('litespeed_finish_request') ? litespeed_finish_request() : fastcgi_finish_request();
	}
}
