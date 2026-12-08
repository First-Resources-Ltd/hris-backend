<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table mst_opsi in the psikotes database: an answer option (text or image). */
class OpsiPsikotesModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'mst_opsi';
	}

	public function soalPsikotesDetail(): HasMany
	{
		return $this->hasMany(SoalDetailPsikotesModel::class, 'id_opsi', 'id');
	}
}
