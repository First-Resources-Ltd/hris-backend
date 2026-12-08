<?php

namespace App\Recruitment\Models;

use Illuminate\Support\Facades\DB;

/**
 * Table trn_job_vacancy in the talent_recruitment database: the vacancy of a PTK (ESS talent request). The row exists
 * from the moment a recruiter is assigned; it is posted when posted_at is set.
 */
class TrnJobVacancyModel extends ParentModel
{
	protected $fillable = [
		'job_id', 'kode_talent_request', 'nik_recruiter', 'assigned_at', 'assigned_by', 'kode_perusahaan', 'deskripsi',
		'tanggal_aktif', 'tanggal_nonaktif', 'posted_at', 'created_by', 'updated_by',
	];

	protected $casts = [
		'tanggal_aktif' => 'date:Y-m-d',
		'tanggal_nonaktif' => 'date:Y-m-d',
		'posted_at' => 'datetime',
		'assigned_at' => 'datetime',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_job_vacancy';
	}

	/**
	 * The next job id, JOB- + the highest number so far + 1, padded to 4 digits (JOB-10000 follows JOB-9999).
	 * Call inside a transaction: the rows read are locked so two postings cannot get the same id.
	 */
	public static function nextJobId(): string
	{
		$last = (int) self::query()
			->where('job_id', 'like', 'JOB-%')
			->lockForUpdate()
			->max(DB::raw('CAST(SUBSTRING(job_id, 5) AS UNSIGNED)'));

		return 'JOB-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
	}

	/** A change the career site shows: refresh its cache (App\Recruitment\Support\CareerSite). */
	protected static function booted(): void
	{
		static::saved(function (self $row) {
			if ($row->wasRecentlyCreated || $row->wasChanged(['posted_at', 'tanggal_aktif', 'tanggal_nonaktif', 'deskripsi', 'kode_perusahaan'])) \App\Recruitment\Support\CareerSite::refresh();
		});
	}
}
