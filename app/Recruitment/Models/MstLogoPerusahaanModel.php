<?php

namespace App\Recruitment\Models;

/** Table mst_logo_perusahaan in the hr_master database: a company logo as plain base64 (no data: prefix), used
 * by letterheads. */
class MstLogoPerusahaanModel extends ParentModel
{
	public $timestamps = false;

	protected $fillable = ['logo'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->hr_mst . 'mst_logo_perusahaan';
	}
}
