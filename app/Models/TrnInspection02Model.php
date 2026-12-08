<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class TrnInspection02Model extends ParentModel
{
	public $timestamps = false;
	protected $fillable = ['id', 'inspection_id_01', 'file_path'];

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'trn_inspection_02';
	}

	public function trnInspection(): BelongsTo
	{
		return $this->belongsTo(TrnInspection01Model::class, 'inspection_id_01');
	}

	public function getData($inspection_id_01)
	{
		$data = DB::table($this->table)->select('*')->whereIn('inspection_id_01', $inspection_id_01)->get();
		return $data;
	}
}
