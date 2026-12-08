<?php

namespace App\Recruitment\Models;

/** Table mst_tanda_tangan in the talent_recruitment database: each user's last signature image, offered again at the next offering letter. */
class MstTandaTanganModel extends ParentModel
{
	public const CREATED_AT = null;

	public $incrementing = false;

	protected $primaryKey = 'nik';

	protected $keyType = 'string';

	protected $fillable = ['nik', 'file_url', 'nama_file', 'updated_at'];

	protected $hidden = ['file_url'];

	protected $casts = ['updated_at' => 'datetime:Y-m-d H:i:s'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_tanda_tangan';
	}
}
