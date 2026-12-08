<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\OfferingAction;
use App\Recruitment\Enums\OfferingProposalStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\SignedStatus;
use App\Recruitment\Support\CandidateHistory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table trn_offering_proposal in the talent_recruitment database: one version of an offer, which is also the offer
 * letter's content. created_by is "Offered by" on the letter. File paths stay hidden.
 */
class TrnOfferingProposalModel extends ParentModel
{
	/** The letter fields a version can carry (besides the allowance lists). */
	public const FIELDS = [
		'kode_perusahaan', 'kode_posisi', 'kode_tingkat_jabatan', 'kode_tipe_karyawan', 'durasi_kontrak_bulan', 'kode_lokasi',
		'nik_atasan', 'tanggal_bergabung', 'gaji_pokok', 'tunjangan_prestasi', 'tunjangan_transport', 'medical_rawat_jalan',
		'medical_rawat_inap', 'catatan',
	];

	protected $fillable = [
		'id_offering', 'versi', 'status', 'id_cnb_proposal', ...self::FIELDS,
		'letter_url', 'letter_nama_file', 'letter_uploaded_at', 'signed_url', 'signed_nama_file', 'signed_uploaded_at',
		'signed_status', 'isi_surat', 'masa_percobaan_bulan', 'ttd_url', 'letter_sent_by', 'created_by', 'updated_by',
	];

	protected $hidden = ['letter_url', 'signed_url', 'ttd_url', 'isi_surat'];

	protected $casts = [
		'status' => OfferingProposalStatus::class,
		'signed_status' => SignedStatus::class,
		'tanggal_bergabung' => 'date:Y-m-d',
		'gaji_pokok' => 'decimal:2',
		'tunjangan_prestasi' => 'decimal:2',
		'tunjangan_transport' => 'decimal:2',
		'medical_rawat_jalan' => 'decimal:2',
		'medical_rawat_inap' => 'decimal:2',
		'letter_uploaded_at' => 'datetime:Y-m-d H:i:s',
		'signed_uploaded_at' => 'datetime:Y-m-d H:i:s',
		'isi_surat' => 'array',
		'masa_percobaan_bulan' => 'integer',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_offering_proposal';
	}

	/** Record an action (with its reason) in the version's history, and on the candidate's timeline. */
	public function log(OfferingAction $aksi, ?string $nik, ?string $kodeAlasan = null, ?string $catatan = null): void
	{
		$this->history()->create([
			'aksi' => $aksi,
			'kode_alasan' => $kodeAlasan,
			'catatan' => $catatan,
			'nik' => $nik,
			'created_at' => now(resolve('app_timezone')),
		]);

		CandidateHistory::log($this->offering->candidate, $aksi->toCandidateAction(), RecruitmentStep::Offering, [
			'reference' => $this->id, 'reason' => $kodeAlasan, 'note' => $catatan,
		]);
	}

	/** Change the status and record the action in one go. */
	public function moveTo(OfferingProposalStatus $status, OfferingAction $aksi, ?string $nik, ?string $kodeAlasan = null, ?string $catatan = null): void
	{
		$this->update(['status' => $status, 'updated_by' => $nik]);
		$this->log($aksi, $nik, $kodeAlasan, $catatan);
	}

	public function offering(): BelongsTo
	{
		return $this->belongsTo(TrnOfferingModel::class, 'id_offering', 'id');
	}

	/** The C&B proposal version this letter was submitted with (set by submit, null before). */
	public function cnbProposal(): BelongsTo
	{
		return $this->belongsTo(TrnCnbProposalModel::class, 'id_cnb_proposal', 'id');
	}

	public function allowances(): HasMany
	{
		return $this->hasMany(TrnOfferingProposalAllowanceModel::class, 'id_offering_proposal', 'id');
	}

	public function history(): HasMany
	{
		return $this->hasMany(TrnOfferingProposalHistoryModel::class, 'id_offering_proposal', 'id');
	}
}
