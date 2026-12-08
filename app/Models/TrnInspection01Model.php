<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

class TrnInspection01Model extends ParentModel
{
	protected $keyType = 'string';
	public $incrementing = false;
	const UPDATED_AT = null;

	protected $fillable = [
		'id',
		'employee_nik',
		'employee_name',
		'employee_job_title',
		'inspect_date',
		'inspect_detail',
		'inspect_by_nik',
		'inspect_by_name',
		'inspect_by_job_title',
		'created_by',
		'created_at',
		'updated_by',
		'updated_at'
	];

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'trn_inspection_01';
	}

	/**
	 * Ported from informance's Inspection::getDataSync, which looked up the user NIK through Pengguna;
	 * the caller now passes it in.
	 */
	public function getDataSync($user_nik, $ids = false, $niks = false)
	{
		$builder = DB::table($this->table)->select('*');
		$builder->where('employee_nik', '<>', $user_nik);

		if ($ids) $builder->whereNotIn('id', $ids);
		if ($niks) $builder->whereIn('employee_nik', $niks);
		$oneYearAgo = date('Y-m-d H:i:s', strtotime('-1 year'));
		$builder->where('created_at', '>=', $oneYearAgo);
		$data = $builder->get();
		return $data;
	}
}
