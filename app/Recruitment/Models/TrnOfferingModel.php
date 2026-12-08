<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Enums\OfferingStatus;
use App\Recruitment\Support\OfferingRoles;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Table trn_offering in the talent_recruitment database: one offering attempt. It holds the versions of the offer (the
 * candidate's C&B form belongs to the candidate: TrnCandidateCnbModel). It passes when HR approves the signed letter.
 */
class TrnOfferingModel extends ParentModel
{
	protected $fillable = ['kode_candidate', 'status', 'closed_at', 'created_by', 'updated_by'];

	protected $casts = [
		'status' => OfferingStatus::class,
		'closed_at' => 'datetime:Y-m-d H:i:s',
	];

	/** Disk the pay slips, offer letters and signed copies live on (storage/offering). */
	public const DISK = 'offering';

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_offering';
	}

	/** Store an upload in candidate_process/<jenis> (CandidateFiles), named after [$kode]; returns the path. */
	public static function storeFile(UploadedFile $file, string $jenis, string $kode): string
	{
		return CandidateFiles::store($file, $jenis, $kode);
	}

	public function isOpen(): bool
	{
		return $this->status === OfferingStatus::Open;
	}

	/** Close the offering with a final status and recalculate the candidate's summary. Call inside a transaction. */
	public function close(OfferingStatus $status, ?string $nik): void
	{
		$this->update(['status' => $status, 'closed_at' => now(resolve('app_timezone')), 'updated_by' => $nik]);
		$this->candidate->recalculateRecruitmentStatus($nik);
	}

	/**
	 * Pre-fills for version 1: the position from the candidate, else from the talent request's slot; the location and report-to
	 * from the slot (its department's location, and the current holder of the position above it); the company of the candidate (the PTK's at pick), else of the PTK's
	 * vacancy, else of the location when it has only one; the employee type and duration from the PTK, the expected gaji pokok of a confirmed C&B form, the
	 * job level of the latest C&B proposal. Null when not found.
	 */
	public function suggestion(): array
	{
		$prefix = resolve('db_prefix');
		$hrMaster = $prefix . resolve('db_hr_master');
		$hrTrn = $prefix . resolve('db_hr_transaksi');
		$candidate = $this->candidate;

		$talentRequest = DB::table(TalentRequest::table() . ' as r')
			->leftJoin((new TrnJobVacancyModel)->getTable() . ' as v', 'v.kode_talent_request', '=', 'r.kode')
			->where('r.kode', $candidate->kode_talent_request)
			->first(['r.id_struktur_organisasi_detail', 'r.kode_tipe_karyawan', 'r.durasi_bulan', 'v.kode_perusahaan']);
		$soDetailId = $talentRequest?->id_struktur_organisasi_detail;
		$position = $soDetailId ? DB::table($hrMaster . 'mst_struktur_organisasi_detail as d')
			->leftJoin($hrTrn . 'trn_posisi as p', 'p.id', '=', 'd.id_trn_posisi')
			->leftJoin($hrTrn . 'trn_department as dep', 'dep.id', '=', 'p.id_trn_department')
			->where('d.id', $soDetailId)
			->first(['d.id_so_detail as parent', 'p.kode_posisi', 'dep.kode_lokasi']) : null;

		// the company HR picked when posting the vacancy, else the slot location's only company (a location often has several)
		$company = $candidate->kode_perusahaan ?: $talentRequest?->kode_perusahaan;
		if ($company === null && $position?->kode_lokasi !== null) {
			$companies = TalentRequest::companies($position->kode_lokasi);
			$company = count($companies) === 1 ? $companies[0]['kode'] : null;
		}

		// what the candidate expects as gaji pokok, once HR has confirmed the C&B form (as typed: nett or gross)
		$cnbForm = $candidate->forms()->where('jenis_form', CandidateForm::CnbForm->value)->first();
		$expected = $cnbForm && $candidate->formStatus($cnbForm) === TrnCandidateFormModel::CONFIRMED
			? $candidate->cnb?->items()->where('kode_field', \App\Recruitment\Support\CnbFormDefinition::BASIC_SALARY)->where('sisi', 'expected')->value('jumlah')
			: null;

		return [
			'kode_perusahaan' => $company,
			'gaji_pokok' => $expected,
			'kode_posisi' => $candidate->kode_posisi ?: $position?->kode_posisi,
			'kode_lokasi' => $position?->kode_lokasi,
			'nik_atasan' => $position?->parent ? (OfferingRoles::holdersOf($position->parent)[0] ?? null) : null,
			'kode_tipe_karyawan' => $talentRequest?->kode_tipe_karyawan,
			// the join date payroll picked on the offering page
			'tanggal_bergabung' => $candidate->tanggal_bergabung?->format('Y-m-d'),
			// the job level payroll picked on the offering page (else the one of the latest C&B proposal)
			'kode_tingkat_jabatan' => $candidate->kode_tingkat_jabatan
				?? TrnCnbProposalModel::query()->where('kode_candidate', $candidate->kode)->orderByDesc('versi')->value('kode_tingkat_jabatan'),
			'durasi_kontrak_bulan' => $talentRequest?->durasi_bulan,
		];
	}

	/** The newest version (highest versi), the one that stands. */
	public function latestProposal(): ?TrnOfferingProposalModel
	{
		return $this->proposals()->orderByDesc('versi')->first();
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}

	public function proposals(): HasMany
	{
		return $this->hasMany(TrnOfferingProposalModel::class, 'id_offering', 'id');
	}
}
