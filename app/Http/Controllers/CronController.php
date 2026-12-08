<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Artisan;
use App\Services\DinasNotificationService;
use Illuminate\Http\Request;

/**
 * HTTP triggers for the scheduled jobs, so the server cron can call them with curl instead of `php artisan`.
 * No employee token: the header X-Cron-Secret must equal CRON_SECRET (config services.cron.secret), else 404 like an
 * unknown route. An empty CRON_SECRET turns every /cron route off.
 */
class CronController extends BaseController
{
    ## Same job as `php artisan dinas:remind-unbooked {days}` (routes/console.php); one reminder per trip per day, so a repeat call is harmless
    public function dinas_remind_unbooked(Request $request): mixed
    {
        $this->checkCronSecret($request);

        $input = $request->all();
        $days = $input['days'] ?? 3;
        if (!is_scalar($days) || !preg_match('/^\d{1,3}$/', (string)$days)) {
            return $this->jsonFalse('Days is invalid!');
        }

        $sent = app(DinasNotificationService::class)->remind_unbooked((int)$days);

        $res['message'] = $sent . ' reminders sent';
        $res['sent'] = $sent;
        return $this->jsonTrue($res);
    }

    private function checkCronSecret(Request $request): void
    {
        $secret = (string)config('services.cron.secret');
        if ($secret === '' || !hash_equals($secret, (string)$request->header('X-Cron-Secret'))) {
            $this->jsonFalse('Not found', 404);
        }
    }

    // copied from api-employee-self-service
    	/**
    	 * POST /cron/door_sync — same job as `php artisan door:sync` (app/Console/Commands/SyncDoorAttendance.php). Body
    	 * dry_run=1 maps to --dry-run (shows what would be written, writes nothing). The command's own switch still applies:
    	 * with ESS_DOOR_SYNC_ENABLED off it writes nothing and says so in the message.
    	 * The lock keeps two runs from overlapping (the scheduler's withoutOverlapping() only covers scheduler runs); 409 when busy.
    	 */
    	public function door_sync(Request $request): mixed
    	{
    		$this->checkCronSecret($request);
    		// The CLI run has no time limit, but a web request stops at max_execution_time (30s by default), mid-sync.
    		set_time_limit(0);

    		$input = $request->all();
    		$dry_run = filter_var($input['dry_run'] ?? false, FILTER_VALIDATE_BOOLEAN);

    		$lock = Cache::lock('ess.door.sync_http', 300);
    		if (!$lock->get()) {
    			return response()->json(['success' => false, 'message' => 'Door sync is already running'], 409);
    		}

    		try {
    			$code = Artisan::call('door:sync', $dry_run ? ['--dry-run' => true] : []);
    			$message = trim(Artisan::output());
    		} finally {
    			$lock->release();
    		}

    		return response()->json(['success' => $code === 0, 'message' => $message], $code === 0 ? 200 : 500);
    	}

    	/**
    	 * POST /cron/approval_reminder — same job as `php artisan reminders:pending-approvals`. Body dry_run=1 maps to --dry-run.
    	 * The lock keeps two runs from overlapping; 409 when busy. Running it again the same day only retries the approvers that failed.
    	 */
    	public function approval_reminder(Request $request): mixed
    	{
    		$this->checkCronSecret($request);
    		set_time_limit(0);

    		$input = $request->all();
    		$dry_run = filter_var($input['dry_run'] ?? false, FILTER_VALIDATE_BOOLEAN);

    		$lock = Cache::lock('ess.approval_reminder.http', 600);
    		if (!$lock->get()) {
    			return response()->json(['success' => false, 'message' => 'Approval reminder is already running'], 409);
    		}

    		try {
    			$code = Artisan::call('reminders:pending-approvals', $dry_run ? ['--dry-run' => true] : []);
    			$message = trim(Artisan::output());
    		} finally {
    			$lock->release();
    		}

    		return response()->json(['success' => $code === 0, 'message' => $message], $code === 0 ? 200 : 500);
    	}
}
