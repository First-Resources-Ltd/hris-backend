<?php

namespace App\Recruitment\Models;

/**
 * Table mst_surat_perusahaan in the talent_recruitment database: what letters need about a company and nothing else keeps
 * (address, contact number, header, recruitment manager). One row per company, filled in by HR.
 */
class MstSuratPerusahaanModel extends ParentModel
{
	protected $primaryKey = 'kode_perusahaan';
	protected $keyType = 'string';
	public $incrementing = false;

	/** The fields HR fills in. */
	public const FIELDS = ['alamat', 'no_kontak', 'nama_recruitment_manager', 'kop'];

	protected $fillable = ['kode_perusahaan', ...self::FIELDS, 'created_by', 'updated_by'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_surat_perusahaan';
	}
}
