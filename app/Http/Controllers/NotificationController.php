<?php

namespace App\Http\Controllers;

use App\Enums\NotificationType;
use App\Enums\Platform;
use App\Models\PersonalAccessTokenDetailModel;
use App\Models\NotificationModel;
use App\Models\NotificationRecipientModel;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class NotificationController extends BaseController
{
	/**
	 * POST /notification/device {fcm_token, platform?} — saves the FCM token of the device for the current login. Called by the app
	 * after login and on every FCM token refresh (it replaces the login's previous one). An fcm_token saved for an older login
	 * moves to this one (the same phone logged in again, maybe as another employee).
	 */
	public function save_device(Request $request)
	{
		$validator = Validator::make($request->all(), [
			"fcm_token" => "required|string|max:255",
			"platform" => ["nullable", Rule::enum(Platform::class)],
		]);
		if ($validator->fails()) {
			return $this->jsonFalse(["message" => __('domain.save_device_validation_failed_10d1f6'), "data" => $validator->errors()->getMessages()]);
		}

		$access_token_id = $this->access_token_id($request);
		PersonalAccessTokenDetailModel::where('fcm_token', $request->fcm_token)
			->where('personal_access_token_id', '<>', $access_token_id)->delete();
		PersonalAccessTokenDetailModel::updateOrCreate(['personal_access_token_id' => $access_token_id], [
			'fcm_token' => $request->fcm_token,
			'platform' => $request->platform,
			'last_seen_at' => Carbon::now(),
		]);

		return $this->jsonTrue(__('domain.device_saved_successfully_f6e401'));
	}

	/** DELETE /notification/device — the device of the current login stops getting push notifications. Called by the app on logout. */
	public function delete_device(Request $request)
	{
		PersonalAccessTokenDetailModel::where('personal_access_token_id', $this->access_token_id($request))->delete();

		return $this->jsonTrue(__('domain.device_deleted_successfully_65c410'));
	}

	/** personal_access_token.id of the request's bearer token (the part before "|"). */
	private function access_token_id(Request $request): int
	{
		return (int)explode('|', (string)$request->bearerToken())[0];
	}

	/**
	 * POST /notification/send {type, title, subtitle, description?, image_url?, redirect_route?, redirect_params?, targets[]}
	 * — notifies the employees matching targets, sent by the logged in user. Each target is {type: code or [codes]} with the
	 * types of App\Enums\NotificationTargetType, e.g. {"department": "A", "lokasi": "B", "negara": ["A", "C"]}: the types must
	 * all match, one code of a type is enough, any target matching is enough, {} is every active employee.
	 */
	public function send(Request $request, NotificationService $notifications)
	{
		$validator = Validator::make($request->all(), [
			"type" => ["required", Rule::enum(NotificationType::class)],
			"title" => "required|string|max:100",
			"subtitle" => "required|string|max:255",
			"description" => "nullable|string|max:65535",
			"image_url" => "nullable|url|starts_with:https://|max:500",
			"redirect_route" => "nullable|string|max:255",
			"redirect_params" => "nullable|array",
			"payload" => "nullable|array",
			"payload.type" => "required_with:payload|string|max:50",
			"payload.id" => ["nullable", "required_unless:payload.type," . NotificationService::GENERAL, function ($attribute, $value, $fail) {
				if (!is_string($value) && !is_int($value) || strlen((string)$value) > 50) $fail(__('request_messages.value_must_be_a_string_or_a_number_of_at_most_50_characters_d25bf7', ['arg1' => ($attribute)]));
			}],
			"targets" => "required|array|min:1|max:100",
		]);
		$errors = array_merge(
			$validator->errors()->getMessages(),
			is_array($request->targets) ? $notifications->target_errors($request->targets) : []
		);
		if ($errors) {
			return $this->jsonFalse(["message" => __('domain.send_notification_validation_failed_f49d50'), "data" => $errors]);
		}

		$user_nik = (string)$this->getNik($request->bearerToken());
		$result = $notifications->send(
			$request->only(['type', 'title', 'subtitle', 'description', 'image_url', 'redirect_route', 'redirect_params', 'payload']),
			$request->targets,
			$user_nik
		);
		if ($result === null) return $this->jsonFalse(__('domain.failed_to_save_the_notification_837c56'), 500);
		if ($result['id'] === null) return $this->jsonFalse(__('domain.no_active_employee_matches_the_targets_430158'));

		return $this->jsonTrue([
			"data" => $result,
			"message" => __('domain.notification_sent_successfully_718a77'),
		]);
	}

	/** GET /notification?page=&limit=&unread_only=&context= — the user's inbox, newest first. context is a comma separated list, e.g. cuti,dinas. */
	public function inbox(Request $request)
	{
		$page = max(1, (int)$request->query('page', 1));
		$limit = min(100, max(1, (int)$request->query('limit', 10)));
		$contexts = is_string($request->query('context'))
			? array_values(array_filter(array_map(fn($context) => strtolower(trim($context)), explode(',', $request->query('context'))), fn($context) => $context !== ''))
			: [];

		$query = NotificationRecipientModel::with('notification.sender')
			->where('nik', (string)$this->getNik($request->bearerToken()))
			->orderByDesc('id');
		if ($request->boolean('unread_only')) $query->whereNull('read_at');
		if ($contexts) $query->whereHas('notification', fn($notification) => $notification->whereIn('context', $contexts));
		$paginate = $query->paginate($limit, ['*'], 'page', $page)->withQueryString();

		return $this->jsonTrue([
			"data" => $paginate->getCollection()->map(fn($recipient) => $this->inbox_row($recipient))->toArray(),
			"next_page_url" => $paginate->nextPageUrl(),
			"total_data" => $paginate->total(),
			"message" => __('domain.get_notification_successfully_4f95f0'),
		]);
	}

	/** GET /notification/unread_count — for the badge. */
	public function unread_count(Request $request)
	{
		$count = NotificationRecipientModel::where('nik', (string)$this->getNik($request->bearerToken()))->whereNull('read_at')->count();

		return $this->jsonTrue([
			"data" => ["unread_count" => $count],
			"message" => __('domain.get_unread_count_successfully_88e392'),
		]);
	}

	/** PATCH /notification/{id}/read — id is the notification id (notification_id in the push data). */
	public function read(Request $request, $id)
	{
		$recipient = $this->own_recipient($request, $id);
		if (!$recipient) return $this->jsonFalse(__('domain.notification_value_not_found_b9c989', ['arg1' => ($id)]), 404);

		if (!$recipient->read_at) $recipient->update(['read_at' => Carbon::now()]);

		return $this->jsonTrue(__('domain.notification_marked_as_read_0ad6c4'));
	}

	/** PATCH /notification/read_all */
	public function read_all(Request $request)
	{
		$count = NotificationRecipientModel::where('nik', (string)$this->getNik($request->bearerToken()))
			->whereNull('read_at')->update(['read_at' => Carbon::now()]);

		return $this->jsonTrue([
			"data" => ["updated" => $count],
			"message" => __('domain.all_notifications_marked_as_read_83f032'),
		]);
	}

	/** DELETE /notification/{id} — removes the notification from the user's own inbox (soft delete), others keep it. */
	public function delete_notification(Request $request, $id)
	{
		$recipient = $this->own_recipient($request, $id);
		if (!$recipient) return $this->jsonFalse(__('domain.notification_value_not_found_b9c989', ['arg1' => ($id)]), 404);

		$recipient->delete();

		return $this->jsonTrue(__('domain.notification_deleted_successfully_523ebb'));
	}

	/** The user's (not deleted) inbox row of notification [id]. */
	private function own_recipient(Request $request, $id): ?NotificationRecipientModel
	{
		return NotificationRecipientModel::where('id_notification', $id)
			->where('nik', (string)$this->getNik($request->bearerToken()))
			->first();
	}

	private function inbox_row(NotificationRecipientModel $recipient): array
	{
		/** @var NotificationModel $notification */
		$notification = $recipient->notification;

		return [
			"id" => (string)$notification->id,
			"type" => $notification->type->value,
			"payload" => [
				"type" => (string)($notification->context ?: NotificationService::GENERAL),
				"id" => $this->null_if_empty($notification->context_id),
			],
			"title" => (string)$notification->title,
			"subtitle" => (string)$notification->subtitle,
			"description" => $this->null_if_empty($notification->description),
			"image_url" => $this->null_if_empty($notification->image_url),
			"redirect_route" => $this->null_if_empty($notification->redirect_route),
			"redirect_params" => $notification->redirect_params,
			"sender_nik" => (string)$notification->created_by,
			"sender_name" => (string)($notification->sender->nama ?? ""),
			"is_read" => $recipient->read_at !== null,
			"read_at" => $recipient->read_at?->toDateTimeString(),
			"created_at" => (string)$notification->created_at,
		];
	}
}
