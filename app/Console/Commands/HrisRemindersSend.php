<?php

namespace App\Console\Commands;

use App\Mail\HRISEmail;
use App\Services\Hris\AuditService;
use App\Services\Hris\HrisTime;
use App\Services\Hris\ModuleStore;
use App\Services\Hris\Reminders;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the reminders that came due to their reviewers (Reminder Setup › Reviewed by, the user, 05-12-2026): once per reminder
 * and reviewer, to the work email of the reviewer. Every morning by the scheduler.
 */
class HrisRemindersSend extends Command
{
    protected $signature = 'hris:reminders-send';

    protected $description = 'Emails the HR reminders that came due to the reviewers of the Reminder Setup';

    private const SENT = '_reminder_sent';

    public function handle(Reminders $reminders, ModuleStore $store, AuditService $audit): int
    {
        $sent = $noMail = $failed = 0;
        $all = DB::connection('hris')->table('employees')->select('employees.*');
        foreach ($reminders->list($all) as $r) {
            foreach ($r['reviewers'] as $who) {
                $key = sha1(implode('|', [$r['kind'], $r['employee_id'], $r['what'], $r['date'], $who->id]));
                if ($store->query(self::SENT)->where('record_key', $key)->exists()) {
                    continue;
                }
                if (! filter_var((string) $who->work_email, FILTER_VALIDATE_EMAIL)) {
                    $noMail++;

                    continue;
                }
                $when = $r['days_left'] < 0 ? 'was due '.(-$r['days_left']).' day(s) ago' : ($r['days_left'] === 0 ? 'is due today' : 'is due in '.$r['days_left'].' day(s)');
                try {
                    Mail::to($who->work_email)->send(new HRISEmail(
                        "Please review the {$r['kind']} of **{$r['full_name']}** ({$r['employee_no']}): it $when.".($r['note'] !== '' ? "\n\n".$r['note'] : ''),
                        'HR Reminder: '.$r['kind'].' of '.$r['full_name'], $who->full_name,
                        ['Employee' => $r['employee_no'].' - '.$r['full_name'], 'Job Title' => $r['job_title'], 'Organization' => $r['organization'], 'Reminder' => $r['kind'].' · '.$r['what'], 'Date' => $r['date']]));
                } catch (Throwable $e) {
                    $failed++;
                    $this->error('Not sent to '.$who->employee_no.': '.$e->getMessage());

                    continue;
                }
                DB::connection('hris')->transaction(function () use ($store, $key, $r, $who, $audit) {
                    DB::connection('hris')->table('module_records')->insertOrIgnore($store->columns(self::SENT, $key, ['kind' => $r['kind'], 'date' => $r['date'], 'reviewer' => $who->employee_no])
                        + ['collection' => self::SENT, 'record_key' => $key, 'employee_id' => $r['employee_id'], 'record_date' => $r['date'], 'status' => 'Active', 'created_at' => HrisTime::now()]);
                    $audit->add(['action' => 'Send', 'route' => '/hr_reminders', 'record' => $r['employee_no'], 'user_code' => 'system',
                        'detail' => $r['kind'].' '.$r['date'].' sent to the reviewer '.$who->employee_no], null);
                });
                $sent++;
            }
        }
        $this->info("$sent reminder(s) sent, $noMail reviewer(s) without a work email, $failed failed.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
