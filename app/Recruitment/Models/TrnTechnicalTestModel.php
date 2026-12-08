<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\TechnicalTestStatus;
use App\Recruitment\Support\CandidateFiles;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Table trn_technical_test in the talent_recruitment database: a test HR assigns to a candidate.
 * The candidate uploads a .zip answer through Portal 2 before the deadline; the named assessor scores it.
 * File paths stay hidden: the files are served only through the download endpoints.
 */
class TrnTechnicalTestModel extends ParentModel
{
	protected $fillable = [
		'kode_candidate', 'deskripsi', 'brief_url', 'deadline', 'nik_assessor', 'jawaban_url', 'submitted_at',
		'skor', 'catatan', 'assessed_at', 'status', 'created_by', 'updated_by',
	];

	protected $hidden = ['brief_url', 'jawaban_url'];

	protected $appends = ['has_brief', 'has_jawaban'];

	protected $casts = [
		'deadline' => 'datetime:Y-m-d H:i:s',
		'submitted_at' => 'datetime:Y-m-d H:i:s',
		'assessed_at' => 'datetime:Y-m-d H:i:s',
		'skor' => 'integer',
		'status' => TechnicalTestStatus::class,
	];

	/** Disk the brief and answer files live on (storage/technical_test). */
	public const DISK = 'technical_test';

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_technical_test';
	}

	/** Store an upload on the disk under <folder>/YYYY/MM with a generated name; returns the path. */
	public static function storeFile(UploadedFile $file, string $jenis, string $kodeCandidate): string
	{
		return CandidateFiles::store($file, $jenis, $kodeCandidate);
	}

	public function getHasBriefAttribute(): bool
	{
		return filled($this->brief_url);
	}

	public function getHasJawabanAttribute(): bool
	{
		return filled($this->jawaban_url);
	}

	public function isPastDeadline(): bool
	{
		return now(resolve('app_timezone'))->greaterThan($this->deadline);
	}

	/** The candidate can upload (or replace) an answer: the test is open and the deadline has not passed. */
	public function acceptsAnswer(): bool
	{
		return $this->status->isOpen() && !$this->isPastDeadline();
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}

	public function assessor(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'nik_assessor', 'nik');
	}
}
