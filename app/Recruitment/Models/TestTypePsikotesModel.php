<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table mst_test_type in the psikotes database: the tests (CFIT1..4, PAPI, ...) and their duration. */
class TestTypePsikotesModel extends ParentModel
{
	protected $primaryKey = 'kode_test';
	protected $keyType = 'string';
	public $incrementing = false;

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'mst_test_type';
	}

	public function soalPsikotes(): HasMany
	{
		return $this->hasMany(SoalPsikotesModel::class, 'kode_test', 'kode_test');
	}
}
