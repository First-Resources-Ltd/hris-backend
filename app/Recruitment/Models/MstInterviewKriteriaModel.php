<?php

namespace App\Recruitment\Models;

/** Table mst_interview_kriteria in the talent_recruitment database: shared library of interview criteria. */
class MstInterviewKriteriaModel extends ParentModel
{
	protected $fillable = ['header', 'subheader', 'deskripsi', 'aktif', 'created_by', 'updated_by'];

	protected $casts = [
		'aktif' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_interview_kriteria';
	}

	/** Once any score uses this criterion its text is locked, so old results keep showing what was asked. */
	public function isUsed(): bool
	{
		return TrnInterviewScoreModel::where('kode_kriteria', $this->id)->exists();
	}
}
