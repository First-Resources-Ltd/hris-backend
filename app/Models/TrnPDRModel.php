<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnPDRModel extends ParentModel
{
	protected $casts = [
		'id' => 'string',
		'year' => 'string'
	];

	protected $hidden = [
		'created_at',
		'updated_at'
	];

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->talent_development . 'trn_pdr';
	}

	public function details(): HasMany
	{
		return $this->hasMany(TrnPDRDetailModel::class, 'id_trn_pdr', 'id');
	}
}
