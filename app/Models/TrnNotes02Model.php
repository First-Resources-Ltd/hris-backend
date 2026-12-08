<?php

namespace App\Models;

class TrnNotes02Model extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'trn_notes_02';
	}
}
