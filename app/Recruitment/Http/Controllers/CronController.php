<?php

namespace App\Recruitment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * POST /cron/run: the host's cron curls it every minute (docs/cron-setup.md) and it runs the schedule (Console\Kernel::schedule,
 * today the email queue's leftovers). No HR login: the header X-Cron-Key must equal CRON_KEY; a missing or wrong key (or no key
 * configured) is a 404, as an unknown route. One run at a time (a lock); at most ~50 s of work.
 */
class CronController extends BaseController
{
	public function run(Request $request)
	{
		$key = (string) config('recruitment.cron_key');
		if ($key === '' || !hash_equals($key, (string) $request->header('X-Cron-Key'))) abort(404);

		ignore_user_abort(true);
		@set_time_limit(60);
		$lock = Cache::lock('cron-run', 70);
		if (!$lock->get()) return $this->jsonTrue(['data' => ['ran' => false], 'is_encrypt' => false]);

		try {
			// its own buffer: Artisan::output() would return the last nested call's output (e.g. queue:work), not schedule:run's
			$buffer = new BufferedOutput();
			Artisan::call('schedule:run', [], $buffer);
			$output = trim($buffer->fetch());
		} finally {
			$lock->release();
		}

		return $this->jsonTrue(['data' => ['ran' => true, 'output' => $output], 'is_encrypt' => false]);
	}
}
