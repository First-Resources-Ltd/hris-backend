<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\Gender;
use App\Recruitment\Models\MstKopSuratModel;
use App\Recruitment\Models\MstMcuTemplateModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnJobVacancyModel;
use App\Recruitment\Models\TrnMcuModel;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * The MCU cover letter (surat pengantar MCU), generated as a PDF from current data each time (the user's design, 2026-11-03).
 * Only the number is stored (trn_candidate.nomor_mcu, made at the first letter). The letter reads:
 * - the letterhead of the candidate's company (hr_master mst_kop_surat); the place is its city of address 1, the date the
 *   day the letter is generated;
 * - the lab and the date of the MCU, the candidate with gender and age (at the MCU date);
 * - the examinations of the MCU template (an item with an age limit only for an older candidate);
 * - the reply address: the company name and address 1, "Up" the Recruitment Manager (the holder of
 *   recruitment.recruitment_manager_so_detail_id, else the recruiter's superior 1) with their active position;
 * - the recruiter's office email for the soft copy; a system note instead of a signature, above the Recruitment Manager's name.
 * The company is the candidate's (trn_candidate.kode_perusahaan: the PTK's at pick, else picked by HR at the MCU; C&B may change it
 * later on an offer version, so a letter made after that carries the new company).
 */
class McuLetter
{
	private const NOMOR_SUFFIX = '/C-Rec/MED/';

	/**
	 * The next number, <running number per year>/C-Rec/MED/<MM>-<YY>: one more than the highest number of that year. Call
	 * inside a transaction: the rows read are locked so two HR users cannot get the same number (the unique index is the backstop).
	 */
	public static function nextNomor(Carbon $date): string
	{
		$last = (int) TrnCandidateModel::query()
			->where('nomor_mcu', 'like', '%' . self::NOMOR_SUFFIX . '%-' . $date->format('y'))
			->lockForUpdate()
			->max(DB::raw("CAST(SUBSTRING_INDEX(nomor_mcu, '/', 1) AS UNSIGNED)"));

		return ($last + 1) . self::NOMOR_SUFFIX . $date->format('m-y');
	}

	/**
	 * The candidate's company for GET /candidates/{kode}: {kode, nama}, both null while there is none (HR picks it at the MCU).
	 */
	public static function candidateCompany(TrnCandidateModel $candidate): array
	{
		$kode = $candidate->kode_perusahaan;
		$nama = $kode ? DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_perusahaan')->where('kode', $kode)->value('nama') : null;

		return ['kode' => $kode, 'nama' => $nama];
	}

	/**
	 * What the letter cannot do without, as field => what HR has to fix: the company, its letterhead, the candidate's gender
	 * and birth date, an MCU template. Empty = the letter can be generated.
	 */
	public static function missing(TrnMcuModel $mcu): array
	{
		$candidate = $mcu->candidate;
		$detail = $candidate->detail;
		$company = $candidate->kode_perusahaan;

		return array_filter([
			'perusahaan' => $company ? null : 'The candidate has no company yet: payroll picks it on the C&B proposal (offering).',
			'kop_surat' => !$company || MstKopSuratModel::where('kode_perusahaan', $company)->exists() ? null : "Company $company has no letterhead (hr_master.mst_kop_surat).",
			'jenis_kelamin' => $detail?->jenis_kelamin ? null : "The candidate's gender is empty.",
			'tanggal_lahir' => $detail?->tanggal_lahir ? null : "The candidate's birth date is empty.",
			'template_mcu' => MstMcuTemplateModel::forTalentRequest($candidate->kode_talent_request) ? null : 'There is no MCU template (set a default).',
		]);
	}

	/** Everything the letter prints. Call only when missing() is empty. */
	public static function content(TrnMcuModel $mcu): array
	{
		$candidate = $mcu->candidate;
		$detail = $candidate->detail;
		$prefix = resolve('db_prefix');
		$hrMaster = $prefix . resolve('db_hr_master');

		$kodePerusahaan = $candidate->kode_perusahaan;
		$namaPerusahaan = mb_strtoupper((string) DB::table($hrMaster . 'mst_perusahaan')->where('kode', $kodePerusahaan)->value('nama'));
		$kop = MstKopSuratModel::with('logo')->where('kode_perusahaan', $kodePerusahaan)->first();

		$age = $detail->tanggal_lahir->diffInYears($mcu->tanggal ?? now(resolve('app_timezone')));
		$template = MstMcuTemplateModel::forTalentRequest($candidate->kode_talent_request);

		$nikRecruiter = TrnJobVacancyModel::where('kode_talent_request', $candidate->kode_talent_request)->value('nik_recruiter');
		$recruiter = $nikRecruiter ? DB::table($hrMaster . 'mst_biodata')->where('nik', $nikRecruiter)->first(['nik', 'email_kantor', 'nik_superior_01']) : null;
		// the signer: the Recruitment Manager (holder of recruitment_manager_so_detail_id, UAT 2026-11-30), else the recruiter's superior
		$managerSlot = (int) config('recruitment.recruitment_manager_so_detail_id');
		$nikSigner = ($managerSlot ? (OfferingRoles::holdersOf($managerSlot)[0] ?? null) : null) ?? $recruiter?->nik_superior_01;
		$superior = $nikSigner ? [
			'nama' => DB::table($hrMaster . 'mst_biodata')->where('nik', $nikSigner)->value('nama'),
			'jabatan' => self::activePosition($nikSigner),
		] : null;
		if ($superior && !$superior['nama']) $superior = null;

		return [
			'nomor' => $candidate->nomor_mcu,
			'tempat' => $kop->kota_alamat_1,
			'tanggal' => now(resolve('app_timezone'))->format('d/m/Y'),
			'kop' => [
				'perusahaan' => $namaPerusahaan,
				'alamat' => $kop->headerAddresses(),
				'logo' => self::dataUri($kop->logo?->logo),
			],
			'lab' => ['nama' => $mcu->lab?->nama],
			'tanggal_mcu' => $mcu->tanggal?->format('d/m/Y'),
			'kandidat' => [
				'nama' => $candidate->fullName(),
				'jenis_kelamin' => $detail->jenis_kelamin === Gender::Perempuan ? 'Wanita' : 'Pria',
				'usia' => $age,
			],
			'pemeriksaan' => $template->items->filter(fn($item) => $item->appliesTo($age))->pluck('nama')->values()->all(),
			'alamat_balasan' => ['perusahaan' => $namaPerusahaan, 'alamat' => $kop->alamat_1],
			'atasan' => $superior,
			'email' => $recruiter?->email_kantor ?: null,
		];
	}

	/** The letter as a PDF shown in the browser (inline). */
	public static function response(TrnMcuModel $mcu): Response
	{
		$content = self::content($mcu);
		$name = 'Surat MCU - ' . $content['kandidat']['nama'] . ' - ' . str_replace('/', '-', (string) $content['nomor']) . '.pdf';

		return Pdf::loadView('letters.mcu', $content)->setPaper('a4')->stream($name);
	}

	/** A stored logo (plain base64) as a data URI for dompdf, its type read from the bytes; null without a logo. */
	public static function dataUri(?string $base64): ?string
	{
		if (!$base64) return null;
		$mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer(base64_decode($base64)) ?: 'image/png';

		return "data:$mime;base64,$base64";
	}

	/** The position of the employee's job history row in force today (EmployeePosition). */
	private static function activePosition(string $nik): ?string
	{
		return EmployeePosition::of($nik);
	}
}
