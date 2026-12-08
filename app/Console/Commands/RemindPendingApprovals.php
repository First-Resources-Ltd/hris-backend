<?php

namespace App\Console\Commands;

use App\Services\ApprovalReminderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RemindPendingApprovals extends Command
{
	protected $signature = 'reminders:pending-approvals {--dry-run : Count the approvers without sending anything} {--nik=* : Only this approver (repeat the option for several)}';
	protected $description = 'Sends each approver with requests waiting one push reminder (scheduled daily at 01:00)';

	public function handle(ApprovalReminderService $reminders): int
	{
		$dry_run = (bool)$this->option('dry-run');
		/** @var array<int, string> $niks */
		$niks = array_values(array_filter(array_map('trim', array_map('strval', (array)$this->option('nik'))), fn(string $nik) => $nik !== ''));

		if (!$dry_run && !config('ess.approval_reminder.enabled')) {
			$this->warn('Approval reminder is off (ESS_APPROVAL_REMINDER_ENABLED). Use --dry-run to count without sending.');
			return self::SUCCESS;
		}

		try {
			$result = $reminders->run($dry_run, $niks);
		} catch (Throwable $e) {
			Log::error('Approval reminder run failed: ' . $e->getMessage());
			$this->error('Approval reminder run failed: ' . $e->getMessage());
			return self::FAILURE;
		}

		$this->info(($dry_run ? '[dry run] ' : '') . "approvers {$result['approvers']}, sent {$result['sent']}, already sent today {$result['already_sent']}, failed {$result['failed']}");

		if ($niks && $result['approvers'] === 0) {
			$this->warn('Nobody to remind: ' . implode(', ', $niks) . ' has no request waiting for their approval (or is resigned).');
		}

		// A failure is exit 1 so the server cron notices; running again the same day only retries the failed ones.
		return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
	}
}
