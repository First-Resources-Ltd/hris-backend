<?php

namespace App\Recruitment\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Every file of the recruitment process, all in api-hris's storage under candidate_process (decided 2026-11-20: nothing is kept in
 * api-portal-recruitment's storage), named the way api-employee-self-service names its uploads: <jenis>/<YYYY>/<MM>/<kode>_<microtime>.<ext>.
 * - from the candidate (portal): CV, administration documents, C&B pay slips, signed offer letter, technical test answers;
 * - from HR / payroll (HRIS): MCU reports, technical test briefs and results, uploaded offer letters (old flow), the signature of
 *   the offering letter (each user's last one, and the copy used on a sent letter).
 *
 * Paths stored before the move (on the old disks: cv, document_administration, offering, technical_test, technical_test_result, mcu)
 * have no jenis folder in front; they are read from their old disk until `php artisan recruitment:move-candidate-files` copies them.
 */
class CandidateFiles
{
	public const DISK = 'candidate_process';

	public const CV = 'cv';
	public const DOKUMEN = 'dokumen';
	public const SLIP_GAJI = 'slip_gaji';
	public const OFFERING_TTD = 'offering_ttd';
	public const JAWABAN_TES = 'jawaban_tes';
	public const HASIL_TES = 'hasil_tes';
	public const BRIEF_TES = 'brief_tes';
	public const LAPORAN_MCU = 'laporan_mcu';
	public const OFFER_LETTER = 'offer_letter';
	/** A user's last signature (kode = the NIK). */
	public const TANDA_TANGAN = 'tanda_tangan';
	/** The signature copy kept with a sent offering letter. */
	public const TANDA_TANGAN_SURAT = 'tanda_tangan_surat';

	public const JENIS = [
		self::CV, self::DOKUMEN, self::SLIP_GAJI, self::OFFERING_TTD, self::JAWABAN_TES,
		self::HASIL_TES, self::BRIEF_TES, self::LAPORAN_MCU, self::OFFER_LETTER, self::TANDA_TANGAN, self::TANDA_TANGAN_SURAT,
	];

	/** Stores an upload as <jenis>/<YYYY>/<MM>/<kode>_<microtime>.<ext>; returns the path (false when it could not be written). */
	public static function store(UploadedFile $file, string $jenis, string $kode): string|false
	{
		$ext = strtolower($file->getClientOriginalExtension() ?: ($file->guessExtension() ?: 'bin'));

		return Storage::disk(self::DISK)->putFileAs(self::folder($jenis), $file, self::name($kode, $ext));
	}

	/** Copies a stored file (on candidate_process or its old disk) to a new <jenis> file; returns the new path, or null. */
	public static function copy(?string $path, string $oldDisk, string $jenis, string $kode): ?string
	{
		if (!$path) return null;
		$from = Storage::disk(self::diskOf($path, $oldDisk));
		if (!$from->exists($path)) return null;
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'bin';
		$new = self::folder($jenis) . '/' . self::name($kode, $ext);

		return Storage::disk(self::DISK)->put($new, $from->get($path)) ? $new : null;
	}

	/** Contents of a stored file from wherever it lives, or null. */
	public static function get(?string $path, string $oldDisk): ?string
	{
		if (!$path) return null;
		$disk = Storage::disk(self::diskOf($path, $oldDisk));

		return $disk->exists($path) ? $disk->get($path) : null;
	}

	/** Absolute path of a stored file from wherever it lives (for mail attachments), or null. */
	public static function absolutePath(?string $path, string $oldDisk): ?string
	{
		if (!$path) return null;
		$full = Storage::disk(self::diskOf($path, $oldDisk))->path($path);

		return is_file($full) ? $full : null;
	}

	/** <jenis>/<YYYY>/<MM> for a date (default now). */
	public static function folder(string $jenis, ?string $year = null, ?string $month = null): string
	{
		return $jenis . '/' . ($year ?? date('Y')) . '/' . ($month ?? date('m'));
	}

	/** <kode>_<microtime>.<ext>, the kode cleaned like api-employee-self-service does. */
	public static function name(string $kode, string $ext): string
	{
		$kode = preg_replace('/[^a-zA-Z0-9_]+/', '_', trim($kode)) ?: 'file';

		return $kode . '_' . (int) round(microtime(true) * 1000000) . '.' . $ext;
	}

	/** True for a path written under candidate_process (it starts with a jenis folder). */
	public static function isMoved(?string $path): bool
	{
		if (!$path) return false;
		foreach (self::JENIS as $jenis) {
			if (str_starts_with($path, $jenis . '/')) return true;
		}

		return false;
	}

	/** The disk a stored path lives on: candidate_process for a moved path, else the old disk. */
	public static function diskOf(?string $path, string $oldDisk): string
	{
		return self::isMoved($path) ? self::DISK : $oldDisk;
	}

	/** Deletes a stored file from wherever it lives. */
	public static function delete(?string $path, string $oldDisk): void
	{
		if ($path) Storage::disk(self::diskOf($path, $oldDisk))->delete($path);
	}
}
