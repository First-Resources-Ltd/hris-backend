<?php

namespace App\Recruitment\Models;

/** Table mst_pengukuran in the psikotes database: score thresholds and descriptions per personality aspect. No timestamps. */
class PengukuranPsikotesModel extends ParentModel
{
	public $timestamps = false;

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'mst_pengukuran';
	}
}
