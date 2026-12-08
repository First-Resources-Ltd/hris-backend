<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

class TrnKnowledge01Model extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'trn_knowledge_01';
	}

	public function getDataSync($ids = false)
	{
		$builder = DB::table($this->table)->select('*');
		if ($ids) $builder->whereNotIn('id', $ids);
		$oneYearAgo = date('Y-m-d H:i:s', strtotime('-1 year'));
		$builder->where('created_at', '>=', $oneYearAgo);
		$data = $builder->orderBy('created_at', 'desc')->get();
		return $data;
	}
}
