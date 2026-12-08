<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\TrnOnboardingModel;
use Illuminate\Support\Facades\DB;

/**
 * The generated number ("No SPK") of a PKWTT letter: config `recruitment.pkwtt_number_format` with {company} (the company's
 * initials), {year} and {seq} (4 digits, counted per company and year). The pattern must end with {seq}.
 * TODO: the business has not confirmed the format; the default is a placeholder.
 */
class ContractLetterNumber
{
	/** The longest number the column holds (trn_onboarding.nomor_surat, varchar 30). */
	private const MAX_LENGTH = 30;

	/**
	 * The next free number for this onboarding's company, read under a row lock: call it inside the transaction that saves it.
	 * The number has the letter's date in it, so it is the date's year that counts.
	 */
	public static function next(TrnOnboardingModel $onboarding, int $year): string
	{
		$type = $onboarding->terms()->kode_tipe_karyawan;
		$format = (string) config($type && TrnOnboardingModel::isFixedTerm($type) ? 'recruitment.pkwt_number_format' : 'recruitment.pkwtt_number_format');
		$company = self::company($onboarding);
		$prefix = str_replace(['{company}', '{year}'], [$company, (string) $year], substr($format, 0, (int) strrpos($format, '{seq}')));

		$like = addcslashes($prefix, '%_\\') . '%';
		$used = TrnOnboardingModel::where('nomor_surat', 'like', $like)->lockForUpdate()->pluck('nomor_surat');
		$highest = 0;
		foreach ($used as $number) {
			$tail = substr((string) $number, strlen($prefix));
			if (ctype_digit($tail)) $highest = max($highest, (int) $tail);
		}

		return substr($prefix . str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT), 0, self::MAX_LENGTH);
	}

	/** The company's initials (else its code, else XX), cut so the whole number fits the column. */
	private static function company(TrnOnboardingModel $onboarding): string
	{
		$kode = $onboarding->terms()->kode_perusahaan;
		$initials = $kode ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_perusahaan')->where('kode', $kode)->value('inisial') : null;

		return mb_substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($initials ?: $kode ?: 'XX')), 0, 10);
	}
}
