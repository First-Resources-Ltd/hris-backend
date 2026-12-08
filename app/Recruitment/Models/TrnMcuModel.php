<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\McuResult;
use App\Recruitment\Support\CandidateFiles;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Table trn_mcu in the talent_recruitment database: a medical check-up HR schedules for a candidate.
 * HR picks the lab (kode_lab, mst_lab) and records its result; an unfit MCU can get a second opinion, a new row pointing at it.
 * The report path stays hidden: the file is served only through the download endpoint.
 */
class TrnMcuModel extends ParentModel
{
	protected $fillable = [
		'kode_candidate', 'id_mcu_sebelumnya', 'kode_lab', 'tanggal', 'alamat', 'hasil', 'catatan', 'report_url',
		'recorded_at', 'created_by', 'updated_by',
	];

	protected $hidden = ['report_url'];

	protected $appends = ['has_report'];

	/** Every MCU response shows the lab's current details. */
	protected $with = ['lab'];

	protected $casts = [
		'tanggal' => 'datetime:Y-m-d H:i:s',
		'recorded_at' => 'datetime:Y-m-d H:i:s',
		'hasil' => McuResult::class,
	];

	/** Disk the clinics' reports live on (storage/mcu). */
	public const DISK = 'mcu';

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_mcu';
	}

	/** Store a report in candidate_process/laporan_mcu (CandidateFiles), named after the candidate; returns the path. */
	public static function storeReport(UploadedFile $file, string $kodeCandidate): string
	{
		return CandidateFiles::store($file, CandidateFiles::LAPORAN_MCU, $kodeCandidate);
	}

	public function getHasReportAttribute(): bool
	{
		return filled($this->report_url);
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}

	/** The lab or clinic, with the fields an MCU shows. */
	public function lab(): BelongsTo
	{
		return $this->belongsTo(MstLabModel::class, 'kode_lab', 'kode')->select(MstLabModel::SUMMARY);
	}

	/** The unfit MCU this one is a second opinion of. */
	public function sebelumnya(): BelongsTo
	{
		return $this->belongsTo(self::class, 'id_mcu_sebelumnya', 'id');
	}
}
