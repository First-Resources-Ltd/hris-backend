<?php

namespace App\Http\Controllers;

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
}
