<?php

// Keep in sync with api-employee-self-service/app/Services/PushNotificationService.php

namespace App\Services;

use App\Enums\PushStatus;
use App\Models\PersonalAccessTokenDetailModel;
use App\Models\PersonalAccessTokenModel;
use App\Notifications\GeneralPushNotification;
use Carbon\Carbon;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Messaging\SendReport;
use NotificationChannels\Fcm\FcmChannel;
use Throwable;

/**
 * Sends a push to the phones of employees through FCM. Low level: it saves no history, so code that notifies someone
 * calls App\Services\NotificationService, which uses this for type push.
 */
class PushNotificationService
{
	/**
	 * Sends to every saved device of [niks]. Never throws: a failure is logged and comes back as PushStatus::Failed.
	 * Tokens FCM no longer knows (app uninstalled, token expired) are deleted.
	 *
	 * @param array $data handed to the app on tap; values that are not strings are sent as JSON
	 * @return array<string, PushStatus> by nik
	 */
	public function sendToNiks(array $niks, string $title, string $body, ?string $image = null, array $data = []): array
	{
		$niks = array_values(array_unique(array_filter(array_map('strval', $niks), fn($nik) => $nik !== '')));
		$status = array_fill_keys($niks, PushStatus::NoDevice);

		$details = (new PersonalAccessTokenDetailModel)->getTable();
		$logins = (new PersonalAccessTokenModel)->getTable();
		// fcm_token => nik, devices of logins that have not expired
		$nik_by_token = PersonalAccessTokenDetailModel::join($logins, "$logins.id", '=', "$details.personal_access_token_id")
			->whereIn("$logins.nik", $niks)
			->where(fn($q) => $q->whereNull("$logins.expires_at")->orWhere("$logins.expires_at", '>', Carbon::now()))
			->pluck("$logins.nik", "$details.fcm_token")->all();
		if (!$nik_by_token) return $status;

		foreach ($nik_by_token as $nik) $status[(string)$nik] = PushStatus::Failed;

		try {
			$reports = app(FcmChannel::class)->send(
				(new AnonymousNotifiable)->route('fcm', array_map('strval', array_keys($nik_by_token))),
				new GeneralPushNotification($title, $body, $image, $data)
			) ?? [];
		} catch (Throwable $e) {
			Log::error('Push notification failed: ' . $e->getMessage(), ['niks' => $niks]);
			return $status;
		}

		$dead = [];
		foreach ($reports as $report) {
			foreach ($report->successes()->getItems() as $item) {
				$status[(string)$nik_by_token[$item->target()->value()]] = PushStatus::Sent;
			}
			$dead = array_merge($dead, $report->unknownTokens(), $report->invalidTokens());
			$report->failures()->map(fn(SendReport $item) => Log::warning('Push notification not delivered: ' . $item->error()?->getMessage(), [
				'nik' => $nik_by_token[$item->target()->value()] ?? null,
			]));
		}
		if ($dead) PersonalAccessTokenDetailModel::whereIn('fcm_token', $dead)->delete();

		return $status;
	}
}
