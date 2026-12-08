<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\Request;

/**
 * POST /internal/notification — api-portal-recruitment sends MSS notifications through here (the screening approvals of the PTK
 * users). No employee token: the header X-Internal-Key must equal INTERNAL_API_KEY, else 404 like an unknown route. Always to
 * the listed NIKs only: an empty list is refused, because an empty target means every employee in NotificationService. Plain JSON.
 */
class InternalNotificationController extends BaseController
{
	/**
	 * payload.type values that are always a push (the screening approvals of the PTK users). Not emailed here: api-portal-recruitment
	 * emails the users itself, with the CV, once the recruitment manager approved it (UAT 2026-11-30: one email, not two).
	 */
	private const PUSH_TYPES = ['screening_review'];

	public function __construct(protected NotificationService $notifications)
	{
	}

	public function store(Request $request): mixed
	{
		$key = (string) config('services.portal_recruitment.internal_key');
		if ($key === '' || !hash_equals($key, (string) $request->header('X-Internal-Key'))) abort(404);

		$validator = validator($request->all(), [
			'niks' => ['required', 'array', 'min:1', 'max:50'],
			'niks.*' => ['required', 'string', 'max:20'],
			'title' => ['required', 'string', 'max:100'],
			'subtitle' => ['required', 'string', 'max:255'],
			'type' => ['nullable', 'in:push,in_app'],
			'payload' => ['nullable', 'array'],
			'payload.type' => ['nullable', 'string', 'max:50'],
			'payload.id' => ['nullable', 'string', 'max:50'],
			'created_by' => ['nullable', 'string', 'max:20'],
		]);
		if ($validator->fails()) {
			return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'data' => $validator->errors()->getMessages()], 400);
		}

		$data = $validator->validated();
		$niks = array_values(array_unique(array_filter(array_map('trim', $data['niks']))));
		if (!$niks) return response()->json(['success' => false, 'message' => 'niks must not be empty.'], 400);

		// These payload types are always a push (so the inbox row also rings the phone), whatever type was asked.
		$push = in_array($data['payload']['type'] ?? null, self::PUSH_TYPES, true);
		$result = $this->notifications->send([
			'type' => $push ? 'push' : ($data['type'] ?? 'push'),
			'title' => $data['title'],
			'subtitle' => $data['subtitle'],
			'payload' => $data['payload'] ?? null,
		], [['nik' => $niks]], (string) ($data['created_by'] ?? '') ?: 'system');

		return response()->json(['success' => $result !== null, 'data' => $result], $result !== null ? 200 : 500);
	}
}
