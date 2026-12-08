<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table mst_kop_surat in the hr_master database: the letterhead of a company (one row per company). Address 1 and its city
 * are always there (the place of a letter and its reply address); the header shows the addresses only when
 * show_alamat_di_kop, else the company name alone.
 */
class MstKopSuratModel extends ParentModel
{
	protected $fillable = [
		'kode_perusahaan', 'kota_alamat_1', 'alamat_1', 'kota_alamat_2', 'alamat_2', 'show_alamat_di_kop', 'id_logo',
		'created_by', 'updated_by',
	];

	protected $casts = [
		'show_alamat_di_kop' => 'boolean',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->hr_mst . 'mst_kop_surat';
	}

	public function logo(): BelongsTo
	{
		return $this->belongsTo(MstLogoPerusahaanModel::class, 'id_logo', 'id');
	}

	/** The addresses the header shows, [[kota, alamat]], empty when it shows the company name only. */
	public function headerAddresses(): array
	{
		if (!$this->show_alamat_di_kop) return [];

		return array_values(array_filter([
			[$this->kota_alamat_1, $this->alamat_1],
			[$this->kota_alamat_2, $this->alamat_2],
		], fn($address) => filled($address[1])));
	}
}
