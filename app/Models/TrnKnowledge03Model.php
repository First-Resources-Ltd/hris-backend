<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class TrnKnowledge03Model extends ParentModel
{
	public function trnKnowledge01(): BelongsTo
	{
		return $this->belongsTo(TrnKnowledge01Model::class, 'knowledge_id_01');
	}

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'trn_knowledge_03';
	}

	public function getData($knowledge_id_01)
	{
		$data = DB::table($this->table)->select('*')->where('knowledge_id_01', $knowledge_id_01)->get();
		return $data;
	}

	public function getDataLastSync($whereLastSync)
	{
		$data = DB::table($this->table)->whereRaw($whereLastSync)->get();
		return $data;
	}
}
