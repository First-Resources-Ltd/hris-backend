<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\MstKopSuratModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCnbProposalModel;
use App\Recruitment\Models\TrnOfferingModel;
use App\Recruitment\Models\TrnOfferingProposalModel;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The offering letter (spec docs/superpowers/specs/2026-11-20-offering-letter-generate-design.md, sample "Offering Letter.docx"),
 * made from the C&B proposal VP HR approved. No PDF file is kept: Preview renders from the inputs, Send to Portal stores the
 * content (`isi_surat`) and every later read renders from it, so the candidate's letter never changes with master data.
 */
class OfferingLetter
{
	public const DEPARTMENT = 'Human Resources Department';

	/** Benefits in kind read from the proposal's benefit lines (kode_field). */
	private const MEDICAL_OUT = 'medical_rawat_jalan';
	private const ROOM_RATE = 'rawat_inap_tarif_kamar';
	private const INPATIENT_CAP = 'rawat_inap_batas_klaim';
	private const LEAVE = 'hari_cuti';

	/**
	 * The offer version columns written when the candidate agrees: company, grade and join date from the candidate / approved
	 * version; position, physical location, employee type and contract months from the PTK; the superior from the Report To slot.
	 * These are what onboarding and the HRIS transfer read (TrnOnboardingModel::terms()).
	 */
	public static function terms(TrnCandidateModel $candidate, TrnCnbProposalModel $cnb): array
	{
		$ptk = $candidate->kode_talent_request
			? DB::table(TalentRequest::table())->where('kode', $candidate->kode_talent_request)->first(['id_struktur_organisasi_detail', 'kode_tipe_karyawan', 'durasi_bulan'])
			: null;
		$info = CnbProposalSheet::ptkInfo($candidate);

		return [
			'id_cnb_proposal' => $cnb->id,
			'kode_perusahaan' => $candidate->kode_perusahaan,
			'kode_tingkat_jabatan' => $cnb->kode_tingkat_jabatan ?: $candidate->kode_tingkat_jabatan,
			// the join date payroll picked when the candidate agreed (Setuju); the version's tanggal_berlaku is only the calculation date
			'tanggal_bergabung' => $candidate->tanggal_bergabung?->format('Y-m-d') ?? $cnb->tanggal_berlaku?->format('Y-m-d'),
			'kode_posisi' => $info['posisi']['kode'] ?? null,
			'kode_lokasi' => $info['lokasi_fisik']['kode'] ?? null,
			'kode_tipe_karyawan' => $ptk?->kode_tipe_karyawan,
			'durasi_kontrak_bulan' => $ptk?->durasi_bulan ? (int) $ptk->durasi_bulan : null,
			'nik_atasan' => ReportTo::slotFor($ptk?->id_struktur_organisasi_detail ? (int) $ptk->id_struktur_organisasi_detail : null)['nik'] ?? null,
		];
	}

	/** Default probation months for a Permanent employee: `bulan` of employee type PRB (PROBATION), else 3. */
	public static function defaultProbation(): int
	{
		$months = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_tipe_karyawan')->where('kode', 'PRB')->value('bulan');

		return $months !== null ? (int) $months : 3;
	}

	/**
	 * "Permanent (3 months probation)" / "Contract (12 months)" / "Magang (3 months)": the type name in title case, then the
	 * probation (Permanent only) or the duration. [$months] is the PTK's duration, else the type's months in the master.
	 */
	public static function employmentStatus(?string $tipeNama, ?string $tipeKode, ?int $probation, ?int $months): string
	{
		$name = $tipeNama ? mb_convert_case(mb_strtolower(trim($tipeNama)), MB_CASE_TITLE) : '-';
		if ($tipeKode === 'PMN') return $probation ? "$name ($probation months probation)" : $name;

		return $months ? "$name ($months months)" : $name;
	}

	/** "Rp. 1.000.000,-" */
	public static function money(float|int|null $amount): string
	{
		return 'Rp. ' . number_format((float) $amount, 0, ',', '.') . ',-';
	}

	/**
	 * The money and benefit lines of the letter from a presented C&B proposal (CnbProposalSheet::present()):
	 * - `gross`: monthly gross components that are not 0, in code order: [nama, "Rp. x,- per month (Gross)"];
	 * - `nett`: monthly nett allowances that are not 0, in code order: [nama, "Rp. x,- per month (Nett)"];
	 * - `in_kind`: Medical (Out Patient), Medical (In Patient), Annual Leave, each only when it has a value.
	 * Annual components (THR, bonus) and roles are left out: the fixed Cash Benefits lines cover them. Deductions (`potongan`: loans
	 * and the like payroll typed) are left out too: the letter lists income only (2026-12-02, they showed as "per month" before).
	 */
	public static function lines(array $presented): array
	{
		$monthly = collect($presented['proposal'] ?? [])
			->filter(fn($l) => ($l['periode'] ?? 'bulanan') === 'bulanan' && empty($l['peran']) && empty($l['potongan']) && (float) ($l['jumlah'] ?? 0) != 0)
			->sortBy(fn($l) => (string) $l['kode_komponen_gaji'], SORT_NATURAL | SORT_FLAG_CASE)
			->values();
		$row = fn($l, string $basis) => [$l['nama'] ?: $l['kode_komponen_gaji'], self::money($l['jumlah']) . " per month ($basis)"];

		$benefit = [];
		foreach ($presented['benefits'] ?? [] as $b) {
			$value = $b['nilai_proposal'] ?? [];
			$benefit[$b['kode_field'] ?? ''] = $value['jumlah'] ?? $value['hari'] ?? null;
		}
		$inKind = [];
		if (!empty($benefit[self::MEDICAL_OUT])) {
			$inKind[] = ['Medical (Out Patient)', ['100% reimbursement – Cap ' . self::money($benefit[self::MEDICAL_OUT]) . ' per year for employee & BPJS Kesehatan']];
		}
		if (!empty($benefit[self::ROOM_RATE]) || !empty($benefit[self::INPATIENT_CAP])) {
			$inKind[] = ['Medical (In Patient)', array_values(array_filter([
				'100% reimbursement & BPJS Kesehatan:',
				!empty($benefit[self::ROOM_RATE]) ? 'Room rate: ' . self::money($benefit[self::ROOM_RATE]) . ' max per day' : null,
				!empty($benefit[self::INPATIENT_CAP]) ? 'Cap ' . self::money($benefit[self::INPATIENT_CAP]) . ' per year' : null,
			]))];
		}
		if (!empty($benefit[self::LEAVE])) {
			$days = (int) $benefit[self::LEAVE];
			$inKind[] = ['Annual Leave', ["$days working days after 12 months of services or prorated (annual leave mature 01 January every year)"]];
		}

		return [
			'gross' => $monthly->filter(fn($l) => ($l['basis'] ?? 'gross') !== 'nett')->map(fn($l) => $row($l, 'Gross'))->values()->all(),
			'nett' => $monthly->filter(fn($l) => ($l['basis'] ?? 'gross') === 'nett')->map(fn($l) => $row($l, 'Nett'))->values()->all(),
			'in_kind' => $inKind,
		];
	}

	/** What blocks the letter: no letterhead, no approved C&B proposal, no join date, no signature. Empty = ready. */
	public static function missing(TrnOfferingProposalModel $version, bool $hasSignature): array
	{
		$missing = [];
		$company = $version->kode_perusahaan ?: $version->offering->candidate->kode_perusahaan;
		if (!$company || !MstKopSuratModel::where('kode_perusahaan', $company)->exists()) $missing[] = 'kop_surat';
		if ($version->cnbProposal?->status !== TrnCnbProposalModel::STATUS_APPROVED) $missing[] = 'cnb_proposal';
		if (!$version->tanggal_bergabung) $missing[] = 'tanggal_bergabung';
		if (!$hasSignature) $missing[] = 'tanda_tangan';

		return $missing;
	}

	/** Readable text of a missing() code. */
	public static function missingText(string $code): string
	{
		return match ($code) {
			'kop_surat' => "The company has no letterhead (kop surat) yet.",
			'cnb_proposal' => 'The C&B proposal of this offer is not approved by VP HR.',
			'tanggal_bergabung' => 'There is no join date.',
			'tanda_tangan' => 'Upload a signature.',
			default => $code,
		};
	}

	/**
	 * The full letter content, every printed value (the snapshot stored at Send to Portal). The signature image is not part of it:
	 * it is passed to render() (from the upload at preview, or the stored ttd_url).
	 */
	public static function content(TrnOfferingProposalModel $version, ?int $probation, string $signerNik): array
	{
		$candidate = $version->offering->candidate;
		$prefix = resolve('db_prefix');
		$hrMaster = $prefix . resolve('db_hr_master');
		$name = fn(string $table, ?string $kode) => $kode ? DB::table($hrMaster . $table)->where('kode', $kode)->value('nama') : null;
		$now = now(resolve('app_timezone'));

		$company = $version->kode_perusahaan ?: $candidate->kode_perusahaan;
		$kop = MstKopSuratModel::with('logo')->where('kode_perusahaan', $company)->first();
		$companyName = (string) $name('mst_perusahaan', $company);
		$tipeKode = $version->kode_tipe_karyawan;
		$tipe = $tipeKode ? DB::table($hrMaster . 'mst_tipe_karyawan')->where('kode', $tipeKode)->first(['nama', 'bulan']) : null;
		$months = $version->durasi_kontrak_bulan ?: ($tipe?->bulan ? (int) $tipe->bulan : null);
		$ptkSlot = $candidate->kode_talent_request
			? DB::table(TalentRequest::table())->where('kode', $candidate->kode_talent_request)->value('id_struktur_organisasi_detail')
			: null;
		$poh = $name('mst_provinsi', $candidate->kode_poh);
		$location = $name('mst_lokasi', $version->kode_lokasi);
		$lines = $version->cnbProposal ? self::lines(CnbProposalSheet::present($version->cnbProposal)) : ['gross' => [], 'nett' => [], 'in_kind' => []];

		$main = [
			['Join Date', [$version->tanggal_bergabung ? Carbon::parse($version->tanggal_bergabung)->locale('en')->translatedFormat('d F Y') : '-']],
			['Position Title', [OfferingRoles::aliasOfSlot($ptkSlot ? (int) $ptkSlot : null, $version->kode_posisi) ?? $name('mst_posisi', $version->kode_posisi) ?? '-']],
			['Grade', [$version->kode_tingkat_jabatan ?? '-']],
			['Employment Status', [self::employmentStatus($tipe?->nama, $tipeKode, $tipeKode === 'PMN' ? $probation : null, $months)]],
			['Location of Employment', [trim(($location ?? '-') . ($poh ? " - (PoH: $poh)" : ''))]],
			['Report To', [ReportTo::slotFor($ptkSlot ? (int) $ptkSlot : null)['nama'] ?? '-']],
			...array_map(fn($l) => [$l[0], [$l[1]]], $lines['gross']),
		];
		$cash = [
			['Jamsostek', ['Per Government regulation']],
			['THR', ['Per Government regulation']],
			['Performance Bonus', ['Follow Company policy']],
			...array_map(fn($l) => [$l[0], [$l[1]]], $lines['nett']),
		];

		return [
			'tanggal' => $now->copy()->locale('id')->translatedFormat('d F Y'),
			'kop' => [
				'perusahaan' => mb_strtoupper($companyName),
				'alamat' => $kop?->headerAddresses() ?? [],
				'logo' => McuLetter::dataUri($kop?->logo?->logo),
			],
			'kandidat' => $candidate->fullName(),
			'perusahaan' => $companyName,
			'utama' => $main,
			'cash' => $cash,
			'in_kind' => $lines['in_kind'],
			'penandatangan' => [
				'nik' => $signerNik,
				'nama' => DB::table($hrMaster . 'mst_biodata')->where('nik', $signerNik)->value('nama') ?? $signerNik,
				'jabatan' => self::DEPARTMENT,
			],
		];
	}

	/** The PDF bytes of a letter content with a signature (data URI, or null). */
	public static function render(array $content, ?string $signature): string
	{
		return self::pdf($content, $signature)->output();
	}

	/** The letter shown in the browser (inline). */
	public static function stream(array $content, ?string $signature): Response
	{
		return self::pdf($content, $signature)->stream(self::fileName($content));
	}

	public static function fileName(array $content): string
	{
		return 'Offering Letter - ' . str_replace(['/', '\\'], '-', (string) ($content['kandidat'] ?? '')) . '.pdf';
	}

	/** A stored signature file (candidate_process, or the old offering disk) as a data URI, or null. */
	public static function signatureFromDisk(?string $path): ?string
	{
		$bytes = CandidateFiles::get($path, TrnOfferingModel::DISK);

		return $bytes === null ? null : McuLetter::dataUri(base64_encode($bytes));
	}

	private static function pdf(array $content, ?string $signature)
	{
		return Pdf::loadView('letters.offering', [...$content, 'ttd' => $signature])->setPaper('a4');
	}
}
