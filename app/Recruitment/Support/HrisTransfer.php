<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\TrnCandidateFamilyModel;
use App\Recruitment\Models\TrnOfferingProposalModel;
use App\Recruitment\Models\TrnOnboardingModel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Sends a posted onboarding to api-hris as a new employee draft (POST /new_employee_form). HRIS keeps the draft in
 * hr_transaksi.trn_new_employee and an HRIS user approves it there; we build the body from what we really have and leave
 * the rest out (listed in `dilewati`), and we do not copy HRIS's validation: its stage 1 and 2 endpoints answer for it.
 */
class HrisTransfer
{
	/** Our education level -> the value api-hris accepts for tingkat_edukasi. */
	private const EDUCATION = [
		'SMA/SMK' => 'SENIOR HIGH SCHOOL', 'D3' => 'DIPLOMA', 'D4' => 'BACHELOR', 'S1' => 'BACHELOR', 'S2' => 'MASTER', 'S3' => 'DOCTORAL',
	];

	/** The emergency contact relations api-hris accepts (it takes no others), by the name in mst_hubungan. */
	public const RELATIONS = ['ayah', 'ibu', 'istri', 'anak'];

	/** The mst_hubungan codes whose name is one of RELATIONS: the only ones the candidate may pick for the emergency contact. */
	public static function emergencyRelationCodes(): array
	{
		return DB::table(resolve('db_prefix') . resolve('db_talent_recruitment') . 'mst_hubungan')->get(['kode', 'nama'])
			->filter(fn($row) => in_array(strtolower((string) $row->nama), self::RELATIONS, true))->pluck('kode')->values()->all();
	}

	/** Is the emergency contact one HRIS takes: name, phone and a relation of RELATIONS? (Pass needs it, see OnboardingController.) */
	public static function emergencyContactOk(?object $detail): bool
	{
		return filled($detail?->darurat_nama) && filled($detail?->darurat_no_hp)
			&& in_array($detail?->darurat_kode_hubungan, self::emergencyRelationCodes(), true);
	}

	/** What HRIS saves for a card without an expiry date (api-hris KADALUARSA_KARTU_DEFAULT). */
	private const NO_EXPIRY = '2999-12-31';

	/** The end date HRIS keeps for an employee without one (a Permanent employee, a type without months). */
	private const NO_END = '2999-12-31';

	/** At most this many additional BPJS Kesehatan members (api-hris MAX_BPJS_KES_ADDITIONAL_FAMILY). */
	public const MAX_BPJS_KES_TAMBAHAN = 5;


	/**
	 * The body for api-hris.
	 *
	 * @return array{payload: array, missing: string[], dilewati: array<int, array{bagian: string, alasan: string}>}
	 */
	public static function build(TrnOnboardingModel $onboarding): array
	{
		$candidate = $onboarding->candidate;
		$detail = $candidate->detail;
		$proposal = $onboarding->terms();
		$slot = $candidate->kode_talent_request ? TalentRequest::find($candidate->kode_talent_request) : null;
		$joinDate = $onboarding->tanggal_bergabung;
		// the start date payroll typed at onboarding (never before the join date), else the join date
		$start = $onboarding->startDate();
		$type = $proposal?->kode_tipe_karyawan;
		// a Permanent employee with a probation (the offer letter, or typed on an onboarding without offering) joins as PRB
		$probation = $type === 'PMN' ? (int) ($proposal?->masa_percobaan_bulan ?? 0) : 0;
		$hrisType = $probation > 0 ? 'PRB' : $type;
		// the data the candidate keeps with each approved document: it wins over the profile
		$doc = self::documentData($candidate);
		$ktp = $doc['KTP'] ?? [];

		$end = self::endDate($start, $type, $probation, $proposal?->durasi_kontrak_bulan === null ? null : (int) $proposal->durasi_kontrak_bulan);
		$values = [
			'jenis_kelamin' => $ktp['jenis_kelamin'] ?? $detail?->jenis_kelamin?->value,
			'tanggal_lahir' => $ktp['tanggal_lahir'] ?? $detail?->tanggal_lahir?->format('Y-m-d'),
			'kode_status_pernikahan' => $ktp['kode_status_pernikahan'] ?? $detail?->kode_status_pernikahan,
			'tempat_lahir' => $ktp['tempat_lahir'] ?? $detail?->tempat_lahir,
			'kode_agama' => $ktp['kode_agama'] ?? $detail?->kode_agama,
			'kewarganegaraan' => $ktp['kewarganegaraan'] ?? $detail?->kewarganegaraan,
			'kode_perusahaan' => $proposal?->kode_perusahaan,
			'kode_posisi' => $proposal?->kode_posisi,
			'kode_tingkat_jabatan' => $proposal?->kode_tingkat_jabatan,
			'kode_tipe_karyawan' => $type,
			'kode_lokasi' => $proposal?->kode_lokasi,
			// the payroll location payroll picked for the C&B proposal (with the company); else the workplace
			'kode_lokasi_payroll' => $candidate->kode_lokasi_payroll ?: $proposal?->kode_lokasi,
			'kode_department' => $slot?->department_kode,
			'tanggal_bergabung' => $joinDate?->format('Y-m-d'),
		];
		$missing = array_keys(array_filter($values, fn($value) => $value === null || $value === ''));
		if ($type === 'CON' && !$proposal?->durasi_kontrak_bulan) $missing[] = 'durasi_kontrak_bulan';
		// the PPh start and the BPJS membership date: the start date, or the 1st of the next month once it is past the cutoff
		$effective = $start ? self::byCutoff($start, $missing) : null;
		// The last education is required by the HRIS draft form (stage 2), so a gap here blocks the transfer.
		foreach (['jenjang', 'kode_institusi_pendidikan', 'kode_jurusan_pendidikan', 'tahun_mulai', 'tahun_selesai'] as $field) {
			if (blank($detail?->{$field})) $missing[] = $field;
		}

		$profile = [
			'tipe_rekrut' => 'new_hire',
			'nik_manual' => $onboarding->nik,
			'nama' => $ktp['nama'] ?? $candidate->fullName(),
			'tanggal_bergabung' => $values['tanggal_bergabung'],
			'jekel' => $values['jenis_kelamin'],
			'kode_status_pernikahan' => $values['kode_status_pernikahan'],
			'tanggal_lahir' => $values['tanggal_lahir'],
			'kode_kota' => $values['tempat_lahir'],
			'kode_agama' => $values['kode_agama'],
			'kode_negara' => $values['kewarganegaraan'],
			'kode_perusahaan' => $values['kode_perusahaan'],
			'kode_lokasi_payroll' => $values['kode_lokasi_payroll'],
			'kode_lokasi_fisik' => $values['kode_lokasi'],
			'kode_department' => $values['kode_department'],
			'kode_posisi' => $values['kode_posisi'],
			'kode_tingkat_jabatan' => $values['kode_tingkat_jabatan'],
			'kode_tipe_karyawan' => $hrisType,
			'tanggal_awal' => $start?->format('Y-m-d'),
			'tanggal_akhir' => $end,
		];

		$payload = ['employee_profile' => $profile];
		$dilewati = [];

		$contacts = [];
		if (filled($candidate->no_hp)) $contacts[] = ['tipe_kontak' => 'telepon', 'tipe' => 'pribadi', 'kontak' => $candidate->no_hp, 'primary' => 'yes'];
		if (filled($candidate->email)) $contacts[] = ['tipe_kontak' => 'email', 'tipe' => 'pribadi', 'kontak' => $candidate->email, 'primary' => 'yes'];
		if ($contacts) {
			$payload['contact_information'] = $contacts;
		} else {
			$dilewati[] = ['bagian' => 'contact_information', 'alasan' => 'The candidate has no phone number or email.'];
		}

		// Safe without the old skip branch: a controller that sees a non-empty $missing returns 422 before sending the payload.
		if ($detail?->jenjang) {
			$payload['formal_education'] = [[
				'edukasi_terakhir' => 'yes',
				'kode_institusi' => $detail->kode_institusi_pendidikan,
				'kode_jurusan_pendidikan' => $detail->kode_jurusan_pendidikan,
				'tingkat_edukasi' => self::EDUCATION[$detail->jenjang->value],
				'nama_fakultas' => $detail->fakultas,
				'tahun_mulai' => (string) $detail->tahun_mulai,
				'tahun_akhir' => (string) $detail->tahun_selesai,
				'gpa_score' => $doc['TRANSKRIP']['ipk'] ?? $detail->ipk,
			]];
		}

		$relation = $detail?->darurat_kode_hubungan
			? strtolower((string) DB::table(resolve('db_prefix') . resolve('db_talent_recruitment') . 'mst_hubungan')->where('kode', $detail->darurat_kode_hubungan)->value('nama'))
			: null;
		if (self::emergencyContactOk($detail)) {
			$payload['emergency_contact'] = [['nama_kontak' => $detail->darurat_nama, 'relasi_kontak' => $relation, 'nomor_kontak' => $detail->darurat_no_hp]];
		} else {
			$dilewati[] = ['bagian' => 'emergency_contact', 'alasan' => 'The emergency contact is incomplete or its relation is not one HRIS accepts (' . implode(', ', self::RELATIONS) . ').'];
		}

		// address: the current one, and the KTP one (the same, or its own); the KTP's own address wins
		if (filled($ktp['alamat'] ?? null)) {
			// living somewhere else only when the profile says so and has that address; otherwise at the KTP address
			$elsewhere = $detail?->alamat_ktp_sama === false && filled($detail->alamat_saat_ini);
			$payload['address'] = [[
				'alamat_domisili' => $elsewhere ? CandidateAddress::full($detail, 'saat_ini') : $ktp['alamat'],
				'domisili' => $elsewhere ? 'no' : 'yes',
				'alamat_ktp' => $ktp['alamat'],
			]];
		} elseif (filled($detail?->alamat_saat_ini) && $detail->alamat_ktp_sama !== null && ($detail->alamat_ktp_sama || filled($detail->alamat_ktp))) {
			// HRIS keeps one line per address: the parts joined (CandidateAddress::full)
			$payload['address'] = [[
				'alamat_domisili' => CandidateAddress::full($detail, 'saat_ini'),
				'domisili' => $detail->alamat_ktp_sama ? 'yes' : 'no',
				'alamat_ktp' => CandidateAddress::full($detail, 'ktp'),
			]];
		} else {
			$dilewati[] = ['bagian' => 'address', 'alasan' => 'The current address or the KTP address is missing in the profile.'];
		}

		// the KTP: HRIS's stage 1 asks for an expiry date and a KTP has none, so the "no expiry" date HRIS itself saves is sent
		$nik = $ktp['nik'] ?? $detail?->no_identitas;
		$cards = [];
		if (filled($nik)) {
			$cards[] = ['tipe_kartu' => 'KTP', 'nomor_kartu' => $nik, 'tanggal_kadaluarsa' => self::NO_EXPIRY];
			$dilewati[] = ['bagian' => 'identity_card', 'alasan' => 'The KTP number is sent without the photo: HR attaches the KTP file in HRIS.'];
		} else {
			$dilewati[] = ['bagian' => 'identity_card', 'alasan' => 'The candidate has no KTP number in the KTP document or the profile.'];
		}
		if (filled($doc['KK']['no_kk'] ?? null)) {
			$cards[] = ['tipe_kartu' => 'Kartu Keluarga', 'nomor_kartu' => $doc['KK']['no_kk'], 'tanggal_kadaluarsa' => self::NO_EXPIRY];
		}
		if ($cards) $payload['identity_card'] = $cards;

		// family: HRIS takes only ayah, ibu, suami, istri and anak, each with a gender and a marital status
		$family = [];
		// the additional BPJS Kesehatan members: their position in the family list HRIS receives
		$tambahan = [];
		foreach ($candidate->families()->orderBy('id')->get() as $row) {
			$relation = TrnCandidateFamilyModel::HRIS_RELATION[$row->kode_hubungan] ?? null;
			$gap = self::familyGap($row);
			if ($gap !== null) {
				$dilewati[] = ['bagian' => 'family', 'alasan' => "$row->nama: $gap"];
				if ($row->tambahan_bpjs_kes) $missing[] = "additional BPJS Kesehatan: $row->nama is not sent to HRIS ($gap) — fix the family data or remove the member";
				continue;
			}
			if ($row->tambahan_bpjs_kes) $tambahan[] = count($family);
			$family[] = [
				'relasi' => $relation, 'nama' => $row->nama, 'jekel' => $row->jenis_kelamin->value, 'kode_status_pernikahan' => $row->kode_status_pernikahan,
				'tanggal_lahir' => $row->tanggal_lahir?->format('Y-m-d'), 'masih_hidup' => $row->masih_hidup ? 'yes' : 'no',
			];
		}
		// the marriage date from the Akta Nikah goes on the husband / wife row
		$married = $doc['AKTA_NIKAH']['tanggal_nikah'] ?? null;
		if ($married !== null) {
			$spouse = false;
			foreach ($family as &$member) {
				if (in_array($member['relasi'], ['suami', 'istri'], true)) {
					$member['tanggal_nikah'] = $married;
					$spouse = true;
				}
			}
			unset($member);
			if (!$spouse) $dilewati[] = ['bagian' => 'family', 'alasan' => 'The Akta Nikah has a marriage date but the family has no husband or wife row.'];
		}
		if ($family) $payload['family'] = $family;

		// job experience: rows with a start month and a job title (old rows with only the free-text period are left out)
		$jobs = [];
		$today = now(resolve('app_timezone'))->toDateString();
		foreach ($candidate->jobExperiences()->orderBy('id')->get() as $row) {
			if ($row->tanggal_mulai === null || blank($row->posisi_terakhir)) {
				$dilewati[] = ['bagian' => 'job_experience', 'alasan' => "$row->nama_perusahaan: no start month or no job title."];
				continue;
			}
			// HRIS's stage 2 requires an end date: a job the candidate still holds gets today's date
			if ($row->tanggal_selesai === null) $dilewati[] = ['bagian' => 'job_experience', 'alasan' => "$row->nama_perusahaan: still working there, the end date sent is today ($today)."];
			$jobs[] = [
				'nama_jabatan' => $row->posisi_terakhir, 'nama_perusahaan' => $row->nama_perusahaan,
				'tanggal_awal' => "$row->tanggal_mulai-01", 'tanggal_akhir' => $row->tanggal_selesai === null ? $today : "$row->tanggal_selesai-01",
			];
		}
		if ($jobs) $payload['job_experience'] = $jobs;

		// point of hire: a province on both sides (UAT 2026-11-30), dated the join date
		$province = filled($candidate->kode_poh) ? $candidate->kode_poh : null;
		if ($province !== null && $joinDate !== null) {
			$payload['poh'] = [['kode_provinsi' => $province, 'tanggal_efektif' => $joinDate->format('Y-m-d')]];
		} else {
			$dilewati[] = ['bagian' => 'poh', 'alasan' => 'No point of hire or no join date: HR completes it in HRIS.'];
		}

		// tax status: the C&B proposal the offer was submitted with, else what the candidate typed in the C&B form
		$ptkp = ($proposal instanceof TrnOfferingProposalModel ? $proposal->cnbProposal?->kode_tipe_ptkp : null) ?: $candidate->cnb?->kode_tipe_ptkp;
		$npwp = $doc['NPWP']['no_npwp'] ?? null;
		$pph = array_filter([
			'kode_ptkp' => filled($ptkp) ? $ptkp : null,
			'tanggal_awal' => $effective,
			'link_to_payroll' => 'yes',
			// a WNI uploads the KTP as the NPWP; data saved before the WNI/WNA choice: a 16-digit NPWP that is the NIK
			'ktp_as_npwp' => $npwp === null ? null : (match ($doc['NPWP']['warga_negara'] ?? null) {
				'WNI' => true, 'WNA' => false, default => $npwp === $nik,
			} ? 'yes' : 'no'),
			'nomor_npwp' => $npwp,
		], fn($value) => $value !== null);
		if ($pph) $payload['pph_status'] = [$pph];
		// the KPP, the PPh template and the NPWP address are filled by HRIS from its mappings and the KTP address
		if (!filled($ptkp)) $dilewati[] = ['bagian' => 'pph_status', 'alasan' => 'No PTKP status in the C&B proposal or the candidate C&B form: HR completes it in HRIS.'];
		if ($npwp === null) $dilewati[] = ['bagian' => 'pph_status', 'alasan' => 'No NPWP document data: HR completes the NPWP in HRIS.'];

		// bank account: the candidate's bank book = TAB, paid from the company's one account; no account number = CASH
		$bank = $doc['REKENING'] ?? null;
		if (filled($bank['nomor_rekening'] ?? null)) {
			$companyAccount = self::companyAccount($values['kode_perusahaan'], $missing);
			$payload['bank_account'] = [[
				'kode_bank' => $bank['kode_bank'] ?? null, 'nomor_akun' => $bank['nomor_rekening'], 'atas_nama' => $bank['atas_nama'] ?? null,
				'tipe_akun' => 'TAB', 'nomor_akun_bank' => $companyAccount,
			]];
		} else {
			$payload['bank_account'] = [['tipe_akun' => 'CASH']];
		}

		// BPJS: the member number from the card; the NPP and the program come from HRIS's mappings
		$payload['bpjs_tk'] = [array_filter([
			'nomor_member' => $doc['BPJS_TK']['nomor_kpj'] ?? null, 'tanggal_membership' => $effective,
		], fn($value) => $value !== null)];
		$payload['bpjs_kes'] = [array_filter([
			'nomor_member' => $doc['BPJS_KES']['nomor_kartu'] ?? null, 'tanggal_membership' => $effective,
		], fn($value) => $value !== null) + ['additional_employee' => $tambahan ? 'yes' : 'no', 'additional_family' => $tambahan]];
		if (count($tambahan) > self::MAX_BPJS_KES_TAMBAHAN) $missing[] = 'additional BPJS Kesehatan: at most ' . self::MAX_BPJS_KES_TAMBAHAN . ' members';

		// salary: the monthly gross lines of the C&B proposal the offer was submitted with (what each line may be is in salaryLines)
		$salary = self::salaryLines($proposal);
		if ($salary['rows']) $payload['salary'] = $salary['rows'];
		array_push($dilewati, ...$salary['dilewati']);

		// last SPT income, typed at onboarding (all three or none)
		if ($onboarding->spt_process !== null) {
			$payload['last_spt'] = [[
				'spt_process' => $onboarding->spt_process->format('Y-m-d'), 'spt13' => (float) $onboarding->spt13, 'spt18' => (float) $onboarding->spt18,
			]];
		}

		return ['payload' => $payload, 'missing' => $missing, 'dilewati' => $dilewati];
	}

	/** Why HRIS would not take this family row (null = it does): HRIS's stage 1 needs the relation, gender, status and birth date. */
	public static function familyGap(TrnCandidateFamilyModel $row): ?string
	{
		return match (true) {
			!isset(TrnCandidateFamilyModel::HRIS_RELATION[$row->kode_hubungan]) => 'a relation HRIS does not take.',
			$row->jenis_kelamin === null => 'no gender.',
			blank($row->kode_status_pernikahan) => 'no marital status.',
			$row->tanggal_lahir === null => 'no birth date.',
			default => null,
		};
	}

	/**
	 * HRIS tanggal_akhir, never empty: a Permanent employee on probation ends it after the probation; Permanent without one, and a
	 * type without months, get 2999-12-31; any other type ends after the PTK's months, else the type's months in the master.
	 */
	private static function endDate(?\Carbon\Carbon $start, ?string $type, int $probation, ?int $months): ?string
	{
		if ($start === null || blank($type)) return null;
		if ($type === 'PMN') $months = $probation;
		elseif (!$months) $months = (int) DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_tipe_karyawan')->where('kode', $type)->value('bulan');

		return $months > 0 ? $start->copy()->addMonthsNoOverflow($months)->subDay()->format('Y-m-d') : self::NO_END;
	}

	/**
	 * The PPh start and the BPJS membership date (same rule as api-hris start_date_by_cutoff): the start date when it is on or
	 * before the cutoff of its month, else the 1st of the next month. No cutoff set for the month = missing.
	 */
	private static function byCutoff(\Carbon\Carbon $start, array &$missing): ?string
	{
		$cutoff = DB::table(resolve('db_prefix') . resolve('db_payroll') . 'trn_cutoff_period')
			->whereYear('date', $start->year)->whereMonth('date', $start->month)->value('date');
		if ($cutoff === null) {
			$missing[] = 'payroll cutoff for ' . $start->format('Y-m') . ' (set it in HRIS)';
			return null;
		}

		return $start->toDateString() <= substr((string) $cutoff, 0, 10)
			? $start->toDateString()
			: $start->copy()->addMonthNoOverflow()->firstOfMonth()->toDateString();
	}

	/** The company's bank account that pays the salary: exactly one in HRIS, else missing (the company data must be fixed). */
	private static function companyAccount(?string $kodePerusahaan, array &$missing): ?string
	{
		if (blank($kodePerusahaan)) return null;
		$accounts = DB::table(resolve('db_prefix') . resolve('db_hr_transaksi') . 'trn_bank_perusahaan')
			->where('kode_perusahaan', $kodePerusahaan)->whereNotNull('nomor_akun')->pluck('nomor_akun');
		if ($accounts->count() !== 1) {
			$missing[] = "company bank account of $kodePerusahaan: " . ($accounts->isEmpty() ? 'none' : $accounts->count()) . ' in HRIS, exactly one is needed (fix it in HRIS)';
			return null;
		}

		return $accounts->first();
	}

	/**
	 * The data of the candidate's approved documents, by kode_dokumen, from their latest document administration that is not
	 * cancelled. A document without data (or not approved) is left out, so the profile is used instead.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function documentData(\App\Recruitment\Models\TrnCandidateModel $candidate): array
	{
		$request = $candidate->documentAdministrations()->where('status', '!=', 'cancelled')->orderByDesc('id')->first();
		if (!$request) return [];

		$data = [];
		foreach ($request->items()->where('status', 'approved')->get() as $item) {
			if (is_array($item->data)) $data[$item->kode_dokumen] = array_filter($item->data, fn($value) => $value !== null && $value !== '');
		}

		return $data;
	}

	/**
	 * The salary rows for the HRIS draft, from the C&B proposal the offer was submitted with. A line is sent only when HRIS accepts it
	 * at stage 3: monthly, gross, and an Individual or Editable component of the proposal's salary template. HRIS adds the "Items by
	 * Criteria" rows itself and makes its own salary letter number at approval, so nomor_surat goes empty (the key must exist: HRIS reads it).
	 *
	 * @return array{rows: array<int, array<string, mixed>>, dilewati: array<int, array{bagian: string, alasan: string}>}
	 */
	private static function salaryLines(object $proposal): array
	{
		$cnb = $proposal instanceof TrnOfferingProposalModel ? $proposal->cnbProposal : null;
		$template = $cnb?->kode_template_gaji;
		if ($cnb === null || blank($template)) {
			return ['rows' => [], 'dilewati' => [['bagian' => 'salary', 'alasan' => 'No C&B proposal or no salary template on it: HR completes the salary in HRIS.']]];
		}

		$payroll = resolve('db_prefix') . resolve('db_payroll');
		/** @var array<int, string> $allowed */
		$allowed = DB::table($payroll . 'mst_template_gaji_detail as d')
			->join($payroll . 'mst_komponen_gaji as k', 'k.kode', '=', 'd.kode_komponen_gaji')
			->where('d.kode_template_gaji', $template)
			->whereIn('k.type', ['Individual', 'Editable'])
			->pluck('d.kode_komponen_gaji')
			->all();

		$rows = [];
		$dilewati = [];
		foreach ($cnb->items()->where('sisi', 'proposal')->orderBy('id')->get() as $item) {
			$gap = match (true) {
				$item->periode !== 'bulanan' => 'an annual line, HRIS salary takes monthly lines only.',
				$item->basis !== 'gross' => 'a nett line, HRIS salary takes gross amounts only.',
				!in_array($item->kode_komponen_gaji, $allowed, true) => "not an Individual or Editable component of template $template.",
				default => null,
			};
			if ($gap !== null) {
				$dilewati[] = ['bagian' => 'salary', 'alasan' => "$item->kode_komponen_gaji: $gap"];
				continue;
			}
			$rows[] = [
				'nomor_surat' => '', 'kode_template_gaji' => $template, 'kode_komponen_gaji' => $item->kode_komponen_gaji,
				'prorate' => 'yes', 'deskripsi' => "C&B proposal v$cnb->versi", 'upah' => $item->jumlah,
			];
		}
		if (!$rows) $dilewati[] = ['bagian' => 'salary', 'alasan' => 'No line of the C&B proposal can be sent: HR completes the salary in HRIS.'];

		return ['rows' => $rows, 'dilewati' => $dilewati];
	}

	/**
	 * One call to api-hris with the HR user's own bearer. Returns [http status, decoded body]; a network problem or a timeout
	 * throws ConnectionException (the caller answers 502).
	 *
	 * @throws ConnectionException
	 */
	public static function send(string $method, string $path, ?array $payload, string $token): array
	{
		$client = Http::withToken($token)->acceptJson()->timeout(20)->withUserAgent('api-portal-recruitment');
		$url = config('recruitment.hris_api_url') . $path;
		$response = $method === 'GET' ? $client->get($url) : $client->post($url, $payload);

		return [$response->status(), $response->json()];
	}
}
