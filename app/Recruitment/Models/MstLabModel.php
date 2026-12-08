<?php

namespace App\Recruitment\Models;

use Illuminate\Support\Facades\DB;

/** Table mst_lab in the talent_recruitment database: partner labs and clinics HR sends candidates to for the MCU. */
class MstLabModel extends ParentModel
{
	protected $primaryKey = 'kode';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode', 'nama', 'alamat', 'telp', 'aktif', 'created_by', 'updated_by'];

	protected $casts = [
		'aktif' => 'boolean',
	];

	/** Fields the dropdown and the MCU responses show. */
	public const SUMMARY = ['kode', 'nama', 'alamat', 'telp'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_lab';
	}

	/**
	 * The next code, LAB + the highest number so far + 1, padded to 3 digits (LAB1000 follows LAB999).
	 * Call inside a transaction: the rows read are locked so two HR users cannot get the same code.
	 */
	public static function nextKode(): string
	{
		$last = (int) self::query()
			->where('kode', 'like', 'LAB%')
			->lockForUpdate()
			->max(DB::raw('CAST(SUBSTRING(kode, 4) AS UNSIGNED)'));

		return 'LAB' . str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
	}
}
