<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TrnNotes01Model extends ParentModel
{
	protected $primaryKey = 'id';
	protected $keyType = 'string';
	public $incrementing = false;

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'trn_notes_01';
	}

	public function files(): HasMany
	{
		return $this->hasMany(TrnNotes02Model::class, 'notes_id', 'id');
	}
}
