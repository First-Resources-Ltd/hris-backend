<?php

namespace App\Http\Controllers;

use App\Mail\ESSEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class EmailController extends Controller
{
	/**
	 * Sends an ESSEmail built from the request: to (address or list), body, and optionally subject, name, details
	 * (label => value), action_url, action_text, attachments (list of paths under storage/app).
	 */
	public function sendEmail(Request $request)
	{
		$input = $request->validate([
			'to' => 'required',
			'to.*' => 'email',
			'body' => 'required|string',
			'subject' => 'nullable|string|max:255',
			'name' => 'nullable|string|max:255',
			'details' => 'nullable|array',
			'description' => 'nullable|string',
			'action_url' => 'nullable|url',
			'action_text' => 'nullable|string|max:100',
			'attachments' => 'nullable|array',
			'attachments.*' => ['string', 'not_regex:/\.\./'],
		]);

		$to = array_values(array_filter((array)$input['to']));
		foreach ($to as $address) {
			if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
				return response()->json(['status' => false, 'message' => __('domain.invalid_email_value_d6a9e8', ['arg1' => ($address)])], 422);
			}
		}

		Mail::to($to)->send(new ESSEmail(
			body: $input['body'],
			subjectLine: $input['subject'] ?? null,
			recipientName: $input['name'] ?? null,
			details: $input['details'] ?? [],
			actionUrl: $input['action_url'] ?? null,
			actionText: $input['action_text'] ?? null,
			attachmentFiles: array_map(fn($file) => storage_path('app/' . ltrim($file, '/\\')), $input['attachments'] ?? []),
			description: $input['description'] ?? null,
		));

		return response()->json(['status' => true, 'message' => __('domain.email_sent_a5e14a')]);
	}
}
