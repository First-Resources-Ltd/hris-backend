<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table trn_psikotes_detail in the psikotes database: an option picked for a trn_psikotes answer. */
class TrnPsikotesDetailModel extends ParentModel
{
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'trn_psikotes_detail';
	}

	public function trnPsikotes(): BelongsTo
	{
		return $this->belongsTo(TrnPsikotesModel::class, 'id_trn_psikotes', 'id');
	}

	public function soalPsikotesDetail(): BelongsTo
	{
		return $this->belongsTo(SoalDetailPsikotesModel::class, 'id_soal_detail', 'id');
	}
}
