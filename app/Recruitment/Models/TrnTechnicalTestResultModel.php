<?php

namespace App\Recruitment\Models;

/**
 * Table trn_technical_test_result in the talent_recruitment database: one result file of a candidate's technical test, uploaded by
 * HR (disk technical_test_result, folder per candidate). The path stays hidden: the file is served through the file endpoint.
 */
class TrnTechnicalTestResultModel extends ParentModel
{
	public const DISK = 'technical_test_result';

	protected $fillable = ['kode_candidate', 'nama_file', 'path', 'ukuran', 'mime', 'created_by', 'updated_by'];

	protected $hidden = ['path'];

	protected $casts = [
		'ukuran' => 'integer',
		'created_at' => 'datetime:Y-m-d H:i:s',
		'updated_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_technical_test_result';
	}
}
