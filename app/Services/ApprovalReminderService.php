<?php

namespace App\Services;

use App\Models\NotificationModel;
use App\Models\NotificationRecipientModel;
use App\Models\TrnUserLanguageModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The daily reminder: one push per approver with requests waiting, in the approver's own language
 * (docs/superpowers/specs/2026-11-10-pending-approval-reminder-design.md).
 *
 * - Who and how many: PendingApprovalService::counts().
 * - Language: trn_user_language (UserLanguageService fills it), Indonesian when the approver has no row.
 * - Once a day: a cache key per approver and date is set after a successful send, so a second run the same day only
 *   resends the ones that failed.
 * - One inbox row per approver: the previous reminders are marked as read after the new one is saved.
 * - One approver failing never stops the rest.
 */
class ApprovalReminderService
{
	const CONTEXT = 'approval_reminder';

	// The app screen opened on tap: the approval inbox.
	const REDIRECT_ROUTE = '/approval';

	const FALLBACK_LOCALE = 'id';

	// Longer than a day, so the key of today is still there for any rerun until midnight.
	const GUARD_SECONDS = 129600;

	public function __construct(private PendingApprovalService $pending, private NotificationService $notifications, private StaffEmailService $emails)
	{
	}

	public static function guard_key(string $nik, string $date): string
	{
		return "ess.approval_reminder.$date.$nik";
	}

	/**
	 * @param bool $dry_run count only: nothing is sent, nothing is remembered
	 * @param array<int, string> $only_niks when not empty, only these approvers (a NIK with nothing waiting is simply not in the result)
	 * @return array{approvers: int, sent: int, already_sent: int, failed: int}
	 */
	public function run(bool $dry_run = false, array $only_niks = []): array
	{
		$date = Carbon::now()->toDateString();
		$counts = $this->pending->counts();
		if ($only_niks) {
			$counts = array_filter($counts, fn($count, $key) => in_array((string)$key, $only_niks, true), ARRAY_FILTER_USE_BOTH);
		}
		$result = ['approvers' => count($counts), 'sent' => 0, 'already_sent' => 0, 'failed' => 0];
		if ($dry_run || !$counts) return $result;

		// A language lookup that fails (table missing, database hiccup) must not stop the reminders: everyone gets Indonesian.
		try {
			$locales = $this->locales(array_map('strval', array_keys($counts)));
		} catch (Throwable $e) {
			Log::warning("Approval reminder languages not read, using '" . self::FALLBACK_LOCALE . "': {$e->getMessage()}");
			$locales = [];
		}

		foreach ($counts as $key => $count) {
			$nik = (string)$key;
			if (Cache::has(self::guard_key($nik, $date))) {
				$result['already_sent']++;
				continue;
			}

			try {
				$sent = $this->remind($nik, $count, $locales[$nik] ?? self::FALLBACK_LOCALE);
			} catch (Throwable $e) {
				Log::error("Approval reminder failed for $nik: {$e->getMessage()}");
				$sent = false;
			}

			if ($sent) {
				// The push is already out, so a cache failure here must not abort the rest of the run.
				try {
					Cache::put(self::guard_key($nik, $date), true, self::GUARD_SECONDS);
				} catch (Throwable $e) {
					Log::error("Approval reminder guard not saved for $nik, a rerun today would resend: {$e->getMessage()}");
				}
				$result['sent']++;
			} else {
				$result['failed']++;
			}
		}

		return $result;
	}

	/** The title and text for [count] waiting requests, in [locale] (id or en). */
	public function message(int $count, string $locale): array
	{
		$locale = in_array($locale, ['id', 'en'], true) ? $locale : self::FALLBACK_LOCALE;

		return [
			'title' => __('messages.approval_reminder.title', [], $locale),
			'subtitle' => $count === 1
				? __('messages.approval_reminder.subtitle_one', [], $locale)
				: __('messages.approval_reminder.subtitle_many', ['count' => $count], $locale),
		];
	}

	/**
	 * True when the reminder was saved to the approver's inbox. The sender must be a real employee (notification.created_by
	 * is a foreign key to mst_biodata), so the approver is their own sender, as in TransactionNotificationService::approvedByTicket.
	 */
	private function remind(string $nik, int $count, string $locale): bool
	{
		$message = $this->message($count, $locale);
		$sent = $this->notifications->send([
			'type' => 'push',
			...$message,
			'redirect_route' => self::REDIRECT_ROUTE,
			'payload' => ['type' => self::CONTEXT, 'id' => $nik],
		], [['nik' => [$nik]]], $nik);

		// null: not saved. id null / 0 recipients: the approver is not an active employee, so nobody got it.
		if ($sent === null || $sent['id'] === null) return false;

		$this->mark_previous_as_read($nik, $sent['id']);
		$this->email($nik, $message, $locale);

		return true;
	}

	/**
	 * The same text by email, in the same language. Its own switch; a failed or skipped email never makes the reminder a failure
	 * (StaffEmailService does not throw, and the catch is a second guard).
	 *
	 * @param array{title: string, subtitle: string} $message
	 */
	protected function email(string $nik, array $message, string $locale): void
	{
		if (!config('ess.approval_reminder.email_enabled')) return;

		try {
			$this->emails->send([$nik], $message['title'], $message['subtitle'], [], ['context' => self::CONTEXT], [], $locale);
		} catch (Throwable $e) {
			Log::error("Approval reminder email failed for $nik: {$e->getMessage()}");
		}
	}

	/**
	 * Of [niks], each one's saved language. A NIK without a row is missing from the result.
	 *
	 * @param array<int, string> $niks
	 * @return array<string, string> NIK => id or en
	 */
	protected function locales(array $niks): array
	{
		$locales = [];
		foreach (array_chunk($niks, 1000) as $chunk) {
			foreach (TrnUserLanguageModel::whereIn('nik', $chunk)->pluck('locale', 'nik') as $nik => $locale) {
				$locales[(string)$nik] = (string)$locale;
			}
		}

		return $locales;
	}

	/** Yesterday's reminders stay in the inbox but no longer count as unread; the new one is the only unread reminder. Never throws. */
	protected function mark_previous_as_read(string $nik, int $new_id): void
	{
		try {
			NotificationRecipientModel::where('nik', $nik)->whereNull('read_at')
				->whereIn('id_notification', NotificationModel::where('context', self::CONTEXT)->where('context_id', $nik)->where('id', '<', $new_id)->select('id'))
				->update(['read_at' => Carbon::now()]);
		} catch (Throwable $e) {
			Log::warning("Old approval reminders of $nik not marked as read: {$e->getMessage()}");
		}
	}
}
