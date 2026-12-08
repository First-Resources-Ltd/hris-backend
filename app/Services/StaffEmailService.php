<?php

namespace App\Services;

use App\Mail\ESSEmail;
use App\Models\BiodataModel;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails employees by NIK with the ESS template (mst_biodata.email_kantor, else email_pribadi). Never throws: a failed email must
 * not break the request that triggered it. Someone without a valid address is skipped and logged.
 */
class StaffEmailService
{
	/**
	 * Returns false only when every delivery failed. An empty recipient list, or everyone skipped, is true.
	 *
	 * @param array<int, string>    $niks
	 * @param array<string, string> $details label => value rows under the text, empty values are left out
	 * @param array<string, mixed>  $log     extra fields for the log lines, e.g. the request id
	 * @param array<string, string> $extra   optional template fields: 'description' (Date | Description table) and 'outro' (text after it)
	 * @param ?string               $locale  'id' or 'en' for the fixed text and button labels around the message; null or unsupported means 'id'
	 */
	public function send(array $niks, string $subject, string $text, array $details = [], array $log = [], array $extra = [], ?string $locale = null): bool
	{
		try {
			$locale = ESSEmail::normalize_locale($locale);
			$details = array_filter($details, fn($value) => $value !== null && $value !== '');
			$actions = array_filter([
				__('email.open_ess_mobile', [], $locale) => config('ess.mobile_url'),
			]);
			$extra = array_intersect_key($extra, ['description' => 1, 'outro' => 1]);
			$attempted = 0;
			$failed = 0;
			foreach (BiodataModel::whereIn('nik', array_values(array_unique($niks)))->get(['nik', 'nama', 'email_kantor', 'email_pribadi']) as $person) {
				$address = trim((string)($person->email_kantor ?: $person->email_pribadi));
				if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
					Log::warning('Email skipped, no valid email in mst_biodata', $log + ['nik' => $person->nik, 'subject' => $subject]);
					continue;
				}
				$attempted++;
				try {
					Mail::to($address)->send(new ESSEmail($text, $subject, $person->nama, $details, ...$extra, actions: $actions, language: $locale));
				} catch (Throwable $e) {
					$failed++;
					Log::error("Email not sent: {$e->getMessage()}", $log + ['nik' => $person->nik, 'subject' => $subject]);
				}
			}
			return $attempted === 0 || $failed < $attempted;
		} catch (Throwable $e) {
			Log::error("Email not sent: {$e->getMessage()}", $log + ['subject' => $subject]);
			return false;
		}
	}
}
